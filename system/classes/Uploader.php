<?php

declare(strict_types=1);

namespace Banqiao\System;

use GdImage;

/**
 * 图片上传校验与重编码。
 *
 * 不信任原文件名、扩展名与客户端 MIME；图片会被解码后重新编码，
 * 从而移除元数据、尾随载荷和伪装的多格式内容。
 */
final class Uploader
{
    public const MAX_BYTES = 2 * 1024 * 1024;
    private const MAX_DIMENSION = 5000;
    private const MAX_PIXELS = 10_000_000;

    /**
     * @param array<string, mixed> $file
     * @return array{path: string, url: string, width: int, height: int, mime: string}
     */
    public static function storeImage(array $file): array
    {
        $error = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
        if ($error !== UPLOAD_ERR_OK) {
            $message = match ($error) {
                UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => '图片超过服务器允许的大小。',
                UPLOAD_ERR_NO_FILE => '请选择要上传的图片。',
                default => '图片上传失败，请重试。',
            };
            throw new HttpException(422, $message);
        }

        $tmpName = (string) ($file['tmp_name'] ?? '');
        $size = (int) ($file['size'] ?? 0);
        if ($tmpName === '' || !is_uploaded_file($tmpName)) {
            throw new HttpException(422, '上传文件来源无效。');
        }
        if ($size <= 0 || $size > self::MAX_BYTES) {
            throw new HttpException(422, '图片大小不能超过 2 MB。');
        }

        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $mime = (string) $finfo->file($tmpName);
        $allowed = [
            'image/jpeg' => IMAGETYPE_JPEG,
            'image/png' => IMAGETYPE_PNG,
            'image/webp' => IMAGETYPE_WEBP,
            'image/gif' => IMAGETYPE_GIF,
        ];
        if (!isset($allowed[$mime])) {
            throw new HttpException(422, '仅支持 JPG、PNG、WebP 或 GIF 图片。');
        }

        $info = @getimagesize($tmpName);
        if (!is_array($info) || (int) $info[2] !== $allowed[$mime]) {
            throw new HttpException(422, '图片内容与格式不匹配。');
        }
        $width = (int) $info[0];
        $height = (int) $info[1];
        if (
            $width < 1
            || $height < 1
            || $width > self::MAX_DIMENSION
            || $height > self::MAX_DIMENSION
            || $width * $height > self::MAX_PIXELS
        ) {
            throw new HttpException(422, '图片尺寸过大，最大支持 5000 像素且总像素不超过 1000 万。');
        }
        if (!extension_loaded('gd')) {
            throw new \RuntimeException('服务器未启用 GD 扩展，无法处理图片上传。');
        }

        $source = self::decode($tmpName, $mime);
        if (!$source instanceof GdImage) {
            throw new HttpException(422, '图片解码失败，文件可能已损坏。');
        }

        $keepAlpha = in_array($mime, ['image/png', 'image/webp', 'image/gif'], true);
        $extension = 'png';
        $outputMime = 'image/png';
        if ($mime === 'image/jpeg') {
            $extension = 'jpg';
            $outputMime = 'image/jpeg';
        } elseif ($mime === 'image/webp' && function_exists('imagewebp')) {
            $extension = 'webp';
            $outputMime = 'image/webp';
        }

        $relativeDirectory = 'content/uploads/' . date('Y/m');
        $absoluteDirectory = BANQIAO_ROOT . '/' . $relativeDirectory;
        if (!is_dir($absoluteDirectory) && !mkdir($absoluteDirectory, 0755, true) && !is_dir($absoluteDirectory)) {
            throw new \RuntimeException('无法创建上传目录，请检查 content/uploads 的写权限。');
        }
        if (!is_writable($absoluteDirectory)) {
            throw new \RuntimeException('上传目录不可写，请检查 content/uploads 的权限。');
        }

        $filename = bin2hex(random_bytes(16)) . '.' . $extension;
        $absolutePath = $absoluteDirectory . '/' . $filename;
        $relativePath = $relativeDirectory . '/' . $filename;

        self::encode($source, $absolutePath, $outputMime, $keepAlpha);
        if (!is_file($absolutePath) || filesize($absolutePath) === 0) {
            throw new \RuntimeException('图片保存失败，请检查目录权限。');
        }
        @chmod($absolutePath, 0644);

        return [
            'path' => $relativePath,
            'url' => url($relativePath),
            'width' => $width,
            'height' => $height,
            'mime' => $outputMime,
        ];
    }

