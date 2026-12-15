<?php

declare(strict_types=1);

namespace App\File\Image\Processor;

use App\File\Image\Image;
use App\File\Image\ImageProcessingException;
use GdImage;
use Override;

final class ImageScaler extends ImageProcessor
{

    /**
     * @param Image $image
     * @param float $targetScale
     * @param int $mode One of IMG_NEAREST_NEIGHBOUR, IMG_BILINEAR_FIXED, IMG_BICUBIC, IMG_BICUBIC_FIXED
     */
    public function __construct(
        Image                   $image,
        private readonly float  $targetScale,
        private readonly int    $mode = IMG_BILINEAR_FIXED,
    )
    {
        parent::__construct($image);
    }

    #[Override]
    public function getImage(): GdImage
    {
        $image = parent::getImage();
        $currentWidth = imagesx($image);
        $targetWidth = (int)floor($currentWidth * $this->targetScale);

        $image = imagescale($image, $targetWidth, mode: $this->mode);
        if (!$image) {
            throw new ImageProcessingException('Failed to crop image');
        }
        return $image;
    }
}
