<?php

/*
 * This file is part of the RecurringTimesheetBundle for Kimai.
 * Copyright (C) 2026 Sven Krefeld
 *
 * Licensed under the GNU Affero General Public License v3.0 or later.
 * See the LICENSE file that was distributed with this source code.
 */

namespace KimaiPlugin\RecurringTimesheetBundle\tests\Recurrence;

use App\Entity\Activity;
use App\Entity\Project;
use App\Entity\Tag;
use App\Entity\Timesheet;
use App\Entity\TimesheetMeta;
use App\Entity\User;
use KimaiPlugin\RecurringTimesheetBundle\Recurrence\NextOccurrenceFactory;
use KimaiPlugin\RecurringTimesheetBundle\Recurrence\OccurrenceCalculator;
use KimaiPlugin\RecurringTimesheetBundle\Recurrence\RecurrenceSettings;
use KimaiPlugin\RecurringTimesheetBundle\Recurrence\RecurrenceUnit;
use PHPUnit\Framework\TestCase;

/**
 * @covers \KimaiPlugin\RecurringTimesheetBundle\Recurrence\NextOccurrenceFactory
 * @covers \KimaiPlugin\RecurringTimesheetBundle\Recurrence\RecurrenceSettings
 */
class NextOccurrenceFactoryTest extends TestCase
{
    private function createTemplate(string $begin, string $end, string $unit = 'day', string $interval = '1'): Timesheet
    {
        $tz = new \DateTimeZone('Europe/Berlin');
        $user = new User();
        $user->setUserIdentifier('tester');
        $user->setTimezone('Europe/Berlin');

        $timesheet = new Timesheet();
        $timesheet->setUser($user);
        $timesheet->setProject(new Project());
        $timesheet->setActivity(new Activity());
        $timesheet->setBegin(new \DateTime($begin, $tz));
        $timesheet->setEnd(new \DateTime($end, $tz));
        $timesheet->setDescription('Daily standup');
        $timesheet->setHourlyRate(80.0);
        $timesheet->setRate(80.0);
        $timesheet->setExported(true);
        $timesheet->addTag((new Tag())->setName('meeting'));

        foreach ([
            RecurrenceUnit::META_RECURRING => '1',
            RecurrenceUnit::META_INTERVAL => $interval . ' ' . $unit,
            RecurrenceUnit::META_SERIES => 'abc-123',
        ] as $name => $value) {
            $timesheet->setMetaField((new TimesheetMeta())->setName($name)->setValue($value));
        }

        return $timesheet;
    }

    public function testCreatesShiftedCopy(): void
    {
        $template = $this->createTemplate('2026-09-13 09:00:00', '2026-09-13 09:15:00');
        $settings = RecurrenceSettings::fromTimesheet($template);
        $now = new \DateTimeImmutable('2026-09-14 00:05:00', new \DateTimeZone('Europe/Berlin'));

        $next = (new NextOccurrenceFactory(new OccurrenceCalculator()))->create($template, $settings, $now);

        self::assertNotNull($next);
        self::assertNotSame($template, $next);
        self::assertNull($next->getId());
        self::assertSame('2026-09-14 09:00:00', $next->getBegin()?->format('Y-m-d H:i:s'));
        self::assertSame('2026-09-14 09:15:00', $next->getEnd()?->format('Y-m-d H:i:s'));
        self::assertSame(900, $next->getDuration());
        self::assertSame('Daily standup', $next->getDescription());
        self::assertSame($template->getProject(), $next->getProject());
        self::assertSame($template->getActivity(), $next->getActivity());
        self::assertSame($template->getUser(), $next->getUser());
        self::assertFalse($next->isExported());
        self::assertSame(0.0, $next->getRate());
        self::assertSame(80.0, $next->getHourlyRate(), 'explicit hourly rate is kept');
        self::assertCount(1, $next->getTags());

        $nextSettings = RecurrenceSettings::fromTimesheet($next);
        self::assertTrue($nextSettings->isRecurring());
        self::assertSame('abc-123', $nextSettings->getSeries());
        self::assertSame(1, $nextSettings->getInterval());
        self::assertSame(RecurrenceUnit::DAY, $nextSettings->getUnit());
        self::assertTrue($nextSettings->isActive());

        // template is untouched
        self::assertSame('2026-09-13 09:00:00', $template->getBegin()?->format('Y-m-d H:i:s'));
        self::assertTrue($template->isExported());
    }

