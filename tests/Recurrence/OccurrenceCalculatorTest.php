<?php

/*
 * This file is part of the RecurringTimesheetBundle for Kimai.
 * Copyright (C) 2026 Sven Krefeld
 *
 * Licensed under the GNU Affero General Public License v3.0 or later.
 * See the LICENSE file that was distributed with this source code.
 */

namespace KimaiPlugin\RecurringTimesheetBundle\tests\Recurrence;

use KimaiPlugin\RecurringTimesheetBundle\Recurrence\OccurrenceCalculator;
use KimaiPlugin\RecurringTimesheetBundle\Recurrence\RecurrenceUnit;
use PHPUnit\Framework\TestCase;

/**
 * @covers \KimaiPlugin\RecurringTimesheetBundle\Recurrence\OccurrenceCalculator
 */
class OccurrenceCalculatorTest extends TestCase
{
    /**
     * @return array<string, array{string, int, RecurrenceUnit, string}>
     */
    public static function nextBeginProvider(): array
    {
        return [
            'one day' => ['2026-09-14 09:00:00', 1, RecurrenceUnit::DAY, '2026-09-15 09:00:00'],
            '30 days' => ['2026-09-14 09:00:00', 30, RecurrenceUnit::DAY, '2026-10-14 09:00:00'],
            'two weeks' => ['2026-09-14 09:00:00', 2, RecurrenceUnit::WEEK, '2026-09-28 09:00:00'],
            'one month' => ['2026-09-14 09:00:00', 1, RecurrenceUnit::MONTH, '2026-10-14 09:00:00'],
            'month overflow clamps' => ['2026-01-31 08:30:00', 1, RecurrenceUnit::MONTH, '2026-02-28 08:30:00'],
            'month overflow leap year' => ['2028-01-31 08:30:00', 1, RecurrenceUnit::MONTH, '2028-02-29 08:30:00'],
            'three months across year' => ['2026-11-30 08:30:00', 3, RecurrenceUnit::MONTH, '2027-02-28 08:30:00'],
            'one year' => ['2026-09-14 09:00:00', 1, RecurrenceUnit::YEAR, '2027-09-14 09:00:00'],
            'leap day plus one year' => ['2028-02-29 09:00:00', 1, RecurrenceUnit::YEAR, '2029-02-28 09:00:00'],
            'leap day plus four years' => ['2028-02-29 09:00:00', 4, RecurrenceUnit::YEAR, '2032-02-29 09:00:00'],
            'day across dst keeps wall time' => ['2026-03-28 09:00:00', 1, RecurrenceUnit::DAY, '2026-03-29 09:00:00'],
        ];
    }

    /**
     * @dataProvider nextBeginProvider
     */
    public function testNextBegin(string $begin, int $interval, RecurrenceUnit $unit, string $expected): void
    {
        $sut = new OccurrenceCalculator();
        $tz = new \DateTimeZone('Europe/Berlin');
        $result = $sut->nextBegin(new \DateTimeImmutable($begin, $tz), $interval, $unit);

        self::assertSame($expected, $result->format('Y-m-d H:i:s'));
        self::assertSame('Europe/Berlin', $result->getTimezone()->getName());
    }

    public function testPeriodEnd(): void
    {
        $calculator = new OccurrenceCalculator();
        $tz = new \DateTimeZone('Europe/Berlin');

        self::assertSame('2026-12-31', $calculator->periodEnd(new \DateTimeImmutable('2026-07-01 00:00', $tz), 6, RecurrenceUnit::MONTH)->format('Y-m-d'));
        self::assertSame('2027-12-31', $calculator->periodEnd(new \DateTimeImmutable('2027-01-01 00:00', $tz), 12, RecurrenceUnit::MONTH)->format('Y-m-d'));
        self::assertSame('2026-11-28', $calculator->periodEnd(new \DateTimeImmutable('2026-10-29 09:00', $tz), 1, RecurrenceUnit::MONTH)->format('Y-m-d'));
        self::assertSame('2026-09-20', $calculator->periodEnd(new \DateTimeImmutable('2026-09-14 09:00', $tz), 1, RecurrenceUnit::WEEK)->format('Y-m-d'));
    }

    public function testNextBeginRejectsZeroInterval(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        (new OccurrenceCalculator())->nextBegin(new \DateTimeImmutable(), 0, RecurrenceUnit::DAY);
    }

    public function testNextEndKeepsDurationAcrossDst(): void
    {
        $sut = new OccurrenceCalculator();
        $tz = new \DateTimeZone('Europe/Berlin');
        $begin = new \DateTimeImmutable('2026-03-28 01:00:00', $tz);
        $end = new \DateTimeImmutable('2026-03-28 04:00:00', $tz);

        $nextBegin = $sut->nextBegin($begin, 1, RecurrenceUnit::DAY);
        $nextEnd = $sut->nextEnd($begin, $end, $nextBegin);

        self::assertSame('2026-03-29 01:00:00', $nextBegin->format('Y-m-d H:i:s'));
        // 3 hours later on the DST switch day is 05:00 wall time
        self::assertSame('2026-03-29 05:00:00', $nextEnd->format('Y-m-d H:i:s'));
        self::assertSame(3 * 3600, $nextEnd->getTimestamp() - $nextBegin->getTimestamp());
    }

    public function testIsDue(): void
    {
        $sut = new OccurrenceCalculator();
        $tz = new \DateTimeZone('Europe/Berlin');
        $now = new \DateTimeImmutable('2026-09-14 02:00:00', $tz);

        self::assertTrue($sut->isDue(new \DateTimeImmutable('2026-09-14 14:00:00', $tz), $now), 'later today is due');
        self::assertTrue($sut->isDue(new \DateTimeImmutable('2026-09-13 09:00:00', $tz), $now), 'yesterday is due');
        self::assertFalse($sut->isDue(new \DateTimeImmutable('2026-09-15 00:00:00', $tz), $now), 'tomorrow is not due');
        // 2026-09-14 23:30 in Berlin is already 2026-09-15 in Auckland, but the users day counts
        self::assertTrue($sut->isDue(new \DateTimeImmutable('2026-09-14 23:30:00', $tz), $now));
    }
}
