<?php

declare(strict_types=1);

namespace App\Infrastructure\DataFixtures;

use App\Entity\CardRenewal;
use App\Entity\LibraryCard;
use App\Entity\User;
use DateTimeImmutable;
use DateTimeZone;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Persistence\ObjectManager;
use Override;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * @api
 */
final class UserDataLoader extends Fixture
{
    public function __construct(
        private readonly UserPasswordHasherInterface $hasher
    ) {
    }

    #[Override]
    public function load(ObjectManager $manager): void
    {
        $now = new DateTimeImmutable('now', new DateTimeZone('UTC'));

        $userRepository = $manager->getRepository(User::class);

        // Named accounts with library cards.
        $accounts = [
            [
                'username' => 'admin',
                'email' => 'admin@example.com',
                'roles' => ['ROLE_ADMIN'],
                'emailVerified' => true,
                'cardHolderName' => 'System Administrator',
                'expiresAt' => $now->modify('+365 days'),
            ],
            [
                'username' => 'staff_sarah',
                'email' => 'staff.sarah@example.com',
                'roles' => ['ROLE_STAFF'],
                'emailVerified' => true,
                'cardHolderName' => 'Sarah Lim',
                'expiresAt' => $now->modify('+180 days'),
            ],
            [
                'username' => 'lecturer_tan',
                'email' => 'lecturer.tan@example.com',
                'roles' => ['ROLE_LECTURER'],
                'emailVerified' => true,
                'cardHolderName' => 'Dr. Tan Wei Ming',
                'expiresAt' => $now->modify('+180 days'),
            ],
            [
                'username' => 'lecturer_kumar',
                'email' => 'lecturer.kumar@example.com',
                'roles' => ['ROLE_LECTURER'],
                'emailVerified' => true,
                'cardHolderName' => 'Prof. Suresh Kumar',
                'expiresAt' => $now->modify('+90 days'),
            ],
            [
                'username' => 'student_ali',
                'email' => 'student.ali@example.com',
                'roles' => ['ROLE_STUDENT'],
                'emailVerified' => true,
                'cardHolderName' => 'Ali bin Ahmad',
                'expiresAt' => $now->modify('+60 days'),
            ],
            [
                'username' => 'student_mei',
                'email' => 'student.mei@example.com',
                'roles' => ['ROLE_STUDENT'],
                'emailVerified' => true,
                'cardHolderName' => 'Lim Mei Ling',
                'expiresAt' => $now->modify('+30 days'),
            ],
            [
                'username' => 'student_raju',
                'email' => 'student.raju@example.com',
                'roles' => ['ROLE_STUDENT'],
                'emailVerified' => false,
                'cardHolderName' => 'Raju Nair',
                'expiresAt' => $now->modify('-10 days'),
            ],
            [
                'username' => 'student_nur',
                'email' => 'student.nur@example.com',
                'roles' => ['ROLE_STUDENT'],
                'emailVerified' => true,
                'cardHolderName' => 'Nur Aisyah',
                'expiresAt' => $now->modify('+14 days'),
            ],
        ];

        foreach ($accounts as $data) {
            if (
                $userRepository->findOneBy([
                    'email' => $data['email'],
                ]) !== null
                || $userRepository->findOneBy([
                    'username' => $data['username'],
                ]) !== null
            ) {
                continue;
            }

            $user = new User();
            $user->username = $data['username'];
            $user->email = $data['email'];
            $user->emailVerified = $data['emailVerified'];
            $user->password = $this->hasher->hashPassword(
                $user,
                'password'
            );
            $user->roles = $data['roles'];

            $card = new LibraryCard();
            $card->user = $user;
            $card->cardHolderName = $data['cardHolderName'];

            $renewal = new CardRenewal();
            $renewal->libraryCard = $card;
            $renewal->expiresAt = $data['expiresAt'];

            $card->renewals = new ArrayCollection([$renewal]);
            $user->libraryCard = $card;

            $manager->persist($user);
        }

        // Generated demo accounts retained from upstream.
        $groups = [
            'student' => [User::ROLE_STUDENT, 24],
            'lecturer' => [User::ROLE_LECTURER, 4],
            'staff' => [User::ROLE_STAFF, 2],
        ];

        foreach ($groups as $group => [$role, $count]) {
            for ($number = 1; $number <= $count; ++$number) {
                $username = sprintf(
                    'demo-%s-%02d',
                    $group,
                    $number
                );

                $email = $username.'@example.test';

                if (
                    $userRepository->findOneBy([
                        'email' => $email,
                    ]) !== null
                    || $userRepository->findOneBy([
                        'username' => $username,
                    ]) !== null
                ) {
                    continue;
                }

                $user = new User();
                $user->username = $username;
                $user->email = $email;
                $user->emailVerified = true;
                $user->password = $this->hasher->hashPassword(
                    $user,
                    'LibraryDemo2026!'
                );
                $user->roles = [$role];
                $user->libraryCard = null;

                $manager->persist($user);
            }
        }

        $manager->flush();
    }
}
