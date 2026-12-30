<?php

declare(strict_types=1);

namespace App;

final class Uploader
{
    private const ALLOWED = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
        'image/gif' => 'gif',
        'image/svg+xml' => 'svg',
    ];

    public static function store(array $file, string $folder): array
    {
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            throw new \RuntimeException('Image upload failed.');
        }

        if (($file['size'] ?? 0) > 5 * 1024 * 1024) {
            throw new \RuntimeException('Image must be 5 MB or smaller.');
        }

        $tmp = $file['tmp_name'] ?? '';
        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $mime = $finfo->file($tmp) ?: '';

        if (!isset(self::ALLOWED[$mime])) {
            throw new \RuntimeException('Only JPG, PNG, WEBP, GIF, and SVG images are allowed.');
        }

        $dir = dirname(__DIR__) . '/public/uploads/' . $folder;
        if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new \RuntimeException('Unable to create upload directory.');
        }

        $filename = bin2hex(random_bytes(16)) . '.' . self::ALLOWED[$mime];
        $destination = $dir . '/' . $filename;

        if (!move_uploaded_file($tmp, $destination)) {
            throw new \RuntimeException('Unable to save uploaded image.');
        }

        return [
            'path' => '/uploads/' . $folder . '/' . $filename,
            'mime_type' => $mime,
            'file_size' => (int) $file['size'],
        ];
    }

    public static function delete(?string $publicPath): void
    {
        if (!$publicPath || !str_starts_with($publicPath, '/uploads/')) {
            return;
        }

        $full = dirname(__DIR__) . '/public' . $publicPath;
        if (is_file($full)) {
            unlink($full);
        }
    }
}
