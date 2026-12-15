<?php

declare(strict_types=1);

namespace App\Application\Admin\User;

use App\Entity\User;
use App\Security\Voter\UserManagementVoter;
use Doctrine\ORM\QueryBuilder;
use Omines\DataTablesBundle\Adapter\Doctrine\ORM\SearchCriteriaProvider;
use Omines\DataTablesBundle\Adapter\Doctrine\ORMAdapter;
use Omines\DataTablesBundle\Column\BoolColumn;
use Omines\DataTablesBundle\Column\DateTimeColumn;
use Omines\DataTablesBundle\Column\TextColumn;
use Omines\DataTablesBundle\DataTable;
use Omines\DataTablesBundle\DataTableTypeInterface;
use Override;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

final readonly class UserTableType implements DataTableTypeInterface
{
    public function __construct(
        private Security $security,
        private UrlGeneratorInterface $urlGenerator,
    ) {
    }

    private function generateLink(string $value): string
    {
        $href = $this->urlGenerator->generate('app_admin_user_view', ['id' => $value]);

        return "<a class='facility-admin-id stretched-link' href='$href' aria-label='View user #$value'>#$value</a>";
    }

    #[Override]
    public function configure(DataTable $dataTable, array $options): void
    {
        $filters = $options['filters'] ?? new UserTableFilters();

        $dataTable
            ->add('id', TextColumn::class, ['label' => 'ID', 'render' => $this->generateLink(...)])
            ->add('username', TextColumn::class, ['label' => 'Username', 'className' => 'facility-admin-name'])
            ->add('email', TextColumn::class, ['label' => 'Email'])
            ->add('emailVerified', BoolColumn::class, [
                'label' => 'Email verified',
                // Search compares these with lowercase text, so capitalize them only for display.
                'trueValue' => UserTableFilters::EMAIL_VERIFIED,
                'falseValue' => UserTableFilters::EMAIL_UNVERIFIED,
                'render' => static fn (string $value): string => ucfirst($value),
            ])
            ->add('roles', TextColumn::class, [
                'label' => 'Roles',
                'field' => null,
                'searchable' => false,
                'orderable' => false,
                'data' => self::roleNames(...),
            ])
            ->add('createdAt', DateTimeColumn::class, [
                'label' => 'Created at',
                'format' => 'Y-m-d H:i:s',
                'globalSearchable' => false,
            ])
            ->add('status', TextColumn::class, [
                'label' => 'Status',
                'field' => 'user.deletedAt',
                'searchable' => false,
                'orderable' => false,
                'data' => static fn (User $user): string => $user->getDeletedAt() === null ? 'Active' : 'Blocked',
                'render' => static fn (string $status): string => sprintf(
                    '<span class="facility-admin-status%s">%s</span>',
                    $status === 'Active' ? ' facility-admin-status-active' : '',
                    $status,
                ),
            ])
            ->createAdapter(ORMAdapter::class, [
                'entity' => User::class,
                'query' => [
                    function (QueryBuilder $builder): void {
                        $builder
                            ->select('user')
                            ->from(User::class, 'user');

                        // Scope the base query so search, pagination and counts use the same rows.
                        if (!$this->security->isGranted(UserManagementVoter::USER_ADMIN)) {
                            $adminRole = $builder->createNamedParameter(json_encode(User::ROLE_ADMIN, JSON_THROW_ON_ERROR));
                            $builder->andWhere("JSON_CONTAINS(user.roles, $adminRole) = 0");
                        }
                    },
                ],
                'criteria' => [
                    static function (QueryBuilder $builder) use ($filters): void {
                        if ($filters->role !== '') {
                            $role = $builder->createNamedParameter(json_encode($filters->role, JSON_THROW_ON_ERROR));
                            $builder->andWhere("JSON_CONTAINS(user.roles, $role) = 1");
                        }

                        match ($filters->status) {
                            UserTableFilters::STATUS_DELETED => $builder->andWhere('user.deletedAt IS NOT NULL'),
                            UserTableFilters::STATUS_ACTIVE => $builder->andWhere('user.deletedAt IS NULL'),
                            default => null,
                        };
                        if ($filters->email !== '') {
                            $builder->andWhere('user.emailVerified = :emailVerified')
                                ->setParameter('emailVerified', $filters->email === UserTableFilters::EMAIL_VERIFIED);
                        }
                    },
                    new SearchCriteriaProvider(),
                ],
            ]);
    }

    /** Role names for display. ROLE_USER is left out because every account has it. */
    public static function roleNames(User $user): string
    {
        $names = array_flip(UserManagementVoter::visibleRoleChoices(true));

        return implode(', ', array_map(
            static fn (string $role): string => $names[$role] ?? $role,
            array_diff($user->getRoles(), ['ROLE_USER']),
        ));
    }
}
