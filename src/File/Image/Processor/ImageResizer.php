<?php

declare(strict_types=1);

namespace App\File\Image\Processor;

use App\File\Image\Image;
use App\File\Image\ImageProcessingException;
use GdImage;
use Override;

final  class ImageResizer extends ImageProcessor
{
    /**
     * @param Image $image
     * @param int $targetWidth
     * @param ?int $targetHeight
     * @param int $mode One of IMG_NEAREST_NEIGHBOUR, IMG_BILINEAR_FIXED, IMG_BICUBIC, IMG_BICUBIC_FIXED
     */
    public function __construct(
        Image                   $image,
        private readonly int    $targetWidth,
        private readonly ?int   $targetHeight = null,
        private readonly int    $mode = IMG_BILINEAR_FIXED,
    )
    {
        parent::__construct($image);
    }

    #[Override]
    public function getImage(): GdImage
    {
        $image = imagescale(parent::getImage(), width: $this->targetWidth, height: $this->targetHeight ?? -1, mode: $this->mode);
        if (!$image) {
            throw new ImageProcessingException('Failed to crop image');
        }
        return $image;
    }
}
