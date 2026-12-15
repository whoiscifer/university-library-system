<?php

declare(strict_types=1);

namespace App\File\Image\Processor;

use App\File\Image\FileImage;
use App\File\Image\Image;
use App\File\Image\ImageFormat;
use App\File\Image\ImageProcessingException;
use GdImage;
use Override;

final class ImageFormatConverter extends ImageProcessor
{
    public function __construct(
        Image                        $image,
        private readonly ImageFormat $targetFormat,
        private readonly ?int        $quality = null,
    )
    {
        parent::__construct($image);
    }

    #[Override]
    public function getImage(): GdImage
    {
        $tmp = tmpfile();
        if (!$tmp) {
            throw new ImageProcessingException('Can\'t create temporary file');
        }
        $tmpPath = stream_get_meta_data($tmp)['uri'];

        $success = $this->Save($tmpPath, $this->quality);
        if (!$success) {
            throw new ImageProcessingException('Failed to convert file');
        }
        fseek($tmp, 0);

        try {
            $image = new FileImage($tmpPath, $this->targetFormat);
        } finally {
            fclose($tmp);
        }
        return $image->getImage();
    }
}
