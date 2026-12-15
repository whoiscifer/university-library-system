<?php

declare(strict_types=1);

namespace App\Application\User\Enquiry;

use App\Entity\Enquiry;
use App\Entity\EnquiryReply;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * Coordinates the persistence and attachment handling for user enquiry actions.
 */
final readonly class UserEnquiryFacade
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private EnquiryImageStorage $imageStorage,
    ) {
    }

    /**
     * @return list<Enquiry>
     */
    public function enquiriesFor(User $user): array
    {
        return $this->entityManager->getRepository(Enquiry::class)->findBy(
            ['user' => $user],
            ['submittedAt' => 'DESC'],
        );
    }

    public function findEnquiry(int $id): ?Enquiry
    {
        $enquiry = $this->entityManager->getRepository(Enquiry::class)->find($id);

        return $enquiry instanceof Enquiry ? $enquiry : null;
    }

    public function findReply(int $id): ?EnquiryReply
    {
        $reply = $this->entityManager->getRepository(EnquiryReply::class)->find($id);

        return $reply instanceof EnquiryReply ? $reply : null;
    }

    public function submit(Enquiry $enquiry, User $user, ?UploadedFile $image): void
    {
        $enquiry->user = $user;
        $enquiry->imageFilename = $image === null ? null : $this->imageStorage->store($image);

        $this->entityManager->persist($enquiry);
        $this->entityManager->flush();
    }

    public function addReply(EnquiryReply $reply, Enquiry $enquiry, User $author, ?UploadedFile $image): void
    {
        if ($image !== null) {
            $reply->imageFilename = $this->imageStorage->store($image);
        }

        $reply->enquiry = $enquiry;
        $reply->author = $author;
        $enquiry->replies->add($reply);
        $enquiry->status = 'new';

        $this->entityManager->persist($reply);
        $this->entityManager->flush();
    }
}
