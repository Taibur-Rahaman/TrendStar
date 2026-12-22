<?php

namespace App\Support;

use Closure;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Re-encodes an uploaded image to WebP on the public disk (Brief 6).
 * Decoding and re-encoding through GD also drops EXIF / GPS metadata, so a
 * phone photo never leaks where it was taken. Large images are scaled down
 * to $maxSide pixels on the longest side.
 */
final class WebpImage
{
    public const RULES = ['image', 'mimes:jpg,jpeg,png,webp', 'max:5120'];

    /**
     * Validation rule companion to RULES: the mime sniff behind 'image' /
     * 'mimes' only reads the file header, so a truncated or corrupt image
     * passes validation and then fails GD decoding in store() as an
     * uncaught RuntimeException (500). Decoding once here turns that into
     * a normal validation error on the field, before anything is stored.
     * Files whose sniffed mime is outside the allowed set are left to the
     * 'mimes' rule so the user sees one error, not two.
     */
    public static function decodableRule(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            if (! $value instanceof UploadedFile) {
                return;
            }
            if (! in_array($value->getMimeType(), ['image/jpeg', 'image/png', 'image/webp'], true)) {
                return;
            }
            $path = $value->getRealPath();
            $decoded = $path === false ? false : @imagecreatefromstring((string) file_get_contents($path));
            if ($decoded === false) {
                $fail('The :attribute could not be read as an image. Please choose a valid JPG, PNG or WebP file.');
            } else {
                imagedestroy($decoded);
            }
        };
    }

    public static function store(UploadedFile $file, string $directory, int $maxSide = 1200, int $quality = 82): string
    {
        $source = @imagecreatefromstring((string) file_get_contents($file->getRealPath()));
        if ($source === false) {
            throw new RuntimeException('The uploaded file is not a readable image.');
        }

        $width = imagesx($source);
        $height = imagesy($source);
        $scale = min(1, $maxSide / max($width, $height));
        $targetW = max(1, (int) round($width * $scale));
        $targetH = max(1, (int) round($height * $scale));

        $canvas = imagecreatetruecolor($targetW, $targetH);
        if ($canvas === false) {
            imagedestroy($source);
            throw new RuntimeException('The uploaded file is not a readable image.');
        }
        imagealphablending($canvas, false);
        imagesavealpha($canvas, true);
        imagecopyresampled($canvas, $source, 0, 0, 0, 0, $targetW, $targetH, $width, $height);

        ob_start();
        $encoded = imagewebp($canvas, null, $quality);
        $bytes = (string) ob_get_clean();
        imagedestroy($source);
        imagedestroy($canvas);
        if ($encoded === false || $bytes === '') {
            throw new RuntimeException('The uploaded file is not a readable image.');
        }

        $path = trim($directory, '/').'/'.Str::uuid().'.webp';
        Storage::disk('public')->put($path, $bytes);

        return $path;
    }

    public static function delete(?string $path): void
    {
        if ($path !== null && $path !== '') {
            Storage::disk('public')->delete($path);
        }
    }

    public static function url(?string $path): ?string
    {
        return $path ? Storage::disk('public')->url($path) : null;
    }
}
