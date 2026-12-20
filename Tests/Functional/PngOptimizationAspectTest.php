<?php
declare(strict_types=1);

namespace VIVOMEDIA\ImageOptimization\Tests\Functional;

use Neos\Flow\Aop\Advice\AdviceChain;
use Neos\Flow\Aop\JoinPointInterface;
use Neos\Flow\ResourceManagement\PersistentResource;
use Neos\Flow\ResourceManagement\ResourceManager;
use Neos\Flow\ResourceManagement\ResourceRepository;
use Neos\Flow\Tests\FunctionalTestCase;
use Neos\Media\Domain\Model\Adjustment\ResizeImageAdjustment;
use Neos\Media\Domain\Service\ImageService;
use PHPUnit\Framework\Attributes\Test;
use VIVOMEDIA\ImageOptimization\Aspect\PngOptimizationAspect;
use VIVOMEDIA\ImageOptimization\Service\PngOptimizer;

class PngOptimizationAspectTest extends FunctionalTestCase
{
    use ImageFixtures;

    protected static $testablePersistenceEnabled = true;

    private ResourceManager $resources;

    protected function setUp(): void
    {
        parent::setUp();
        $this->resources = $this->objectManager->get(ResourceManager::class);
    }

    private function content(PersistentResource $resource): string
    {
        $stream = $resource->getStream();
        self::assertIsResource($stream, 'The stored file is missing');
        return stream_get_contents($stream);
    }

    private function resize(PersistentResource $resource): array
    {
        return $this->objectManager->get(ImageService::class)->processImage($resource, [new ResizeImageAdjustment(['maximumWidth' => 200])]);
    }

    /** Runs the advice as if Neos had generated the given resource */
    private function advise(PersistentResource $original, PersistentResource $generated): PersistentResource
    {
        $chain = $this->createMock(AdviceChain::class);
        $chain->method('proceed')->willReturn(['resource' => $generated, 'width' => 400, 'height' => 400]);
        $joinPoint = $this->createMock(JoinPointInterface::class);
        $joinPoint->method('getAdviceChain')->willReturn($chain);
        $joinPoint->method('getMethodArgument')->willReturn($original);
        return $this->objectManager->get(PngOptimizationAspect::class)->optimizeGeneratedPng($joinPoint)['resource'];
    }

    #[Test]
    public function generatedPngIsOptimizedAndPersisted(): void
    {
        $original = $this->resources->importResourceFromContent($this->neosPng($this->photo()), 'photo.png');
        $result = $this->resize($original);
        self::assertSame([200, 200], [$result['width'], $result['height']]);
        self::assertSame('photo-200x200.png', $result['resource']->getFilename());

        $sha1 = $result['resource']->getSha1();
        $this->persistenceManager->persistAll();
        $this->persistenceManager->clearState();
        $repository = $this->objectManager->get(ResourceRepository::class);
        self::assertSame(2, $repository->countAll(), 'Only the original and the optimized resource may be stored');
        $png = $this->content($repository->findOneBySha1($sha1));
        self::assertSame(2, $this->colorType($png));
        self::assertSame($png, $this->objectManager->get(PngOptimizer::class)->optimize($png), 'The stored PNG is not the optimized one');
        self::assertFalse($this->isInterlaced($png));
    }

    #[Test]
    public function replacedFileIsRemovedFromTheStorage(): void
    {
        $original = $this->resources->importResourceFromContent('original', 'a.png');
        $generated = $this->resources->importResourceFromContent($this->neosPng($this->logo()), 'b.png');
        $expected = $this->content($generated);
        $optimized = $this->advise($original, $generated);
        self::assertNotSame($generated, $optimized);
        $this->assertSamePixels($expected, $this->content($optimized));
        self::assertFalse($this->resources->getStreamByResource($generated));
    }

    #[Test]
    public function fileIsKeptIfAnotherResourceUsesTheSameContent(): void
    {
        $png = $this->neosPng($this->logo());
        $original = $this->resources->importResourceFromContent('original', 'a.png');
        foreach ([true, false] as $persisted) {
            $other = $this->resources->importResourceFromContent($png, 'other.png');
            if ($persisted) {
                $this->persistenceManager->persistAll();
            }
            $optimized = $this->advise($original, $this->resources->importResourceFromContent($png, 'b.png'));
            self::assertNotSame($png, $this->content($optimized));
            self::assertSame($png, $this->content($other));
        }
    }

    #[Test]
    public function unchangedUploadsAndOtherFormatsAreLeftAlone(): void
    {
        $png = $this->neosPng($this->logo());
        $original = $this->resources->importResourceFromContent($png, 'a.png');
        $copy = $this->resources->importResourceFromContent($png, 'a.png');
        self::assertSame($copy, $this->advise($original, $copy));
        $jpeg = $this->resources->importResourceFromContent('no png', 'a.jpg');
        self::assertSame($jpeg, $this->advise($original, $jpeg));
    }

    #[Test]
    public function unreadablePngIsKept(): void
    {
        $original = $this->resources->importResourceFromContent('original', 'a.png');
        $broken = $this->resources->importResourceFromContent('not a png', 'b.png');
        self::assertSame($broken, $this->advise($original, $broken));
    }
}
