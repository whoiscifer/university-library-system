<?php

declare(strict_types=1);

namespace App\Application\Admin\User;

use App\Entity\User;
use Symfony\Component\Validator\Constraints as Assert;

/** Query-string filters for Manage Users. An empty value means the filter is off. */
final readonly class UserTableFilters
{
    public const string STATUS_ACTIVE = 'active';
    public const string STATUS_DELETED = 'deleted';
    public const string EMAIL_VERIFIED = 'verified';
    public const string EMAIL_UNVERIFIED = 'unverified';

    public function __construct(
        #[Assert\Choice(choices: ['', User::ROLE_STUDENT, User::ROLE_LECTURER, User::ROLE_STAFF, User::ROLE_ADMIN])]
        public string $role = '',
        #[Assert\Choice(choices: ['', self::STATUS_ACTIVE, self::STATUS_DELETED])]
        public string $status = '',
        #[Assert\Choice(choices: ['', self::EMAIL_VERIFIED, self::EMAIL_UNVERIFIED])]
        public string $email = '',
    ) {
    }
}
