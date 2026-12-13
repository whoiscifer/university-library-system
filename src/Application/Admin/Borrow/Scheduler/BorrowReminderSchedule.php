<?php

declare(strict_types=1);

namespace App\Application\Admin\Borrow\Scheduler;

use DateTimeZone;
use Symfony\Component\Console\Messenger\RunCommandMessage;
use Symfony\Component\Scheduler\Attribute\AsSchedule;
use Symfony\Component\Scheduler\RecurringMessage;
use Symfony\Component\Scheduler\Schedule;
use Symfony\Component\Scheduler\ScheduleProviderInterface;

#[AsSchedule('borrow_reminders')]
final class BorrowReminderSchedule implements ScheduleProviderInterface
{
    #[\Override]
    public function getSchedule(): Schedule
    {
        return (new Schedule())
            ->add(
                RecurringMessage::cron(
                    '0 0 * * *',
                    new RunCommandMessage(
                        'app:borrow:send-reminders --lead-days=2 --cooldown-hours=24'
                    ),
                    new DateTimeZone('Asia/Kuala_Lumpur'),
                ),
            );
    }
}
