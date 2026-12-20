<?php
declare(strict_types=1);

namespace VIVOMEDIA\ImageOptimization\Service;

use Imagine\Image\ImageInterface;
use Imagine\Image\ImagineInterface;
use Imagine\Imagick\Image as ImagickImage;
use Neos\Flow\Annotations as Flow;

/**
 * Encodes a PNG again without changing its pixels and returns the smallest result
 */
#[Flow\Scope("singleton")]
class PngOptimizer
{
    /**
     * The encodings that are tried with ImageMagick. Both are lossless and differ only in file size. No single one
     * suits every image, and trying both is more reliable than guessing the type of image.
     *
     * "filter": prepares each row of pixels before it is compressed. It is passed on as the last digit of ImageMagick's
     * PNG "quality" (compression level * 10 + filter).
     *   5 = adaptive: picks a PNG filter per row (sub, up, average, Paeth), which stores only the difference to the
     *       neighbouring pixels. In photos these differences are small numbers that compress well.
     *   1 = no filtering: stores the pixels as they are. ImageMagick documents 1 as the "sub" filter, but together with
     *       the compression levels used here 7.1.1 writes every row unfiltered, as it does for 2 to 4.
     *
     * "strategy": tells zlib what kind of data to expect (ImageMagick option "png:compression-strategy").
     *   0 = Z_DEFAULT_STRATEGY: looks for repeated sequences, which unfiltered flat areas are full of.
     *   1 = Z_FILTERED: made for filtered data, relies less on short repetitions and more on Huffman coding.
     */
    private const IMAGICK_ATTEMPTS = [
        // Photos and gradients: neighbouring pixels are similar, but rarely equal
        ['filter' => 5, 'strategy' => '1'],
        // Logos, icons and screenshots: large areas and patterns repeat exactly, filtering would only disturb that
        ['filter' => 1, 'strategy' => '0'],
    ];

    public function __construct(
        private readonly ImagineInterface $imagine
    ) {
    }

    /**
     * @param array $options Imagine save options, such as png_compression_level and alpha_channel
     * @return string the smallest PNG, which is the given one if no attempt was smaller
     */
    public function optimize(string $png, array $options = []): string
    {
        $image = $this->imagine->load($png);
        $image->interlace(ImageInterface::INTERLACE_NONE);
        $options += [
            'png_compression_level' => 9,
            'alpha_channel' => ImageInterface::ALPHACHANNEL_AUTO,
        ];

        if (!$image instanceof ImagickImage) {
            // Filter values differ between the drivers and GD ignores them, so a second attempt gains nothing
            return $this->smallest($png, $image->get('png', $options));
        }

        $smallest = $png;
        foreach (self::IMAGICK_ATTEMPTS as $attempt) {
            $image->getImagick()->setOption('png:compression-strategy', $attempt['strategy']);
            $smallest = $this->smallest(
                $smallest,
                $image->get('png', $options + ['png_compression_filter' => $attempt['filter']])
            );
        }
        return $smallest;
    }

    private function smallest(string $current, string $candidate): string
    {
        return strlen($candidate) < strlen($current) ? $candidate : $current;
    }
}
