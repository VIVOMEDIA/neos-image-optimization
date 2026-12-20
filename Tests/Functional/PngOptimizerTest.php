<?php
declare(strict_types=1);

namespace VIVOMEDIA\ImageOptimization\Tests\Functional;

use Imagine\Image\ImagineInterface;
use Neos\Flow\Tests\FunctionalTestCase;
use PHPUnit\Framework\Attributes\Test;
use VIVOMEDIA\ImageOptimization\Service\PngOptimizer;

class PngOptimizerTest extends FunctionalTestCase
{
    use ImageFixtures;

    /** @return array<string, array{ImagineInterface}> */
    private function drivers(): array
    {
        return ['Imagick' => new \Imagine\Imagick\Imagine(), 'GD' => new \Imagine\Gd\Imagine()];
    }

    #[Test]
    public function opaqueImagesGetSmallerAndLoseOnlyTheAlphaChannel(): void
    {
        foreach ($this->drivers() as $name => $driver) {
            foreach ([$this->photo(), $this->logo()] as $image) {
                $png = $this->neosPng($image);
                self::assertSame(6, $this->colorType($png));
                $optimized = (new PngOptimizer($driver))->optimize($png);
                self::assertLessThan(strlen($png), strlen($optimized), $name);
                self::assertNotSame(6, $this->colorType($optimized), $name);
                $this->assertSamePixels($png, $optimized);
            }
        }
    }

    #[Test]
    public function transparencyIsKept(): void
    {
        foreach ($this->drivers() as $name => $driver) {
            $png = $this->neosPng($this->logo('rgba(0,0,0,0)'));
            $optimized = (new PngOptimizer($driver))->optimize($png);
            self::assertLessThan(strlen($png), strlen($optimized), $name);
            $image = new \Imagick();
            $image->readImageBlob($optimized);
            self::assertEquals(0, $image->getImagePixelColor(0, 0)->getColorValue(\Imagick::COLOR_ALPHA), $name);
            self::assertEquals(1, $image->getImagePixelColor(100, 200)->getColorValue(\Imagick::COLOR_ALPHA), $name);
        }
    }

    #[Test]
    public function interlacingIsRemoved(): void
    {
        foreach ($this->drivers() as $name => $driver) {
            $png = $this->neosPng($this->photo(), true);
            self::assertTrue($this->isInterlaced($png));
            $optimized = (new PngOptimizer($driver))->optimize($png);
            self::assertFalse($this->isInterlaced($optimized), $name);
            $this->assertSamePixels($png, $optimized);
        }
    }

    #[Test]
    public function anAlreadyOptimizedPngIsNotReplaced(): void
    {
        $optimizer = new PngOptimizer(new \Imagine\Imagick\Imagine());
        $optimized = $optimizer->optimize($this->neosPng($this->logo()));
        self::assertSame($optimized, $optimizer->optimize($optimized));
    }
}
