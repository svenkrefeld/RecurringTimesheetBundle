<?php

/*
 * This file is part of the RecurringTimesheetBundle for Kimai.
 * Copyright (C) 2026 Sven Krefeld
 *
 * Licensed under the GNU Affero General Public License v3.0 or later.
 * See the LICENSE file that was distributed with this source code.
 */

namespace KimaiPlugin\RecurringTimesheetBundle\tests\Recurrence;

use KimaiPlugin\RecurringTimesheetBundle\Recurrence\DescriptionRenderer;
use PHPUnit\Framework\TestCase;

/**
 * @covers \KimaiPlugin\RecurringTimesheetBundle\Recurrence\DescriptionRenderer
 */
class DescriptionRendererTest extends TestCase
{
    private function date(string $date): \DateTimeImmutable
    {
        return new \DateTimeImmutable($date, new \DateTimeZone('Europe/Berlin'));
    }

    public function testRendersMonthPeriodInGerman(): void
    {
        $result = (new DescriptionRenderer())->render('{start} - {end}', $this->date('2026-07-01 00:00'), $this->date('2026-12-31'), 'de');

        self::assertSame('Juli 2026 - Dezember 2026', $result);
    }

    public function testRendersMonthPeriodInEnglish(): void
    {
        $result = (new DescriptionRenderer())->render('{start} - {end}', $this->date('2027-01-01'), $this->date('2027-12-31'), 'en');

        self::assertSame('January 2027 - December 2027', $result);
    }

    public function testRendersAllPlaceholders(): void
    {
        $result = (new DescriptionRenderer())->render(
            'Wartung {month} {year}: {start_date} bis {end_date}',
            $this->date('2026-10-29 09:00'),
            $this->date('2026-11-28'),
            'de'
        );

        self::assertSame('Wartung Oktober 2026: 29.10.2026 bis 28.11.2026', $result);
    }

    public function testKeepsTextWithoutPlaceholdersAndUnknownPlaceholders(): void
    {
        $renderer = new DescriptionRenderer();

        self::assertSame('inkl. 10% Rabatt', $renderer->render('inkl. 10% Rabatt', $this->date('2026-07-01'), $this->date('2026-12-31'), 'de'));
        self::assertSame('{foo} 2026', $renderer->render('{foo} {year}', $this->date('2026-07-01'), $this->date('2026-12-31'), 'de'));
    }

    public function testKeepsLineBreaks(): void
    {
        $result = (new DescriptionRenderer())->render("inkl. 10% Rabatt\n{start} - {end}", $this->date('2027-01-01'), $this->date('2027-12-31'), 'de');

        self::assertSame("inkl. 10% Rabatt\nJanuar 2027 - Dezember 2027", $result);
    }
}
