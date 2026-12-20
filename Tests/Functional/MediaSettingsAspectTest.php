<?php
declare(strict_types=1);

namespace VIVOMEDIA\ImageOptimization\Tests\Functional;

use Neos\Flow\ResourceManagement\ResourceManager;
use Neos\Flow\Tests\FunctionalTestCase;
use Neos\Media\Domain\Model\Adjustment\ResizeImageAdjustment;
use Neos\Media\Domain\Service\ImageService;
use PHPUnit\Framework\Attributes\Test;

/**
 * Also has to pass with the PNG optimizer switched off, and in Neos versions that support the settings
 */
class MediaSettingsAspectTest extends FunctionalTestCase
{
    use ImageFixtures;

    protected static $testablePersistenceEnabled = true;

    /** Resizes with Neos and returns the content of the generated file */
    private function generate(\Imagick $image, string $extension, ?string $targetFormat = null): string
    {
        $source = clone $image;
        $source->setImageFormat($extension);
        $source->setInterlaceScheme(\Imagick::INTERLACE_PLANE);
        $source->setImageInterlaceScheme(\Imagick::INTERLACE_PLANE);
        $resource = $this->objectManager->get(ResourceManager::class)->importResourceFromContent($source->getImageBlob(), 'image.' . $extension);
        $result = $this->objectManager->get(ImageService::class)->processImage($resource, [new ResizeImageAdjustment(['maximumWidth' => 200])], $targetFormat);
        return stream_get_contents($result['resource']->getStream());
    }

    private function isInterlacedImage(string $content): bool
    {
        $image = new \Imagick();
        $image->readImageBlob($content);
        return !in_array($image->getImageInterlaceScheme(), [\Imagick::INTERLACE_UNDEFINED, \Imagick::INTERLACE_NO], true);
    }

    #[Test]
    public function onlyTheConfiguredFormatsAreInterlaced(): void
    {
        self::assertTrue($this->isInterlacedImage($this->generate($this->photo(), 'jpg')));
        self::assertFalse($this->isInterlacedImage($this->generate($this->logo(), 'gif')));
        self::assertFalse($this->isInterlacedImage($this->generate($this->logo(), 'png')));
        self::assertTrue($this->isInterlacedImage($this->generate($this->photo(), 'jpg')), 'The settings were not restored');
    }

    #[Test]
    public function theTargetFormatDecides(): void
    {
        self::assertTrue($this->isInterlacedImage($this->generate($this->photo(), 'png', 'jpg')));
        self::assertFalse($this->isInterlacedImage($this->generate($this->photo(), 'jpg', 'png')));
    }

    #[Test]
    public function theConfiguredPngCompressionLevelIsUsed(): void
    {
        $png = $this->generate($this->logo(), 'png');
        $levelFromQuality = (new \Imagine\Imagick\Imagine())->load($png)->get('png', ['png_compression_level' => 1, 'alpha_channel' => 'auto']);
        self::assertLessThan(strlen($levelFromQuality), strlen($png));
        self::assertSame(2, $this->colorType($png));
    }
}
