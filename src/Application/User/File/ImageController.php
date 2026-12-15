<?php

declare(strict_types=1);

namespace App\Application\User\File;

use App\Entity\File;
use App\File\FileStoreFactory;
use App\File\Image\FileImage;
use App\File\Image\ImageFormat;
use App\File\Image\ImageProcessingException;
use App\File\Image\Processor\ImageCropper;
use App\File\Image\Processor\ImageFormatConverter;
use App\File\Image\Processor\ImageResizer;
use App\File\Image\Processor\ImageScaler;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\HttpKernel\Attribute\MapQueryString;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/image', requirements: ['id' => '\d+'])]
final class ImageController extends AbstractController
{
    public function __construct(
        private readonly FileStoreFactory $filestores,
        private readonly Filesystem       $filesystem
    )
    {
    }

    /**
     * @throws ImageProcessingException
     */
    #[Route('/{id}', name: 'app_image')]
    public function processImage(File $file, #[MapQueryString] ImageProcessQuery $query): Response
    {
        $filestore = $this->filestores->getSupported($file->path);
        if ($filestore == null) {
            throw $this->createNotFoundException();
        }

        $format = ImageFormat::tryFrom($file->mimetype);
        if ($format == null) {
            throw $this->createNotFoundException();
        }

        $imagePath = $filestore->Download($file->path);
        if ($imagePath == null) {
            throw $this->createNotFoundException();
        }

        $image = new FileImage($imagePath, $format);
        if ($query->scale != null) {
            $image = new ImageScaler($image, $query->scale);
        }
        if (($dimension = $query->getWidthHeight()) != null) {
            $image = new ImageResizer($image, $dimension['width'], $dimension['height']);
        }
        if (($crop = $query->getCropping()) != null) {
            $image = new ImageCropper($image, $crop['x'], $crop['y'], $crop['width'], $crop['height']);
        }
        if ($query->format != null) {
            $image = new ImageFormatConverter($image, $query->format, $query->quality);
        }

        $tmpPath = $this->filesystem->tempnam('/tmp', 'prefix_');
        $image->save($tmpPath);

        $response = new BinaryFileResponse($tmpPath, 200);
        $response->headers->set('Content-Type', $file->mimetype ?: 'application/octet-stream');
        $response->setContentDisposition(ResponseHeaderBag::DISPOSITION_INLINE, $file->filename);
        return $response;
    }
}
