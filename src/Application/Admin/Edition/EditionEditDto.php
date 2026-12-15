<?php

declare(strict_types=1);

namespace App\Application\Admin\Edition;

use App\Entity\Book\Alias;
use App\Entity\Book\Alias\AliasSet;
use App\Entity\Book\Author;
use App\Entity\Book\Author\AuthorCredit;
use App\Entity\Book\Author\AuthorCreditSet;
use App\Entity\Book\Edition;
use App\Entity\Book\Edition\Dimensions;
use App\Entity\Book\Edition\EditionAuthor;
use App\Entity\Book\Edition\EditionAuthorType;
use App\Entity\Book\Edition\EditionFormat;
use App\Entity\Book\Edition\EditionGroup;
use App\Entity\Book\Edition\EditionStatus;
use App\Entity\Book\Edition\EditionWork;
use App\Entity\Book\Identifier;
use App\Entity\Book\Identifier\EditionIdentifierType;
use App\Entity\Book\IdentifierSet;
use App\Entity\Book\Language;
use App\Entity\Book\Publisher;
use App\Entity\Book\Work;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use Doctrine\ORM\QueryBuilder;
use Override;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\CollectionType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\NumberType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Validator\Constraints as Assert;

/** @extends AbstractType<Edition> */
final class EditionEditDto extends AbstractType
{
    public function __construct(
        private readonly UrlGeneratorInterface $urls,
        private readonly EntityManagerInterface $em,
    ) {
    }

