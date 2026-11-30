<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class ImageOptimizationService
{
    /**
     * Automatically resize large raster images (max 1600px wide), strip EXIF metadata,
     * and encode to lightweight WebP before saving to disk.
     * Non-image files (e.g. PDFs) fall back cleanly to standard storage.
     */
    public static function storeOptimized(
        UploadedFile $file,
        string $directory,
        string $disk = 'public',
        int $maxWidth = 1600,
        int $quality = 82
    ): string {
        $mime = strtolower((string) ($file->getMimeType() ?: $file->getClientMimeType()));
        $convertibleMimes = ['image/jpeg', 'image/jpg', 'image/png', 'image/webp'];

        if (!in_array($mime, $convertibleMimes, true) || !function_exists('imagecreatefromstring') || !function_exists('imagewebp')) {
            return $file->store($directory, $disk);
        }

        $rawBytes = @file_get_contents($file->getRealPath());
        if ($rawBytes === false || $rawBytes === '') {
            return $file->store($directory, $disk);
        }

        $source = @imagecreatefromstring($rawBytes);
        if (!$source) {
            return $file->store($directory, $disk);
        }

        try {
            $origWidth = imagesx($source);
            $origHeight = imagesy($source);

            if ($origWidth <= 0 || $origHeight <= 0) {
                return $file->store($directory, $disk);
            }

            // Ensure true-color image with alpha support for WebP encoding
            if (!imageistruecolor($source)) {
                imagepalettetotruecolor($source);
            }
            imagealphablending($source, true);
            imagesavealpha($source, true);

            $target = $source;
            if ($origWidth > $maxWidth) {
                $newWidth = $maxWidth;
                $newHeight = max(1, (int) round(($origHeight / $origWidth) * $newWidth));
                $resized = imagecreatetruecolor($newWidth, $newHeight);
                imagealphablending($resized, false);
                imagesavealpha($resized, true);
                $transparent = imagecolorallocatealpha($resized, 0, 0, 0, 127);
                imagefilledrectangle($resized, 0, 0, $newWidth, $newHeight, $transparent);
                imagecopyresampled($resized, $source, 0, 0, 0, 0, $newWidth, $newHeight, $origWidth, $origHeight);
                $target = $resized;
            }

            ob_start();
            $encoded = imagewebp($target, null, $quality);
            $webpBytes = ob_get_clean();

            if ($target !== $source) {
                imagedestroy($target);
            }

            if (!$encoded || !is_string($webpBytes) || strlen($webpBytes) < 16) {
                return $file->store($directory, $disk);
            }

            $relativePath = trim($directory, '/') . '/' . Str::uuid()->toString() . '.webp';
            Storage::disk($disk)->put($relativePath, $webpBytes);

            return $relativePath;
        } finally {
            imagedestroy($source);
        }
    }
}
