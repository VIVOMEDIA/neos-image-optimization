<?php
declare(strict_types=1);

namespace VIVOMEDIA\ImageOptimization\Aspect;

use Imagine\Image\ImageInterface;
use Neos\Flow\Annotations as Flow;
use Neos\Flow\Aop\JoinPointInterface;
use Neos\Media\Domain\Service\ImageService;

/**
 * Makes Neos respect two settings below Neos.Media.image.defaultOptions that are proposed for the core:
 * "interlaceFormats" and a configured "png_compression_level".
 *
 * It has no effect in Neos versions that support them, and can be removed once they are the minimum requirement.
 */
#[Flow\Aspect]
#[Flow\Scope("singleton")]
class MediaSettingsAspect
{
    /** Same list as in the ImageService, which ignores any other target format */
    private const TARGET_FORMATS = ['jpg', 'jpeg', 'gif', 'png', 'wbmp', 'xbm', 'webp', 'bmp', 'avif'];

    #[Flow\InjectConfiguration(package: "Neos.Media")]
    protected array $mediaSettings = [];

    #[Flow\InjectConfiguration(path: "png.enabled")]
    protected bool $pngOptimizerEnabled = false;

    #[Flow\Around("method(Neos\Media\Domain\Service\ImageService->processImage())")]
    public function adjustSettingsForTargetFormat(JoinPointInterface $joinPoint): array
    {
        $settings = $this->mediaSettings;
        $formats = $settings['image']['defaultOptions']['interlaceFormats'] ?? null;
        if ($formats !== null && !in_array($this->targetFormat($joinPoint), $formats, true)) {
            $settings['image']['defaultOptions']['interlace'] = ImageInterface::INTERLACE_NONE;
        }
        if ($this->pngOptimizerEnabled) {
            // The optimizer applies the level. Neos' own PNG is replaced, so it should be written fast.
            unset($settings['image']['defaultOptions']['png_compression_level']);
        }

        /** @var ImageService $imageService */
        $imageService = $joinPoint->getProxy();
        $imageService->injectSettings($settings);
        try {
            return $joinPoint->getAdviceChain()->proceed($joinPoint);
        } finally {
            $imageService->injectSettings($this->mediaSettings);
        }
    }

    #[Flow\Around("method(Neos\Media\Domain\Service\ImageService->getOptionsMergedWithDefaults()) && !setting(VIVOMEDIA.ImageOptimization.png.enabled)")]
    public function applyPngCompressionLevel(JoinPointInterface $joinPoint): array
    {
        $options = $joinPoint->getAdviceChain()->proceed($joinPoint);
        $level = $this->mediaSettings['image']['defaultOptions']['png_compression_level'] ?? null;
        if ($level !== null) {
            $options['png_compression_level'] = (int)$level;
        }
        return $options;
    }

    private function targetFormat(JoinPointInterface $joinPoint): string
    {
        $format = $joinPoint->getMethodArgument('format');
        if ($format !== null && in_array($format, self::TARGET_FORMATS, true)) {
            return $format;
        }
        return strtolower($joinPoint->getMethodArgument('originalResource')->getFileExtension());
    }
}
