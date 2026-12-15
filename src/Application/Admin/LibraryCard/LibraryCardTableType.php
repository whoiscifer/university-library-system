<?php

declare(strict_types=1);

namespace App\Application\Admin\LibraryCard;

use App\Entity\User;
use App\Infrastructure\GroupedByORMAdapter;
use App\Security\Voter\UserManagementVoter;
use Doctrine\ORM\QueryBuilder;
use Omines\DataTablesBundle\Adapter\Doctrine\ORM\SearchCriteriaProvider;
use Omines\DataTablesBundle\Adapter\Doctrine\ORMAdapter;
use Omines\DataTablesBundle\Column\DateTimeColumn;
use Omines\DataTablesBundle\Column\TextColumn;
use Omines\DataTablesBundle\DataTable;
use Omines\DataTablesBundle\DataTableTypeInterface;
use Override;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;

/**
 * @api
 */
final readonly class LibraryCardTableType implements DataTableTypeInterface
{
    public function __construct(
        private UrlGeneratorInterface $urlGenerator,
        private CsrfTokenManagerInterface $csrfTokenManager,
        private Security $security,
    ) {
    }

    public function generateRenewForm(int $userId): string
    {
        $action = htmlspecialchars(
            $this->urlGenerator->generate('app_admin_librarycard_renew', ['id' => $userId]),
            ENT_QUOTES | ENT_SUBSTITUTE,
            'UTF-8',
        );
        $token = htmlspecialchars(
            $this->csrfTokenManager->getToken('renew_library_card_' . $userId)->getValue(),
            ENT_QUOTES | ENT_SUBSTITUTE,
            'UTF-8',
        );

        return sprintf(
            '<form method="post" action="%s" class="d-inline position-relative z-2" onsubmit="return confirm(\'If expired, this card will be extended for one year from today. Continue?\')"><input type="hidden" name="_token" value="%s"><button class="btn btn-sm btn-solid theme-primary" type="submit">Renew</button></form>',
            $action,
            $token,
        );
    }

    #[Override]
    public function configure(DataTable $dataTable, array $options): void
    {
        $dataTable
            ->add('id', TextColumn::class, [
                'label' => 'User ID',
                'propertyPath' => '[0].id',
                'className' => 'text-start',
            ])
            ->add('username', TextColumn::class, [
                'label' => 'Username',
                'propertyPath' => '[0].username',
            ])
            ->add('email', TextColumn::class, [
                'label' => 'Email',
                'propertyPath' => '[0].email',
            ])
            ->add('cardHolderName', TextColumn::class, [
                'label' => 'Card Holder Name',
                'propertyPath' => '[0].libraryCard.cardHolderName',
                'field' => 'libraryCard.cardHolderName',
            ])
            ->add('latestExpiry', DateTimeColumn::class, [
                'label' => 'Card expires on',
                'propertyPath' => '[latestExpiry]',
                'field' => null,
                'format' => 'd M Y',
                'modelTimezone' => 'UTC',
                'viewTimezone' => 'Asia/Kuala_Lumpur',
                'globalSearchable' => false,
            ])
            ->add('createdAt', DateTimeColumn::class, [
                'label' => 'Card created at (Kuala Lumpur)',
                'propertyPath' => '[0].libraryCard.createdAt',
                'field' => 'libraryCard.createdAt',
                'format' => 'Y-m-d H:i:s',
                'modelTimezone' => 'UTC',
                'viewTimezone' => 'Asia/Kuala_Lumpur',
                'globalSearchable' => false,
            ])
            ->add('renew', TextColumn::class, [
                'label' => 'Renew',
                'propertyPath' => '[0].id',
                'field' => null,
                'className' => 'text-end',
                'orderable' => false,
                'searchable' => false,
                'render' => [$this, 'generateRenewForm'],
            ])
            ->createAdapter(GroupedByORMAdapter::class, [
                'entity' => User::class,
                'query' => [
                    function (QueryBuilder $builder): void {
                        $builder
                            ->select(
                                'user',
                                'libraryCard',
                                '(SELECT MAX(renewal.expiresAt) FROM App\\Entity\\CardRenewal renewal WHERE IDENTITY(renewal.libraryCard) = user.id) AS latestExpiry',
                            )
                            ->from(User::class, 'user')
                            ->innerJoin('user.libraryCard', 'libraryCard');

                        if (!$this->security->isGranted(UserManagementVoter::USER_ADMIN)) {
                            $adminRole = $builder->createNamedParameter(json_encode(User::ROLE_ADMIN, JSON_THROW_ON_ERROR));
                            $builder->andWhere("JSON_CONTAINS(user.roles, $adminRole) = 0");
                        }
                    },
                    new SearchCriteriaProvider(),
                ],
            ]);
    }
}
