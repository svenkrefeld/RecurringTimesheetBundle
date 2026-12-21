<?php

/*
 * This file is part of the RecurringTimesheetBundle for Kimai.
 * Copyright (C) 2026 Sven Krefeld
 *
 * Licensed under the GNU Affero General Public License v3.0 or later.
 * See the LICENSE file that was distributed with this source code.
 */

namespace KimaiPlugin\RecurringTimesheetBundle\tests\EventSubscriber;

use App\Entity\Timesheet;
use App\Entity\TimesheetMeta;
use App\Event\TimesheetCreatePreEvent;
use App\Event\TimesheetDuplicatePreEvent;
use App\Event\TimesheetMetaDefinitionEvent;
use App\Event\TimesheetRestartPreEvent;
use App\Event\TimesheetUpdatePreEvent;
use App\Form\Type\YesNoType;
use KimaiPlugin\RecurringTimesheetBundle\EventSubscriber\MetaFieldSubscriber;
use KimaiPlugin\RecurringTimesheetBundle\EventSubscriber\SeriesSubscriber;
use KimaiPlugin\RecurringTimesheetBundle\Recurrence\RecurrenceSettings;
use KimaiPlugin\RecurringTimesheetBundle\Recurrence\RecurrenceUnit;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;

/**
 * @covers \KimaiPlugin\RecurringTimesheetBundle\EventSubscriber\SeriesSubscriber
 * @covers \KimaiPlugin\RecurringTimesheetBundle\EventSubscriber\MetaFieldSubscriber
 */
class SubscriberTest extends TestCase
{
    /**
     * @param array<string, mixed> $values
     */
    private function withMeta(Timesheet $timesheet, array $values): Timesheet
    {
        foreach ($values as $name => $value) {
            $timesheet->setMetaField((new TimesheetMeta())->setName($name)->setValue($value));
        }

        return $timesheet;
    }

    public function testCreateAssignsSeriesForRecurringEntries(): void
    {
        $sut = new SeriesSubscriber();
        $timesheet = $this->withMeta(new Timesheet(), [RecurrenceUnit::META_RECURRING => '1']);

        $sut->onSave(new TimesheetCreatePreEvent($timesheet));

        $series = RecurrenceSettings::fromTimesheet($timesheet)->getSeries();
        self::assertNotNull($series);

        // a second save keeps the series
        $sut->onSave(new TimesheetUpdatePreEvent($timesheet));
        self::assertSame($series, RecurrenceSettings::fromTimesheet($timesheet)->getSeries());
    }

    public function testDisablingRecurrenceClearsSeries(): void
    {
        $sut = new SeriesSubscriber();
        $timesheet = $this->withMeta(new Timesheet(), [
            RecurrenceUnit::META_RECURRING => '0',
            RecurrenceUnit::META_SERIES => 'abc',
        ]);

        $sut->onSave(new TimesheetUpdatePreEvent($timesheet));

        self::assertNull(RecurrenceSettings::fromTimesheet($timesheet)->getSeries());
        self::assertNull($timesheet->getMetaField(RecurrenceUnit::META_SERIES)?->getValue());
    }

    public function testNonRecurringEntriesAreLeftAlone(): void
    {
        $sut = new SeriesSubscriber();
        $timesheet = new Timesheet();

        $sut->onSave(new TimesheetCreatePreEvent($timesheet));

        self::assertCount(0, $timesheet->getMetaFields());
    }

    public function testDuplicateOfSeriesEntryStartsNewSeries(): void
    {
        $sut = new SeriesSubscriber();
        $original = $this->withMeta(new Timesheet(), [
            RecurrenceUnit::META_RECURRING => '1',
            RecurrenceUnit::META_SERIES => 'abc',
        ]);
        $original->setBegin(new \DateTime('2026-09-01 09:00'));
        $original->setEnd(new \DateTime('2026-09-01 10:00'));
        $copy = clone $original;

        $sut->onCopy(new TimesheetDuplicatePreEvent($copy, $original));
        $afterCopy = RecurrenceSettings::fromTimesheet($copy);
        self::assertNull($afterCopy->getSeries());
        self::assertTrue($afterCopy->isRecurring());

        $sut->onSave(new TimesheetCreatePreEvent($copy));
        $afterSave = RecurrenceSettings::fromTimesheet($copy);
        $newSeries = $afterSave->getSeries();
        self::assertNotNull($newSeries);
        self::assertNotSame('abc', $newSeries);
        self::assertSame('abc', RecurrenceSettings::fromTimesheet($original)->getSeries());
    }