    public function testDescriptionTemplateRendersPeriodOfNewEntry(): void
    {
        $template = $this->createTemplate('2026-01-01 00:00:00', '2026-01-01 00:00:00', 'month', '6');
        $template->setDescription('Januar 2026 - Juni 2026');
        $template->getUser()?->setLanguage('de');
        $template->setMetaField((new TimesheetMeta())->setName(RecurrenceUnit::META_DESCRIPTION)->setValue('{start} - {end}'));
        $now = new \DateTimeImmutable('2026-12-22 05:00:00', new \DateTimeZone('Europe/Berlin'));
        $factory = new NextOccurrenceFactory(new OccurrenceCalculator());

        $next = $factory->create($template, RecurrenceSettings::fromTimesheet($template), $now);

        self::assertNotNull($next);
        self::assertSame('2026-07-01', $next->getBegin()?->format('Y-m-d'));
        self::assertSame('Juli 2026 - Dezember 2026', $next->getDescription());
        self::assertSame('Januar 2026 - Juni 2026', $template->getDescription(), 'template is untouched');

        // the template text travels with the series, so the occurrence after the next one renders its own period
        $nextSettings = RecurrenceSettings::fromTimesheet($next);
        self::assertSame('{start} - {end}', $nextSettings->getDescriptionTemplate());
        $afterNext = $factory->create($next, $nextSettings, new \DateTimeImmutable('2027-01-01 05:00:00', new \DateTimeZone('Europe/Berlin')));
        self::assertNotNull($afterNext);
        self::assertSame('Januar 2027 - Juni 2027', $afterNext->getDescription());
    }

    public function testWithoutDescriptionTemplateTheDescriptionIsCopied(): void
    {
        $template = $this->createTemplate('2026-09-13 09:00:00', '2026-09-13 09:15:00');
        $template->setMetaField((new TimesheetMeta())->setName(RecurrenceUnit::META_DESCRIPTION)->setValue('  '));
        $now = new \DateTimeImmutable('2026-09-14 00:05:00', new \DateTimeZone('Europe/Berlin'));

        $next = (new NextOccurrenceFactory(new OccurrenceCalculator()))->create($template, RecurrenceSettings::fromTimesheet($template), $now);

        self::assertSame('Daily standup', $next?->getDescription());
    }

    public function testReturnsNullWhenNotDue(): void
    {
        $template = $this->createTemplate('2026-09-14 09:00:00', '2026-09-14 09:15:00', 'week');
        $settings = RecurrenceSettings::fromTimesheet($template);
        $now = new \DateTimeImmutable('2026-09-20 23:00:00', new \DateTimeZone('Europe/Berlin'));

        self::assertNull((new NextOccurrenceFactory(new OccurrenceCalculator()))->create($template, $settings, $now));

        $now = new \DateTimeImmutable('2026-09-21 00:00:01', new \DateTimeZone('Europe/Berlin'));
        self::assertNotNull((new NextOccurrenceFactory(new OccurrenceCalculator()))->create($template, $settings, $now));
    }

    public function testReturnsNullForRunningOrIncompleteTemplate(): void
    {
        $factory = new NextOccurrenceFactory(new OccurrenceCalculator());
        $now = new \DateTimeImmutable('2030-01-01', new \DateTimeZone('Europe/Berlin'));

        $running = $this->createTemplate('2026-09-13 09:00:00', '2026-09-13 09:15:00');
        $running->setEnd(null);
        self::assertNull($factory->create($running, RecurrenceSettings::fromTimesheet($running), $now));

        $badUnit = $this->createTemplate('2026-09-13 09:00:00', '2026-09-13 09:15:00', 'fortnight');
        $settings = RecurrenceSettings::fromTimesheet($badUnit);
        self::assertNull($settings->getUnit());
        self::assertFalse($settings->isActive());
        self::assertNull($factory->create($badUnit, $settings, $now));
    }

    public function testSettingsAcceptCastedAndRawValues(): void
    {
        $timesheet = new Timesheet();
        $timesheet->setMetaField((new TimesheetMeta())->setName(RecurrenceUnit::META_RECURRING)->setValue('0'));
        self::assertFalse(RecurrenceSettings::fromTimesheet($timesheet)->isRecurring());

        $timesheet = new Timesheet();
        $timesheet->setMetaField((new TimesheetMeta())->setName(RecurrenceUnit::META_RECURRING)->setValue(true));
        $timesheet->setMetaField((new TimesheetMeta())->setName(RecurrenceUnit::META_INTERVAL)->setValue('31 day'));
        self::assertTrue(RecurrenceSettings::fromTimesheet($timesheet)->isRecurring());
        self::assertSame(31, RecurrenceSettings::fromTimesheet($timesheet)->getInterval());
        self::assertFalse(RecurrenceSettings::fromTimesheet($timesheet)->hasValidInterval());

        self::assertSame([2, RecurrenceUnit::WEEK], RecurrenceSettings::parseInterval(' 2  Week '));
        self::assertNull(RecurrenceSettings::parseInterval('2'));
        self::assertNull(RecurrenceSettings::parseInterval('2 fortnight'));
        self::assertNull(RecurrenceSettings::parseInterval(2));
        self::assertSame('3 month', RecurrenceSettings::formatInterval(3, RecurrenceUnit::MONTH));

        self::assertMatchesRegularExpression('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/', RecurrenceSettings::generateSeriesId());
    }
}
