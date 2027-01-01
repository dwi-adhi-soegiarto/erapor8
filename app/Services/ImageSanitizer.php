<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Re-encode uploaded JPEG/PNG images via GD to strip embedded metadata,
 * trailing bytes, or polyglot payloads before storing on the public disk.
 */
class ImageSanitizer
{
    /**
     * Re-encode an uploaded image and save it under $directory on the public disk.
     *
     * @return string|null Relative path on the public disk (e.g. "images/<random>.png"), or null if invalid.
     */
    public static function storeSanitized(UploadedFile $file, string $directory): ?string
    {
        $raw = @file_get_contents($file->getRealPath());
        if ($raw === false || $raw === '') {
            return null;
        }

        $info = @getimagesizefromstring($raw);
        if (! $info || ! in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG], true)) {
            return null;
        }

        $img = @imagecreatefromstring($raw);
        if (! $img) {
            return null;
        }

        try {
            $isPng = $info[2] === IMAGETYPE_PNG;
            $width = imagesx($img);
            $height = imagesy($img);
            if ($width < 1 || $height < 1) {
                return null;
            }

            $canvas = imagecreatetruecolor($width, $height);
            if (! $canvas) {
                return null;
            }

            if ($isPng) {
                imagealphablending($canvas, false);
                imagesavealpha($canvas, true);
                $transparent = imagecolorallocatealpha($canvas, 0, 0, 0, 127);
                imagefilledrectangle($canvas, 0, 0, $width, $height, $transparent);
            } else {
                $white = imagecolorallocate($canvas, 255, 255, 255);
                imagefilledrectangle($canvas, 0, 0, $width, $height, $white);
            }

            imagecopy($canvas, $img, 0, 0, 0, 0, $width, $height);

            ob_start();
            $ok = $isPng ? imagepng($canvas, null, 6) : imagejpeg($canvas, null, 90);
            $encoded = ob_get_clean();
            imagedestroy($canvas);

            if (! $ok || $encoded === false || $encoded === '') {
                return null;
            }

            $ext = $isPng ? 'png' : 'jpg';
            $path = trim($directory, '/').'/'.Str::random(40).'.'.$ext;
            Storage::disk('public')->put($path, $encoded);

            return $path;
        } finally {
            imagedestroy($img);
        }
    }
}
