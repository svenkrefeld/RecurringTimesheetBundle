<?php

/*
 * This file is part of the RecurringTimesheetBundle for Kimai.
 * Copyright (C) 2026 Sven Krefeld
 *
 * Licensed under the GNU Affero General Public License v3.0 or later.
 * See the LICENSE file that was distributed with this source code.
 */

namespace KimaiPlugin\RecurringTimesheetBundle\Recurrence;

/**
 * Pure date arithmetic for recurring timesheets.
 */
final class OccurrenceCalculator
{
    /**
     * Calculates the begin of the next occurrence, keeping the wall-clock time of $begin.
     *
     * Months and years are added without overflowing into the following month:
     * Jan 31 + 1 month = Feb 28/29, Feb 29 + 1 year = Feb 28.
     */
    public function nextBegin(\DateTimeInterface $begin, int $interval, RecurrenceUnit $unit): \DateTimeImmutable
    {
        if ($interval < 1) {
            throw new \InvalidArgumentException('Interval must be at least 1');
        }

        $begin = \DateTimeImmutable::createFromInterface($begin);

        return match ($unit) {
            RecurrenceUnit::DAY => $begin->modify(\sprintf('+%d day', $interval)),
            RecurrenceUnit::WEEK => $begin->modify(\sprintf('+%d week', $interval)),
            RecurrenceUnit::MONTH => $this->addMonths($begin, $interval),
            RecurrenceUnit::YEAR => $this->addMonths($begin, $interval * 12),
        };
    }

    /**
     * Last day of the period an occurrence covers: the day before the following occurrence.
     * E.g. begin 2026-07-01 with "6 month" -> 2026-12-31.
     */
    public function periodEnd(\DateTimeInterface $begin, int $interval, RecurrenceUnit $unit): \DateTimeImmutable
    {
        return $this->nextBegin($begin, $interval, $unit)->modify('-1 day');
    }

    /**
     * Calculates the end of the next occurrence: same duration (in seconds) as the template.
     */
    public function nextEnd(\DateTimeInterface $begin, \DateTimeInterface $end, \DateTimeImmutable $nextBegin): \DateTimeImmutable
    {
        $duration = $end->getTimestamp() - $begin->getTimestamp();

        // timestamp arithmetic on purpose: keeps the real duration, even across a DST switch
        return $nextBegin->setTimestamp($nextBegin->getTimestamp() + $duration);
    }

    /**
     * Whether an occurrence starting at $nextBegin is due, i.e. it starts on or before "today" of $now.
     * The comparison is done on the calendar day in the timezone of $now.
     */
    public function isDue(\DateTimeImmutable $nextBegin, \DateTimeImmutable $now): bool
    {
        $endOfToday = $now->setTime(23, 59, 59);

        return $nextBegin->setTimezone($now->getTimezone()) <= $endOfToday;
    }

    private function addMonths(\DateTimeImmutable $date, int $months): \DateTimeImmutable
    {
        $day = (int) $date->format('j');
        $firstOfTarget = $date->setDate((int) $date->format('Y'), (int) $date->format('n'), 1)->modify(\sprintf('+%d month', $months));
        $lastDay = (int) $firstOfTarget->format('t');

        return $firstOfTarget->setDate(
            (int) $firstOfTarget->format('Y'),
            (int) $firstOfTarget->format('n'),
            min($day, $lastDay)
        );
    }
}
