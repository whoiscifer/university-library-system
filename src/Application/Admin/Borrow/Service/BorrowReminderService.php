<?php

declare(strict_types=1);

namespace App\Application\Admin\Borrow\Service;

use App\Application\Admin\Borrow\Strategy\LateFeeCalculator;
use App\Entity\User;
use App\Repository\BorrowRepository;
use DateInterval;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;

final class BorrowReminderService
{
    public function __construct(
        private readonly BorrowRepository $borrowRepository,
        private readonly EntityManagerInterface $em,
        private readonly MailerInterface $mailer,
        private readonly LateFeeCalculator $feeCalculator,
        private readonly string $senderAddress = 'info@example.com',
    ) {
    }

    /** @return array{pendingSent: int, overdueSent: int} */
    public function sendAllReminders(
        ?DateTimeImmutable $now = null,
        int $pendingLeadDays = 2,
        int $overdueCooldownHours = 24,
    ): array {
        return $this->sendSelectedReminders(null, 'both', $now, $pendingLeadDays, $overdueCooldownHours);
    }

    /** @return array{pendingSent: int, overdueSent: int} */
    public function sendSelectedReminders(
        ?User $user = null,
        string $type = 'both',
        ?DateTimeImmutable $now = null,
        int $pendingLeadDays = 2,
        int $overdueCooldownHours = 24,
    ): array {
        $now ??= new DateTimeImmutable();
        return [
            'pendingSent' => in_array($type, ['both', 'pending'], true)
                ? $this->sendPendingDueReminders($now, $pendingLeadDays, $user) : 0,
            'overdueSent' => in_array($type, ['both', 'overdue'], true)
                ? $this->sendOverdueReminders($now, $overdueCooldownHours, $user) : 0,
        ];
    }

    public function sendPendingDueReminders(DateTimeImmutable $now, int $leadDays = 2, ?User $user = null): int
    {
        $threshold = $now->add(new DateInterval(sprintf('P%dD', max(1, $leadDays))));
        $borrows = $this->borrowRepository->findPendingRemindersDueBefore($threshold, $now, $user);
        $count = 0;
        foreach ($borrows as $borrow) {
            $email = (new Email())
                ->from($this->senderAddress)
                ->to($borrow->user->email)
                ->subject(sprintf('Library Reminder: Book #%d Due Soon (%s)', $borrow->book->id, $borrow->dueAt->format('Y-m-d')))
                ->text(sprintf(
                    "Hello %s,\n\nThis is a reminder that your borrowed book (Book ID: #%d, Borrow ID: #%d) is due on %s.\nPlease return or extend it before the due date to avoid late fees.\n\nThank you,\nTARUMT Library Management System",
                    $borrow->user->username, $borrow->book->id, $borrow->id, $borrow->dueAt->format('Y-m-d H:i')
                ));
            $this->mailer->send($email);
            $borrow->pendingReminderSentAt = $now;
            ++$count;
        }
        if ($count > 0) {
            $this->em->flush();
        }
        return $count;
    }

    public function sendOverdueReminders(DateTimeImmutable $now, int $cooldownHours = 24, ?User $user = null): int
    {
        $cutoff = $now->sub(new DateInterval(sprintf('PT%dH', max(1, $cooldownHours))));
        $borrows = $this->borrowRepository->findOverdueNeedingReminder($now, $cutoff, $user);
        $count = 0;
        foreach ($borrows as $borrow) {
            $daysOverdue = $borrow->getDaysOverdue($now);
            $remainingFee = $this->feeCalculator->calculateRemainingBalance($borrow, $now);
            $email = (new Email())
                ->from($this->senderAddress)
                ->to($borrow->user->email)
                ->subject(sprintf('Overdue Notice: Book #%d (%d day(s) overdue)', $borrow->book->id, $daysOverdue))
                ->text(sprintf(
                    "Hello %s,\n\nYour borrowed book (Book ID: #%d, Borrow ID: #%d) was due on %s and is now %d day(s) overdue.\nCurrent accrued late fee balance: RM %s.\nPlease return the book as soon as possible.\n\nThank you,\nTARUMT Library Management System",
                    $borrow->user->username, $borrow->book->id, $borrow->id, $borrow->dueAt->format('Y-m-d H:i'), $daysOverdue, $remainingFee
                ));
            $this->mailer->send($email);
            $borrow->lastOverdueReminderSentAt = $now;
            ++$count;
        }
        if ($count > 0) {
            $this->em->flush();
        }
        return $count;
    }
}
