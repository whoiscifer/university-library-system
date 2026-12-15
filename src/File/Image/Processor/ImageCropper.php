<?php

declare(strict_types=1);

namespace App\File\Image\Processor;

use App\File\Image\Image;
use App\File\Image\ImageProcessingException;
use GdImage;
use Override;

final class ImageCropper extends ImageProcessor
{
    public function __construct(
        Image                $image,
        private readonly int $topLeftX,
        private readonly int $topLeftY,
        private readonly int $width,
        private readonly int $height,
    )
    {
        parent::__construct($image);
    }

    /**
     * @throws ImageProcessingException
     */
    #[Override]
    public function getImage(): GdImage
    {
        $image = imagecrop(parent::getImage(), [
            'x' => $this->topLeftX,
            'y' => $this->topLeftY,
            'width' => $this->width,
            'height' => $this->height
        ]);
        if (!$image) {
            throw new ImageProcessingException('Failed to crop image');
        }
        return $image;
    }
}
