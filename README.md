# VIVOMEDIA.ImageOptimization

**Replaces `jpegtran` and `optipng` for the images Neos generates.** Neos 8.4 and 9 create JPEG and PNG thumbnails of
practically the same size, using only the image library that Neos already works with. There are no binaries to install,
no Node.js packages and no shell calls.

| Compared with | Result with ImageMagick |
|---|---|
| `jpegtran -optimize -progressive` | **identical files**, byte for byte (62 of 62 JPEGs) |
| `optipng -o2` | **0.4% larger** in total, 2.4% for the worst image (34 PNGs) |

> **Only ImageMagick provides the full savings.** Use the `Imagick` driver (`Neos.Imagine.driver`). 

## PNG: lossless compaction

Generated PNGs become **about 25% smaller without changing a single visible pixel**

- **Smallest of two encodings:** like optipng, the package tries several ways to write the same image and keeps the
  smallest. One suits photos, the other logos and flat graphics. This needs ImageMagick, other drivers use one encoding.
- **Maximum compression:** level 9 instead of the low level Neos derives from the image quality. For PNG, the level only
  affects file size and encoding time, never quality.
- **No unused alpha channel:** it is dropped if the image is fully opaque. Transparency is kept.
- **No interlacing:** it makes PNGs about 23% larger.

## JPEG: progressive, like jpegtran

- **Progressive:** about 2% smaller, with the same quality. Browsers can show a preview while the image is loading.
- **4:2:0 chroma subsampling:** stores color at a lower resolution than brightness. Unlike the rest, this is not lossless,
  but hardly visible in photos. jpegtran does not do this. Set `jpeg_sampling_factors: ~` to leave
  the sampling to ImageMagick. GD ignores this setting.

Both are plain settings, JPEGs are still encoded only once.

## What is not optimized

Uploaded originals are never changed, and neither is a PNG that Neos only copies because no adjustment applies.
SVG and GIF are not optimized, so tools like `svgo` and `gifsicle` are not replaced.

## Configuration

These are the defaults:

```yaml
Neos:
  Media:
    image:
      defaultOptions:
        jpeg_sampling_factors: [2]
        interlace: '%\Imagine\Image\ImageInterface::INTERLACE_PLANE%'
        interlaceFormats: ['jpg', 'jpeg']
        png_compression_level: 9
        alpha_channel: '%\Imagine\Image\ImageInterface::ALPHACHANNEL_AUTO%'

VIVOMEDIA:
  ImageOptimization:
    png:
      enabled: true
```

`VIVOMEDIA.ImageOptimization.png.enabled` switches the lossless PNG compaction. With `false`, Neos writes each PNG once,
with the configured level.

Neos does not know `interlaceFormats` yet and overwrites `png_compression_level`. `MediaSettingsAspect` makes both work
the way they are proposed for the core, so the configuration can stay as it is once Neos supports them.

Existing thumbnails only change once they are generated again:

```bash
./flow media:clearthumbnails
./flow flow:cache:flushone --identifier Neos_Fusion_Content
```