    /**
     * 保存服务端生成的图片（例如 AI 配图），居中裁切并缩放到指定尺寸。
     *
     * @return array{path: string, url: string, width: int, height: int, mime: string}
     */
    public static function storeGeneratedImage(string $bytes, int $targetWidth, int $targetHeight): array
    {
        if (
            $bytes === ''
            || strlen($bytes) > 25 * 1024 * 1024
            || $targetWidth < 1
            || $targetHeight < 1
            || $targetWidth > self::MAX_DIMENSION
            || $targetHeight > self::MAX_DIMENSION
        ) {
            throw new HttpException(422, '生成的图片数据无效或过大。');
        }
        $info = @getimagesizefromstring($bytes);
        if (!is_array($info) || empty($info[0]) || empty($info[1])) {
            throw new HttpException(422, 'AI 接口返回的内容不是有效图片。');
        }
        $width = (int) $info[0];
        $height = (int) $info[1];
        $type = (int) ($info[2] ?? 0);
        if (
            !in_array($type, [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP, IMAGETYPE_GIF], true)
            || $width > self::MAX_DIMENSION
            || $height > self::MAX_DIMENSION
            || $width * $height > self::MAX_PIXELS
        ) {
            throw new HttpException(422, 'AI 返回的图片格式不受支持或尺寸过大。');
        }
        if (!extension_loaded('gd')) {
            throw new \RuntimeException('服务器未启用 GD 扩展，无法保存 AI 配图。');
        }
        $source = @imagecreatefromstring($bytes);
        if (!$source instanceof GdImage) {
            throw new HttpException(422, 'AI 返回的图片无法解码。');
        }

        $targetRatio = $targetWidth / $targetHeight;
        $sourceRatio = $width / $height;
        if ($sourceRatio > $targetRatio) {
            $cropHeight = $height;
            $cropWidth = max(1, (int) round($height * $targetRatio));
            $sourceX = (int) floor(($width - $cropWidth) / 2);
            $sourceY = 0;
        } else {
            $cropWidth = $width;
            $cropHeight = max(1, (int) round($width / $targetRatio));
            $sourceX = 0;
            $sourceY = (int) floor(($height - $cropHeight) / 2);
        }
        $target = imagecreatetruecolor($targetWidth, $targetHeight);
        if (!$target instanceof GdImage) {
            imagedestroy($source);
            throw new \RuntimeException('无法分配 AI 配图内存。');
        }
        $white = imagecolorallocate($target, 255, 255, 255);
        imagefill($target, 0, 0, (int) $white);
        imagecopyresampled(
            $target,
            $source,
            0,
            0,
            $sourceX,
            $sourceY,
            $targetWidth,
            $targetHeight,
            $cropWidth,
            $cropHeight
        );

        try {
            $relativeDirectory = 'content/uploads/' . date('Y/m');
            $absoluteDirectory = BANQIAO_ROOT . '/' . $relativeDirectory;
            if (!is_dir($absoluteDirectory) && !mkdir($absoluteDirectory, 0755, true) && !is_dir($absoluteDirectory)) {
                throw new \RuntimeException('无法创建上传目录，请检查 content/uploads 的写权限。');
            }
            if (!is_writable($absoluteDirectory)) {
                throw new \RuntimeException('上传目录不可写，请检查 content/uploads 的权限。');
            }
            $filename = bin2hex(random_bytes(16)) . '.jpg';
            $absolutePath = $absoluteDirectory . '/' . $filename;
            $relativePath = $relativeDirectory . '/' . $filename;
            if (imagejpeg($target, $absolutePath, 90) !== true) {
                throw new \RuntimeException('AI 配图保存失败。');
            }
            if (!is_file($absolutePath) || filesize($absolutePath) === 0) {
                throw new \RuntimeException('AI 配图保存失败，请检查目录权限。');
            }
            @chmod($absolutePath, 0644);
        } finally {
            imagedestroy($source);
            imagedestroy($target);
        }

        return [
            'path' => $relativePath,
            'url' => url($relativePath),
            'width' => $targetWidth,
            'height' => $targetHeight,
            'mime' => 'image/jpeg',
        ];
    }

    private static function decode(string $path, string $mime): GdImage|false
    {
        return match ($mime) {
            'image/jpeg' => @imagecreatefromjpeg($path),
            'image/png' => @imagecreatefrompng($path),
            'image/webp' => @imagecreatefromwebp($path),
            'image/gif' => @imagecreatefromgif($path),
            default => false,
        };
    }

    private static function encode(GdImage $source, string $destination, string $mime, bool $keepAlpha): void
    {
        $width = imagesx($source);
        $height = imagesy($source);
        $target = imagecreatetruecolor($width, $height);
        if (!$target instanceof GdImage) {
            imagedestroy($source);
            throw new \RuntimeException('无法分配图片内存。');
        }

        if ($keepAlpha) {
            imagealphablending($target, false);
            imagesavealpha($target, true);
            $transparent = imagecolorallocatealpha($target, 0, 0, 0, 127);
            imagefill($target, 0, 0, (int) $transparent);
        } else {
            $white = imagecolorallocate($target, 255, 255, 255);
            imagefill($target, 0, 0, (int) $white);
        }
        imagecopyresampled($target, $source, 0, 0, 0, 0, $width, $height, $width, $height);

        try {
            $saved = match ($mime) {
                'image/jpeg' => imagejpeg($target, $destination, 88),
                'image/webp' => imagewebp($target, $destination, 86),
                default => imagepng($target, $destination, 6),
            };
            if ($saved !== true) {
                throw new \RuntimeException('图片重编码失败。');
            }
        } finally {
            imagedestroy($source);
            imagedestroy($target);
        }
    }
}
