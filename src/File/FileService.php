<?php

declare(strict_types=1);

namespace App\File;

use App\Entity\File;
use App\Entity\FileSet;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * @api
 */
final readonly class FileService
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private FileStoreFactory       $fileStores,
    )
    {
    }

    /**
     * @param UploadedFile $upload
     * @return File
     * @throws NoSupportedFileStore
     */
    public function Upload(UploadedFile $upload): File
    {
        $fileStore = $this->fileStores->getPreferred($upload);
        if ($fileStore == null) {
            throw new NoSupportedFileStore();
        }

        $file = new File();
        $file->filename = mb_substr($upload->getClientOriginalName(), 0, 255);
        $file->bytesSize = $upload->getSize() ?: -1;
        $file->mimetype = $upload->getMimeType() ?? $upload->getClientMimeType();
        $file->path = $fileStore->Save($upload);

        if ($file->path == null) {
            throw new NoSupportedFileStore();
        }

        return $file;
    }

    public function Delete(File $file): bool
    {
        return $this->fileStores->getSupported($file->path)
            ?->Delete($file->path) ?? false;
    }

    /**
     * @param UploadedFile ...$uploads
     * @return FileSet
     * @throws NoSupportedFileStore
     */
    public function UploadAll(UploadedFile...$uploads): FileSet
    {
        $fileSet = new FileSet();

        foreach ($uploads as $upload) {
            $file = $this->upload($upload);
            $file->set = $fileSet;

            $fileSet->files->add($file);
        }

        $this->entityManager->persist($fileSet);
        $this->entityManager->flush();

        return $fileSet;
    }
}
