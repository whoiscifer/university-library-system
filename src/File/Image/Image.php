<?php

declare(strict_types=1);

namespace App\File\Image;

use GdImage;

interface Image
{
    /**
     * @return GdImage
     * @throws ImageProcessingException
     */
    public function getImage(): GdImage;

    /**
     * @return ImageFormat
     */
    public function getFormat(): ImageFormat;

    /**
     * @param string $filepath
     * @param int|null $quality
     * @return bool
     */
    public function save(string $filepath, ?int $quality = null): bool;
}