    public function testRestartNeverProducesRecurringEntry(): void
    {
        $sut = new SeriesSubscriber();
        $original = $this->withMeta(new Timesheet(), [
            RecurrenceUnit::META_RECURRING => '1',
            RecurrenceUnit::META_SERIES => 'abc',
        ]);
        $copy = clone $original;
        $copy->setEnd(null);

        $sut->onCopy(new TimesheetRestartPreEvent($copy, $original));

        $settings = RecurrenceSettings::fromTimesheet($copy);
        self::assertFalse($settings->isRecurring());
        self::assertNull($settings->getSeries());
    }

    public function testMetaDefinitionForNewEntry(): void
    {
        $sut = new MetaFieldSubscriber();
        $timesheet = new Timesheet();

        $sut->loadTimesheetMeta(new TimesheetMetaDefinitionEvent($timesheet));

        self::assertCount(4, $timesheet->getMetaFields());
        $recurring = $timesheet->getMetaField(RecurrenceUnit::META_RECURRING);
        self::assertNotNull($recurring);
        self::assertSame(YesNoType::class, $recurring->getType());
        self::assertTrue($recurring->isVisible());
        self::assertNull($recurring->getValue());

        $settings = RecurrenceSettings::fromTimesheet($timesheet);
        self::assertFalse($settings->isRecurring());
        self::assertSame(1, $settings->getInterval());
        self::assertSame(RecurrenceUnit::WEEK, $settings->getUnit());
        self::assertNull($settings->getSeries());
        self::assertNull($settings->getDescriptionTemplate());

        $description = $timesheet->getMetaField(RecurrenceUnit::META_DESCRIPTION);
        self::assertNotNull($description);
        self::assertFalse($description->isVisible(), 'description template is not shown in listings');
        self::assertSame(TextareaType::class, $description->getType(), 'multi-line descriptions need a textarea');

        foreach ($timesheet->getMetaFields() as $meta) {
            self::assertTrue($meta->isDefined(), $meta->getName() . ' must have a form type');
        }
    }

    public function testMetaDefinitionKeepsValuesOfExistingEntry(): void
    {
        $sut = new MetaFieldSubscriber();
        $timesheet = $this->withMeta(new Timesheet(), [
            RecurrenceUnit::META_RECURRING => '1',
            RecurrenceUnit::META_INTERVAL => '3 month',
            RecurrenceUnit::META_SERIES => 'abc',
        ]);
        $reflection = new \ReflectionProperty(Timesheet::class, 'id');
        $reflection->setValue($timesheet, 42);

        $sut->loadTimesheetMeta(new TimesheetMetaDefinitionEvent($timesheet));

        $settings = RecurrenceSettings::fromTimesheet($timesheet);
        self::assertTrue($settings->isRecurring());
        self::assertSame(3, $settings->getInterval());
        self::assertSame(RecurrenceUnit::MONTH, $settings->getUnit());
        self::assertSame('abc', $settings->getSeries());
    }

    public function testMetaDefinitionDisablesRecurrenceOnCopies(): void
    {
        $sut = new MetaFieldSubscriber();
        $copy = $this->withMeta(new Timesheet(), [
            RecurrenceUnit::META_RECURRING => '1',
            RecurrenceUnit::META_INTERVAL => '3 month',
            RecurrenceUnit::META_SERIES => 'abc',
        ]);

        $sut->loadTimesheetMeta(new TimesheetMetaDefinitionEvent($copy));

        $settings = RecurrenceSettings::fromTimesheet($copy);
        self::assertFalse($settings->isRecurring());
        self::assertNull($settings->getSeries());
        self::assertSame(3, $settings->getInterval(), 'interval is kept as suggestion');
        self::assertSame(RecurrenceUnit::MONTH, $settings->getUnit());
    }
}