    #[Override]
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('name', TextType::class, [
                'label' => 'Edition title',
                'property_path' => 'aliasSet.primaryAlias.name',
                'empty_data' => '',
                'attr' => ['maxlength' => 255],
                'constraints' => [new Assert\NotBlank(), new Assert\Length(max: 255)],
            ])
            ->add('disambiguation', TextType::class, [
                'required' => false,
                'attr' => ['maxlength' => 255],
                'constraints' => [new Assert\Length(max: 255)],
            ])
            ->add('isbn', TextType::class, [
                'label' => 'ISBN', 'required' => false, 'mapped' => false,
                'attr' => ['maxlength' => 255],
                'constraints' => [new Assert\Length(max: 255)],
            ])
            ->add('cover', FileType::class, [
                'label' => 'Cover image', 'required' => false, 'mapped' => false,
                'attr' => ['accept' => 'image/png,image/jpeg,image/webp,image/avif'],
                'constraints' => [new Assert\Image(maxSize: '8M', mimeTypes: ['image/png', 'image/jpeg', 'image/webp', 'image/avif'], maxWidth: 8000, maxHeight: 8000)],
            ])
            ->add('publisher', EntityType::class, [
                'class' => Publisher::class,
                'choice_label' => 'aliasSet.primaryAlias.name',
                'required' => false, 'choice_lazy' => true, 'placeholder' => '',
                'query_builder' => static fn (EntityRepository $repository): QueryBuilder => $repository
                    ->createQueryBuilder('entry')->where('entry.deletedAt IS NULL'),
                'attr' => [
                    'data-book-picker' => '', 'data-placeholder' => 'Search…',
                    'data-book-lookup' => $this->urls->generate('app_admin_publisher_select2_choices'),
                ],
            ])
            ->add('groupMode', ChoiceType::class, [
                'label' => 'Edition group', 'mapped' => false, 'expanded' => true,
                'choices' => ['New group' => 'new', 'Existing group' => 'existing'],
                'constraints' => [new Assert\NotBlank()],
            ])
            ->add('newGroup', TextType::class, [
                'label' => 'New group name', 'mapped' => false, 'required' => false,
                'help' => 'Leave blank to use the edition title.',
                'attr' => ['maxlength' => 255],
                'constraints' => [new Assert\Length(max: 255)],
            ])
            ->add('group', EntityType::class, [
                'label' => 'Existing group', 'mapped' => false,
                'class' => EditionGroup::class,
                'choice_label' => 'aliasSet.primaryAlias.name',
                'required' => false, 'choice_lazy' => true, 'placeholder' => '',
                'query_builder' => static fn (EntityRepository $repository): QueryBuilder => $repository
                    ->createQueryBuilder('entry')->where('entry.deletedAt IS NULL'),
                'attr' => [
                    'data-book-picker' => '', 'data-placeholder' => 'Search…',
                    'data-book-lookup' => $this->urls->generate('app_admin_edition_group_select2_choices'),
                ],
            ])
            ->add('releaseDate', DateType::class, ['widget' => 'single_text', 'input' => 'datetime_immutable', 'required' => false])
            ->add('language', EntityType::class, [
                'label' => 'Edition language',
                'class' => Language::class, 'choice_label' => 'label',
                'required' => false, 'choice_lazy' => true, 'placeholder' => '',
                'attr' => [
                    'data-book-picker' => '', 'data-placeholder' => 'Search…',
                    'data-book-lookup' => $this->urls->generate('app_admin_language_select2_choices'),
                ],
            ])
            ->add('format', EntityType::class, [
                'class' => EditionFormat::class, 'choice_label' => 'label', 'required' => false, 'placeholder' => '',
                'attr' => ['data-book-picker' => '', 'data-placeholder' => 'Select a format'],
                'query_builder' => static fn (EntityRepository $repository): QueryBuilder => $repository
                    ->createQueryBuilder('entry')->orderBy('entry.label', 'ASC'),
            ])
            ->add('status', EntityType::class, [
                'label' => 'Publication status', 'class' => EditionStatus::class,
                'choice_label' => 'label', 'required' => false, 'placeholder' => '',
                'attr' => ['data-book-picker' => '', 'data-placeholder' => 'Select a publication status'],
                'query_builder' => static fn (EntityRepository $repository): QueryBuilder => $repository
                    ->createQueryBuilder('entry')->orderBy('entry.label', 'ASC'),
            ])
            ->add('description', TextareaType::class, ['required' => false, 'attr' => ['rows' => 5]])
            ->add('pages', IntegerType::class, [
                'label' => 'Page count', 'required' => false, 'attr' => ['min' => 1],
                'constraints' => [new Assert\Range(min: 1, max: 2147483647)],
            ])
            ->add('weight', IntegerType::class, [
                'label' => 'Weight (g)', 'required' => false, 'attr' => ['min' => 1],
                'constraints' => [new Assert\Range(min: 1, max: 2147483647)],
            ])
            ->add('width', NumberType::class, [
                'label' => 'Width (mm)', 'required' => false, 'input' => 'string', 'html5' => true,
                'attr' => ['min' => '0.01', 'max' => '9999.99', 'step' => '0.01'],
                'constraints' => [new Assert\Regex('/\A\d{1,4}(?:\.\d{1,2})?\z/'), new Assert\Positive()],
                'getter' => static fn (Edition $edition): ?string => $edition->dimensions?->widthMm,
                'setter' => static function (Edition $edition, ?string $value): void {
                    if (null !== $value || null !== $edition->dimensions) {
                        $edition->dimensions ??= new Dimensions();
                        $edition->dimensions->widthMm = $value;
                    }
                },
            ])
            ->add('height', NumberType::class, [
                'label' => 'Height (mm)', 'required' => false, 'input' => 'string', 'html5' => true,
                'attr' => ['min' => '0.01', 'max' => '9999.99', 'step' => '0.01'],
                'constraints' => [new Assert\Regex('/\A\d{1,4}(?:\.\d{1,2})?\z/'), new Assert\Positive()],
                'getter' => static fn (Edition $edition): ?string => $edition->dimensions?->heightMm,
                'setter' => static function (Edition $edition, ?string $value): void {
                    if (null !== $value || null !== $edition->dimensions) {
                        $edition->dimensions ??= new Dimensions();
                        $edition->dimensions->heightMm = $value;
                    }
                },
            ])
            ->add('depth', NumberType::class, [
                'label' => 'Depth (mm)', 'required' => false, 'input' => 'string', 'html5' => true,
                'attr' => ['min' => '0.01', 'max' => '9999.99', 'step' => '0.01'],
                'constraints' => [new Assert\Regex('/\A\d{1,4}(?:\.\d{1,2})?\z/'), new Assert\Positive()],
                'getter' => static fn (Edition $edition): ?string => $edition->dimensions?->depthMm,
                'setter' => static function (Edition $edition, ?string $value): void {
                    if (null !== $value || null !== $edition->dimensions) {
                        $edition->dimensions ??= new Dimensions();
                        $edition->dimensions->depthMm = $value;
                    }
                },
            ]);

