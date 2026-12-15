<?php

declare(strict_types=1);

namespace App\Security\Voter;

use App\Entity\User;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * Students and lecturers may see their own borrowing history on My Profile.
 *
 * @extends Voter<string, User>
 */
final class BorrowingHistoryVoter extends Voter
{
    public const string VIEW = 'BORROWING_HISTORY_VIEW';

    #[\Override]
    protected function supports(string $attribute, mixed $subject): bool
    {
        return $attribute === self::VIEW && $subject instanceof User;
    }

    #[\Override]
    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $member = $token->getUser();
        if (!$member instanceof User || $member->isDeleted() || $member->id === null || $member->id !== $subject->id) {
            return false;
        }

        $roles = $member->getRoles();

        return array_intersect([User::ROLE_STUDENT, User::ROLE_LECTURER], $roles) !== []
            && array_intersect([User::ROLE_STAFF, User::ROLE_ADMIN], $roles) === [];
    }
}
