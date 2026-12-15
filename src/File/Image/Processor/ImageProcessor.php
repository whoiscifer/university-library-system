<?php

declare(strict_types=1);

namespace App\File\Image\Processor;

use App\File\Image\Image;
use App\File\Image\ImageFormat;
use App\File\Image\ImageProcessingException;
use GdImage;
use Override;

abstract class ImageProcessor implements Image
{
    public function __construct(
        private readonly Image $image
    )
    {
    }

    #[Override]
    public function getImage(): GdImage
    {
        return $this->image->getImage();
    }

    #[Override]
    public function getFormat(): ImageFormat
    {
        return $this->image->getFormat();
    }

    /**
     * @throws ImageProcessingException
     */
    #[Override]
     public function save(string $filepath, ?int $quality = null): bool
     {
         return match ($this->getFormat()) {
             ImageFormat::JPEG => imagejpeg($this->getImage(), $filepath, quality: $quality ?? -1),
             ImageFormat::GIF => imagegif($this->getImage(), $filepath),
             ImageFormat::WEBP => imagewebp($this->getImage(), $filepath, quality: $quality ?? -1),
             ImageFormat::PNG => imagepng($this->getImage(), $filepath, quality: $quality ?? -1),
         };
     }
 }