        $builder
            ->add('aliases', CollectionType::class, [
                'entry_type' => EditionRowType::class,
                'entry_options' => [
                    'label' => false,
                    'fields' => [
                        'name' => [TextType::class, [
                            'label' => 'Alternative title',
                            'attr' => ['maxlength' => 255],
                            'constraints' => [new Assert\NotBlank(), new Assert\Length(max: 255)],
                        ]],
                        'language' => [EntityType::class, [
                            'label' => 'Alias language', 'class' => Language::class, 'choice_label' => 'label',
                            'required' => false, 'choice_lazy' => true, 'placeholder' => '',
                            'attr' => [
                                'data-book-picker' => '', 'data-placeholder' => 'Search…',
                                'data-book-lookup' => $this->urls->generate('app_admin_language_select2_choices'),
                            ],
                        ]],
                    ],
                ],
                'mapped' => false, 'required' => false, 'allow_add' => true, 'allow_delete' => true,
                'prototype_name' => '__edition_row__',
            ])
            ->add('identifiers', CollectionType::class, [
                'entry_type' => EditionRowType::class,
                'entry_options' => [
                    'label' => false,
                    'fields' => [
                        'type' => [EntityType::class, [
                            'label' => 'Identifier type', 'class' => EditionIdentifierType::class,
                            'choice_label' => 'label', 'required' => true, 'placeholder' => '',
                            'constraints' => [new Assert\NotNull()],
                            'query_builder' => static fn (EntityRepository $repository): QueryBuilder => $repository
                                ->createQueryBuilder('entry')->orderBy('entry.label', 'ASC'),
                        ]],
                        'value' => [TextType::class, [
                            'label' => 'Identifier value',
                            'attr' => ['maxlength' => 255],
                            'constraints' => [new Assert\NotBlank(), new Assert\Length(max: 255)],
                        ]],
                    ],
                ],
                'mapped' => false, 'required' => false, 'allow_add' => true, 'allow_delete' => true,
                'prototype_name' => '__edition_row__',
            ])
            ->add('credits', CollectionType::class, [
                'entry_type' => EditionRowType::class,
                'empty_data' => [],
                'error_bubbling' => false,
                'constraints' => $options['require_author'] ? [new Assert\Count(min: 1, minMessage: 'Add at least one author credit.')] : [],
                'entry_options' => [
                    'label' => false,
                    'fields' => [
                        'author' => [EntityType::class, [
                            'class' => Author::class, 'choice_label' => 'aliasSet.primaryAlias.name',
                            'required' => true, 'choice_lazy' => true, 'placeholder' => '',
                            'constraints' => [new Assert\NotNull()],
                            'query_builder' => static fn (EntityRepository $repository): QueryBuilder => $repository
                                ->createQueryBuilder('entry')->where('entry.deletedAt IS NULL'),
                            'attr' => [
                                'data-book-picker' => '', 'data-placeholder' => 'Search…',
                                'data-book-lookup' => $this->urls->generate('app_admin_author_select2_choices'),
                            ],
                        ]],
                    ],
                ],
                'mapped' => false, 'required' => false, 'allow_add' => true, 'allow_delete' => true,
                'prototype_name' => '__edition_row__',
            ])
            ->add('works', CollectionType::class, [
                'entry_type' => EditionRowType::class,
                'entry_options' => [
                    'label' => false,
                    'fields' => [
                        'work' => [EntityType::class, [
                            'class' => Work::class, 'choice_label' => 'aliasSet.primaryAlias.name',
                            'required' => true, 'choice_lazy' => true, 'placeholder' => '',
                            'constraints' => [new Assert\NotNull()],
                            'query_builder' => static fn (EntityRepository $repository): QueryBuilder => $repository
                                ->createQueryBuilder('entry')->where('entry.deletedAt IS NULL'),
                            'attr' => [
                                'data-book-picker' => '', 'data-placeholder' => 'Search…',
                                'data-book-lookup' => $this->urls->generate('app_admin_work_select2_choices'),
                            ],
                        ]],
                    ],
                ],
                'mapped' => false, 'required' => false, 'allow_add' => true, 'allow_delete' => true,
                'prototype_name' => '__edition_row__',
            ])
            ->add('contributors', CollectionType::class, [
                'entry_type' => EditionRowType::class,
                'entry_options' => [
                    'label' => false,
                    'fields' => [
                        'author' => [EntityType::class, [
                            'label' => 'Contributor', 'class' => Author::class, 'choice_label' => 'aliasSet.primaryAlias.name',
                            'required' => true, 'choice_lazy' => true, 'placeholder' => '',
                            'constraints' => [new Assert\NotNull()],
                            'query_builder' => static fn (EntityRepository $repository): QueryBuilder => $repository
                                ->createQueryBuilder('entry')->where('entry.deletedAt IS NULL'),
                            'attr' => [
                                'data-book-picker' => '', 'data-placeholder' => 'Search…',
                                'data-book-lookup' => $this->urls->generate('app_admin_author_select2_choices'),
                            ],
                        ]],
                        'type' => [EntityType::class, [
                            'label' => 'Role', 'class' => EditionAuthorType::class,
                            'choice_label' => 'label', 'required' => true, 'placeholder' => '',
                            'constraints' => [new Assert\NotNull()],
                            'query_builder' => static fn (EntityRepository $repository): QueryBuilder => $repository
                                ->createQueryBuilder('entry')->orderBy('entry.label', 'ASC'),
                        ]],
                    ],
                ],
                'mapped' => false, 'required' => false, 'allow_add' => true, 'allow_delete' => true,
                'prototype_name' => '__edition_row__',
            ]);

