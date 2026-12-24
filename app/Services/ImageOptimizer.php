<?php

namespace App\Services;

/** Makes smaller WebP copies of uploaded photos with PHP's built-in GD. */
class ImageOptimizer
{
    private const MAX_PIXELS = 40_000_000;

    /** @return bool False (and no file) when the photo can't be converted; the caller keeps the original. */
    public function toWebp(string $source, string $destination, int $maxSide = 1200, int $quality = 80): bool
    {
        if (! function_exists('imagewebp') || ! is_file($source)) {
            return false;
        }

        $size = @getimagesize($source);

        // Very large photos would need more memory than shared hosting allows.
        if (! $size || $size[0] * $size[1] > self::MAX_PIXELS) {
            return false;
        }

        $image = match ($size[2]) {
            IMAGETYPE_JPEG => @imagecreatefromjpeg($source),
            IMAGETYPE_PNG => @imagecreatefrompng($source),
            IMAGETYPE_WEBP => @imagecreatefromwebp($source),
            default => false,
        };

        if (! $image) {
            return false;
        }

        imagepalettetotruecolor($image);

        // Phones store portrait photos sideways with a "rotate me" note that WebP would lose.
        if ($size[2] === IMAGETYPE_JPEG && function_exists('exif_read_data')) {
            $angle = [3 => 180, 6 => 270, 8 => 90][@exif_read_data($source)['Orientation'] ?? 0] ?? 0;
            $image = $angle ? imagerotate($image, $angle, 0) : $image;
        }

        $scale = min(1, $maxSide / max(imagesx($image), imagesy($image)));
        $width = max(1, (int) round(imagesx($image) * $scale));
        $height = max(1, (int) round(imagesy($image) * $scale));

        $canvas = imagecreatetruecolor($width, $height);
        imagealphablending($canvas, false);
        imagesavealpha($canvas, true);
        imagecopyresampled($canvas, $image, 0, 0, 0, 0, $width, $height, imagesx($image), imagesy($image));

        if (! @imagewebp($canvas, $destination, $quality) || ! filesize($destination)) {
            @unlink($destination);

            return false;
        }

        return true;
    }
}
