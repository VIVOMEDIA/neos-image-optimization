<?php
declare(strict_types=1);

namespace VIVOMEDIA\ImageOptimization\Tests\Functional;

trait ImageFixtures
{
    /** Opaque, with soft gradients and noise like a photo */
    protected function photo(int $size = 400): \Imagick
    {
        $image = new \Imagick();
        $image->setSize($size, $size);
        $image->readImage('gradient:#204060-#e0a040');
        $image->addNoiseImage(\Imagick::NOISE_GAUSSIAN);
        $image->setImageFormat('png');
        return $image;
    }

    /** Flat shapes on an opaque or transparent background, like a logo */
    protected function logo(string $background = '#ffffff', int $size = 400): \Imagick
    {
        $image = new \Imagick();
        $image->newImage($size, $size, new \ImagickPixel($background), 'png');
        $draw = new \ImagickDraw();
        foreach (['#e2001a', '#004b87', '#ffcc00'] as $index => $color) {
            $draw->setFillColor(new \ImagickPixel($color));
            $draw->circle(100 + $index * 90, 200, 140 + $index * 90, 240);
        }
        $image->drawImage($draw);
        return $image;
    }

    /** Encodes like Neos does at quality 80: RGBA, compression level 1 */
    protected function neosPng(\Imagick $image, bool $interlaced = false): string
    {
        $copy = clone $image;
        $copy->setInterlaceScheme($interlaced ? \Imagick::INTERLACE_PLANE : \Imagick::INTERLACE_NO);
        $copy->setImageFormat('png32');
        $copy->setImageCompressionQuality(15);
        return $copy->getImageBlob();
    }

    protected function assertSamePixels(string $expected, string $actual): void
    {
        $images = [];
        foreach ([$expected, $actual] as $content) {
            $image = new \Imagick();
            $image->readImageBlob($content);
            $geometry = $image->getImageGeometry();
            $images[] = [$geometry, md5(serialize($image->exportImagePixels(0, 0, $geometry['width'], $geometry['height'], 'RGBA', \Imagick::PIXEL_CHAR)))];
        }
        self::assertSame($images[0], $images[1], 'The pixels have changed');
    }

    /** Colour type from the PNG header: 2 = RGB, 6 = RGBA */
    protected function colorType(string $png): int
    {
        return ord($png[25]);
    }

    protected function isInterlaced(string $png): bool
    {
        return ord($png[28]) === 1;
    }
}