        $builder->addEventListener(FormEvents::POST_SET_DATA, function (FormEvent $event): void {
            if ($event->getData() instanceof Edition) {
                $this->populateRelations($event->getForm(), $event->getData());
            }
        });
        $builder->addEventListener(FormEvents::PRE_SUBMIT, static function (FormEvent $event): void {
            $data = $event->getData();
            if (is_array($data) && !isset($data['groupMode']) && !empty($data['group'])) {
                $data['groupMode'] = 'existing';
                $event->setData($data);
            }
        });
    }

    #[Override]
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Edition::class,
            'csrf_token_id' => 'catalogue_edition',
            'require_author' => false,
            'empty_data' => static fn (): Edition => self::newEdition(),
        ]);
        $resolver->setAllowedTypes('require_author', 'bool');
    }

    public static function newEdition(): Edition
    {
        $edition = new Edition();
        $edition->aliasSet = AliasSet::withPrimaryName('');
        $edition->authorCreditSet = new AuthorCreditSet();
        $edition->authorCreditSet->beginPhrase = '';

        return $edition;
    }

    private function populateRelations(FormInterface $form, Edition $edition): void
    {
        $primary = $edition->aliasSet->getPrimaryAlias();
        $form->get('groupMode')->setData(isset($edition->group) ? 'existing' : 'new');
        $form->get('group')->setData($edition->group ?? null);
        $form->get('aliases')->setData($edition->aliasSet->aliases
            ->filter(static fn (Alias $alias): bool => $alias !== $primary)
            ->map(static fn (Alias $alias): array => ['name' => $alias->name, 'language' => $alias->language])->toArray());

        $isbn = null;
        $identifiers = [];
        foreach ($edition->identifierSet->identifiers ?? [] as $identifier) {
            if (null === $isbn && in_array($identifier->type->label, ['ISBN-13', 'ISBN-10'], true)) {
                $isbn = $identifier->value;
            } else {
                $identifiers[] = ['type' => $identifier->type, 'value' => $identifier->value];
            }
        }
        $form->get('isbn')->setData($isbn);
        $form->get('identifiers')->setData($identifiers);
        $form->get('credits')->setData($edition->authorCreditSet->credits
            ->map(static fn (AuthorCredit $credit): array => ['author' => $credit->author])->getValues());
        $form->get('works')->setData($edition->works
            ->map(static fn (EditionWork $link): array => ['work' => $link->work])->getValues());
        $form->get('contributors')->setData($edition->authors
            ->map(static fn (EditionAuthor $link): array => ['author' => $link->author, 'type' => $link->type])->getValues());
    }

    public function applyRelations(FormInterface $form, Edition $edition): bool
    {
        $group = $form->get('group')->getData();
        $newGroup = 'new' === $form->get('groupMode')->getData();
        if (!$newGroup && !$group instanceof EditionGroup) {
            $form->get('group')->addError(new FormError('Choose an existing edition group.'));

            return false;
        }

        $identifiers = $this->validateIdentifiers($form, $edition);
        if (null === $identifiers) {
            return false;
        }

        if ($newGroup) {
            $group = new EditionGroup();
            $group->aliasSet = AliasSet::withPrimaryName($form->get('newGroup')->getData() ?? $edition->aliasSet->getPrimaryAlias()->name);
            $group->authorCreditSet = new AuthorCreditSet();
            $group->authorCreditSet->beginPhrase = '';
            $this->em->persist($group);
        }
        $edition->group = $group;
        $this->applyIdentifiers($edition, $identifiers);
        $this->applyAliases($edition, $form->get('aliases')->getData());
        $this->applyCredits($edition, $form->get('credits')->getData());
        $this->applyLinks($edition, $form->get('works')->getData(), $form->get('contributors')->getData());

        return true;
    }

    /** @return list<array{type: EditionIdentifierType, value: string, existing: ?Identifier}>|null */
    private function validateIdentifiers(FormInterface $form, Edition $edition): ?array
    {
        $repository = $this->em->getRepository(Identifier::class);
        $fields = [];
        $isbn = $form->get('isbn')->getData();
        if (null !== $isbn) {
            $type = null;
            $isbnTypes = $this->em->getRepository(EditionIdentifierType::class)->findBy(['label' => ['ISBN-10', 'ISBN-13']]);
            foreach ($isbnTypes as $candidate) {
                if (($candidate->validationRegex ?? '') !== '' && $candidate->validate(strtoupper($isbn))) {
                    $type = $candidate;
                    break;
                }
            }
            if (null === $type) {
                $form->get('isbn')->addError(new FormError('Enter an ISBN-10 or ISBN-13 matching the catalogue format.'));

                return null;
            }
            $fields[] = [$form->get('isbn'), $type, $isbn];
        }
        foreach ($form->get('identifiers') as $row) {
            $field = $row->get('value');
            $value = $field->getData();
            $type = $row->get('type')->getData();
            if (!$type->validate($value)) {
                $field->addError(new FormError('Enter a valid '.$type->label.'.'));
                continue;
            }
            $fields[] = [$field, $type, $value];
        }
        $result = $seen = [];
        foreach ($fields as [$field, $type, $value]) {
            $existing = $repository->findOneBy(['type' => $type, 'value' => $value]);
            $key = null !== $existing ? 'existing:'.$existing->id : $type->id.':'.mb_strtolower($value);
            if (isset($seen[$key]) || (null !== $existing && $existing->set !== $edition->identifierSet)) {
                $field->addError(new FormError('This identifier is already in use.'));
            }
            $seen[$key] = true;
            $result[] = ['type' => $type, 'value' => $value, 'existing' => $existing];
        }

        return $form->isValid() ? $result : null;
    }

    /** @param list<array{type: EditionIdentifierType, value: string, existing: ?Identifier}> $rows */
    private function applyIdentifiers(Edition $edition, array $rows): void
    {
        if ([] === $rows && null === $edition->identifierSet) {
            return;
        }
        $set = $edition->identifierSet ??= new IdentifierSet();
        $unused = $set->identifiers->toArray();
        foreach ($rows as ['type' => $type, 'value' => $value, 'existing' => $existing]) {
            if (null !== $existing) {
                unset($unused[$set->identifiers->indexOf($existing)]);
                $existing->value = $value;
                continue;
            }
            $identifier = new Identifier();
            $identifier->type = $type;
            $identifier->value = $value;
            $identifier->set = $set;
            $set->identifiers->add($identifier);
        }
        foreach ($unused as $identifier) {
            $set->identifiers->removeElement($identifier);
        }
    }

    /** @param array<int, array{name: string, language: ?Language}> $rows */
    private function applyAliases(Edition $edition, array $rows): void
    {
        $set = $edition->aliasSet;
        $primary = $set->getPrimaryAlias();
        foreach ($set->aliases as $key => $alias) {
            if ($alias !== $primary && !isset($rows[$key])) {
                $set->aliases->remove($key);
            }
        }
        foreach ($rows as $key => ['name' => $name, 'language' => $language]) {
            $alias = $set->aliases->get($key);
            if (null === $alias || $alias === $primary) {
                $alias = new Alias();
                $alias->set = $set;
                $set->aliases->add($alias);
            }
            $alias->name = $name;
            $alias->language = $language;
        }
    }

    /** @param array<int, array{author: Author}> $rows */
    private function applyCredits(Edition $edition, array $rows): void
    {
        $set = $edition->authorCreditSet;
        $existing = $set->credits->getValues();
        if (array_column(array_values($rows), 'author') === array_map(static fn (AuthorCredit $credit): Author => $credit->author, $existing)) {
            return;
        }
        $unused = [];
        foreach ($existing as $credit) {
            $unused[$credit->position] = $credit;
        }
        $last = count($rows) - 1;
        foreach (array_values($rows) as $position => ['author' => $author]) {
            $credit = $unused[$position] ?? new AuthorCredit();
            if (isset($unused[$position])) {
                unset($unused[$position]);
            } else {
                $credit->set = $set;
                $credit->position = $position;
                $set->credits->add($credit);
            }
            if (!isset($credit->author) || $credit->author !== $author) {
                $credit->name = $author->aliasSet->getPrimaryAlias()->name;
            }
            $credit->author = $author;
            $credit->joinPhrase = $position < $last ? ', ' : '';
        }
        foreach ($unused as $credit) {
            $set->credits->removeElement($credit);
        }
    }

    /**
     * @param array<int, array{work: Work}> $works
     * @param array<int, array{author: Author, type: EditionAuthorType}> $contributors
     */
    private function applyLinks(Edition $edition, array $works, array $contributors): void
    {
        $unused = $edition->works->toArray();
        foreach (array_values($works) as $position => ['work' => $work]) {
            foreach ($unused as $key => $link) {
                if ($link->work === $work && $link->sortOrder === $position) {
                    unset($unused[$key]);
                    continue 2;
                }
            }
            $link = new EditionWork();
            $link->edition = $edition;
            $link->work = $work;
            $link->sortOrder = $position;
            $edition->works->add($link);
        }
        foreach ($unused as $link) {
            $edition->works->removeElement($link);
        }

        $unusedAuthors = $edition->authors->toArray();
        foreach (array_values($contributors) as $position => ['author' => $author, 'type' => $type]) {
            foreach ($unusedAuthors as $key => $link) {
                if ($link->author === $author && $link->sortOrder === $position) {
                    unset($unusedAuthors[$key]);
                    $link->type = $type;
                    continue 2;
                }
            }
            $link = new EditionAuthor();
            $link->edition = $edition;
            $link->author = $author;
            $link->sortOrder = $position;
            $link->type = $type;
            $link->name = $author->aliasSet->getPrimaryAlias()->name;
            $edition->authors->add($link);
        }
        foreach ($unusedAuthors as $link) {
            $edition->authors->removeElement($link);
        }
    }
}
