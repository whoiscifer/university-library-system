<?php

declare(strict_types=1);

namespace App\Application\User\Enquiry;

use App\Application\Enquiry\EnquiryReplyFormType;
use App\Entity\Enquiry;
use App\Entity\EnquiryReply;
use App\Entity\User;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/enquiry')]
final class UserEnquiryController extends AbstractController
{
    #[Route('/history', name: 'app_user_enquiries', methods: ['GET'])]
    public function index(
        Request $request,
        UserEnquiryFacade $enquiries,
        EnquiryImageStorage $imageStorage,
    ): Response
    {
        $user = $this->getUser();
        if (!$user instanceof User) {
            throw $this->createAccessDeniedException();
        }

        if ($request->isMethod('GET') && $request->query->has('enquiry_image')) {
            $enquiry = $enquiries->findEnquiry($request->query->getInt('enquiry_image'));
            if (!$enquiry instanceof Enquiry || !$this->canViewEnquiry($user, $enquiry)) {
                throw $this->createNotFoundException('Image not found.');
            }

            return $this->imageResponse($enquiry->imageFilename, $imageStorage);
        }

        if ($request->isMethod('GET') && $request->query->has('reply_image')) {
            $reply = $enquiries->findReply($request->query->getInt('reply_image'));
            if (!$reply instanceof EnquiryReply || !$this->canViewEnquiry($user, $reply->enquiry)) {
                throw $this->createNotFoundException('Image not found.');
            }

            return $this->imageResponse($reply->imageFilename, $imageStorage);
        }

        return $this->render('user/enquiry.html.twig', [
            'form' => $this->createForm(UserEnquiryFormType::class)->createView(),
            'enquiries' => $enquiries->enquiriesFor($user),
        ]);
    }

    #[Route('/history', name: 'app_user_enquiry_submit', methods: ['POST'])]
    public function submit(
        Request $request,
        UserEnquiryFacade $enquiries,
    ): Response
    {
        $user = $this->getUser();
        if (!$user instanceof User) {
            throw $this->createAccessDeniedException();
        }

        $enquiry = new Enquiry();
        $form = $this->createForm(UserEnquiryFormType::class, $enquiry);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $image = $form->get('image')->getData();
            $enquiries->submit($enquiry, $user, $image instanceof UploadedFile ? $image : null);

            $this->addFlash('success', 'Your enquiry has been submitted.');

            return $this->redirectToRoute('app_user_enquiries', status: Response::HTTP_SEE_OTHER);
        }

        return $this->render('user/enquiry.html.twig', [
            'form' => $form,
            'enquiries' => $enquiries->enquiriesFor($user),
        ]);
    }

    #[Route('/{id}', name: 'app_user_enquiry_show', methods: ['GET'], requirements: ['id' => '\\d+'])]
    public function show(#[MapEntity(id: 'id')] Enquiry $enquiry): Response
    {
        $user = $this->getUser();
        if (!$user instanceof User) {
            throw $this->createAccessDeniedException();
        }

        if ($enquiry->user->id !== $user->id) {
            throw $this->createNotFoundException('Enquiry not found.');
        }

        return $this->render('user/enquiry_show.html.twig', [
            'enquiry' => $enquiry,
            'replyForm' => $this->createForm(EnquiryReplyFormType::class, new EnquiryReply(), [
                'csrf_token_id' => 'user_enquiry_reply_' . $enquiry->id,
            ])->createView(),
        ]);
    }

    #[Route('/{id}/reply', name: 'app_user_enquiry_reply', methods: ['POST'], requirements: ['id' => '\\d+'])]
    public function reply(
        #[MapEntity(id: 'id')] Enquiry $enquiry,
        Request $request,
        UserEnquiryFacade $enquiries,
    ): Response
    {
        $user = $this->getUser();
        if (!$user instanceof User) {
            throw $this->createAccessDeniedException();
        }

        if ($enquiry->user->id !== $user->id) {
            throw $this->createNotFoundException('Enquiry not found.');
        }

        $reply = new EnquiryReply();
        $form = $this->createForm(EnquiryReplyFormType::class, $reply, [
            'csrf_token_id' => 'user_enquiry_reply_' . $enquiry->id,
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $image = $form->get('image')->getData();
            $enquiries->addReply($reply, $enquiry, $user, $image instanceof UploadedFile ? $image : null);

            $this->addFlash('success', 'Your reply has been sent. Staff will review it.');

            return $this->redirectToRoute('app_user_enquiry_show', ['id' => $enquiry->id], Response::HTTP_SEE_OTHER);
        }

        return $this->render('user/enquiry_show.html.twig', [
            'enquiry' => $enquiry,
            'replyForm' => $form->createView(),
        ]);
    }

    private function canViewEnquiry(User $user, Enquiry $enquiry): bool
    {
        return $enquiry->user->id === $user->id
            || $this->isGranted('ROLE_STAFF')
            || $this->isGranted('ROLE_ADMIN');
    }

    private function imageResponse(?string $filename, EnquiryImageStorage $imageStorage): Response
    {
        if ($filename === null) {
            throw $this->createNotFoundException('Image not found.');
        }

        $path = $imageStorage->path($filename);
        if (!is_file($path)) {
            throw $this->createNotFoundException('Image not found.');
        }

        $response = new BinaryFileResponse($path);
        $response->headers->set('Content-Type', mime_content_type($path) ?: 'application/octet-stream');
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->setContentDisposition(ResponseHeaderBag::DISPOSITION_INLINE, basename($path));
        $response->setPrivate();
        $response->headers->addCacheControlDirective('no-store');

        return $response;
    }
}
