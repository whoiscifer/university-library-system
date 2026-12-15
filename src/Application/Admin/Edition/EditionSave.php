<?php

declare(strict_types=1);

namespace App\Application\Admin\Edition;

use App\Entity\Book\Edition;
use App\Entity\FileSet;
use App\File\FileService;
use App\File\NoSupportedFileStore;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\File\Exception\FileException;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Throwable;

final readonly class EditionSave
{
    public function __construct(
        private EntityManagerInterface $em,
        private EditionEditDto $editionForm,
        private FileService $files,
    ) {
    }

    public function save(Edition $edition, FormInterface $form): bool
    {
        if (!$this->editionForm->applyRelations($form, $edition)) {
            return false;
        }

        $file = null;
        $upload = $form->get('cover')->getData();
        if ($upload instanceof UploadedFile) {
            try {
                $file = $this->files->Upload($upload);
                $file->set = new FileSet();
                $file->set->files->add($file);
                $edition->imageSet = $file->set;
            } catch (FileException|NoSupportedFileStore) {
                $form->get('cover')->addError(new FormError('Could not store the cover image. Try uploading it again.'));

                return false;
            }
        }

        try {
            $this->em->persist($edition);
            $this->em->flush();
        } catch (Throwable $error) {
            if (null !== $file) {
                $this->files->Delete($file);
            }
            if ($error instanceof UniqueConstraintViolationException) {
                $form->addError(new FormError('A record with these details already exists. Check the edition identifiers and try again.'));

                return false;
            }

            throw $error;
        }

        return true;
    }
}
