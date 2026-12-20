<?php
declare(strict_types=1);

namespace VIVOMEDIA\ImageOptimization\Aspect;

use Neos\Flow\Annotations as Flow;
use Neos\Flow\Aop\JoinPointInterface;
use Neos\Flow\ResourceManagement\PersistentResource;
use Neos\Flow\ResourceManagement\ResourceManager;
use Psr\Log\LoggerInterface;
use VIVOMEDIA\ImageOptimization\Service\PngOptimizer;

/**
 * Optimizes every PNG that Neos generates (thumbnails and image variants)
 */
#[Flow\Aspect]
#[Flow\Scope("singleton")]
class PngOptimizationAspect
{
    #[Flow\Inject]
    protected PngOptimizer $pngOptimizer;

    #[Flow\Inject]
    protected ResourceManager $resourceManager;

    #[Flow\Inject]
    protected LoggerInterface $logger;

    #[Flow\InjectConfiguration(path: "image.defaultOptions", package: "Neos.Media")]
    protected array $defaultOptions = [];

    /**
     * @return array{resource: PersistentResource, width: int, height: int}
     */
    #[Flow\Around("setting(VIVOMEDIA.ImageOptimization.png.enabled) && method(Neos\Media\Domain\Service\ImageService->processImage())")]
    public function optimizeGeneratedPng(JoinPointInterface $joinPoint): array
    {
        $result = $joinPoint->getAdviceChain()->proceed($joinPoint);
        $resource = $result['resource'];
        $originalResource = $joinPoint->getMethodArgument('originalResource');

        // Same content: Neos applied no adjustment and only copied the uploaded file, which must stay as it is
        if ($resource->getMediaType() !== 'image/png' || $resource->getSha1() === $originalResource->getSha1()) {
            return $result;
        }

        try {
            $optimizedResource = $this->importOptimized($resource);
        } catch (\Exception $exception) {
            $this->logger->error(sprintf('Could not optimize the generated PNG "%s", keeping it as it is: %s', $resource->getFilename(), $exception->getMessage()));
            return $result;
        }

        if ($optimizedResource !== null) {
            // Keeps the stored file if another resource uses the same content
            $this->resourceManager->deleteResource($resource);
            $result['resource'] = $optimizedResource;
        }
        return $result;
    }

    private function importOptimized(PersistentResource $resource): ?PersistentResource
    {
        $stream = $resource->getStream();
        if (!is_resource($stream)) {
            throw new \RuntimeException('The file could not be read', 1797760001);
        }
        $png = stream_get_contents($stream);
        fclose($stream);

        $optimizedPng = $this->pngOptimizer->optimize(
            $png,
            array_intersect_key($this->defaultOptions, ['png_compression_level' => true, 'alpha_channel' => true])
        );
        if ($optimizedPng === $png) {
            return null;
        }
        return $this->resourceManager->importResourceFromContent($optimizedPng, $resource->getFilename(), $resource->getCollectionName());
    }
}
