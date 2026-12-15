<?php

declare(strict_types=1);

namespace App\File\Image;

use GdImage;
use Override;

final readonly class FileImage implements Image
{
    public function __construct(
        private string $filepath,
        private ImageFormat $format,
    ) {

    }

    /**
     * @throws ImageProcessingException
     */
    #[Override]
    public function getImage(): GdImage
    {
        $image = match ($this->format) {
            ImageFormat::JPEG => imagecreatefromjpeg($this->filepath),
            ImageFormat::GIF => imagecreatefromgif($this->filepath),
            ImageFormat::WEBP => imagecreatefromwebp($this->filepath),
            ImageFormat::PNG => imagecreatefrompng($this->filepath),
        };
        if (!$image) {
            throw new ImageProcessingException("Failed to load file of format {$this->format->value}");
        }
        return $image;
    }

    #[Override]
    public function getFormat(): ImageFormat
    {
        return $this->format;
    }

    /**
     * @throws ImageProcessingException
     */
    #[Override]
    public function save(string $filepath, ?int $quality = null): bool
    {
        return match ($this->format) {
            ImageFormat::JPEG => imagejpeg($this->getImage(), $filepath, quality: $quality ?? -1),
            ImageFormat::GIF => imagegif($this->getImage(), $filepath),
            ImageFormat::WEBP => imagewebp($this->getImage(), $filepath, quality: $quality ?? -1),
            ImageFormat::PNG => imagepng($this->getImage(), $filepath, quality: $quality ?? -1),
        };
    }
}
