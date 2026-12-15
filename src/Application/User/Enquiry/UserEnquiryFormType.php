<?php

declare(strict_types=1);

namespace App\Application\User\Enquiry;

use App\Entity\Enquiry;
use App\Entity\FacilityType;
use Override;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Event\PostSubmitEvent;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * @template-extends AbstractType<Enquiry>
 */
final class UserEnquiryFormType extends AbstractType
{
    #[Override]
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('subject', TextType::class, [
                'constraints' => [new Assert\NotBlank(), new Assert\Length(max: 255)],
                'attr' => ['class' => 'form-control', 'maxlength' => 255],
            ])
            ->add('category', ChoiceType::class, [
                'choices' => [
                    'General' => 'general',
                    'Borrowing' => 'borrowing',
                    'Library card' => 'library_card',
                    'Facilities' => 'facilities',
                    'Other' => 'other',
                ],
                'placeholder' => 'Select a category',
                'constraints' => [new Assert\NotBlank()],
                'attr' => ['class' => 'form-select'],
            ])
            ->add('facilityType', EntityType::class, [
                'class' => FacilityType::class,
                'choice_label' => 'name',
                'choice_lazy' => true,
                'mapped' => false,
                'required' => false,
                'placeholder' => 'Select a facility type',
                'invalid_message' => 'Please select a valid facility type.',
            ])
            ->add('content', TextareaType::class, [
                'label' => 'Message',
                'constraints' => [new Assert\NotBlank(), new Assert\Length(max: 10000)],
                'attr' => ['class' => 'form-control', 'rows' => 5, 'maxlength' => 10000],
            ])
            ->add('image', FileType::class, [
                'label' => 'Attach an image (optional, max 20 MB)',
                'mapped' => false,
                'required' => false,
                'constraints' => [new Assert\Image(
                    maxSize: '20M',
                    mimeTypes: ['image/jpeg', 'image/png', 'image/gif', 'image/webp', 'image/bmp', 'image/avif'],
                )],
                'attr' => ['class' => 'form-control', 'accept' => 'image/jpeg,image/png,image/gif,image/webp,image/bmp,image/avif'],
            ]);

        $builder->addEventListener(FormEvents::POST_SUBMIT, static function (PostSubmitEvent $event): void {
            $form = $event->getForm();
            $type = $form->get('facilityType');
            if ($form->get('category')->getData() === 'facilities' && $type->isSynchronized() && $type->getData() === null) {
                $type->addError(new FormError('Please select a facility type.'));
            }
        });
    }

    #[Override]
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Enquiry::class,
            'csrf_token_id' => 'submit_enquiry',
        ]);
    }
}
