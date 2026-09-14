<?php

/*
 * This file is part of the RecurringTimesheetBundle for Kimai.
 * Copyright (C) 2026 Sven Krefeld
 *
 * Licensed under the GNU Affero General Public License v3.0 or later.
 * See the LICENSE file that was distributed with this source code.
 */

namespace KimaiPlugin\RecurringTimesheetBundle\EventSubscriber;

use App\Entity\Timesheet;
use App\Event\TimesheetCreatePreEvent;
use App\Event\TimesheetDuplicatePreEvent;
use App\Event\TimesheetRestartPreEvent;
use App\Event\TimesheetUpdateMultiplePreEvent;
use App\Event\TimesheetUpdatePreEvent;
use KimaiPlugin\RecurringTimesheetBundle\Recurrence\RecurrenceSettings;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Keeps the series id consistent: every recurring timesheet belongs to exactly one series,
 * copies never inherit a series and stopped series lose their id, so re-enabling starts fresh.
 */
final class SeriesSubscriber implements EventSubscriberInterface
{
    public static function getSubscribedEvents(): array
    {
        return [
            TimesheetCreatePreEvent::class => ['onSave', 100],
            TimesheetUpdatePreEvent::class => ['onSave', 100],
            TimesheetUpdateMultiplePreEvent::class => ['onSaveMultiple', 100],
            TimesheetDuplicatePreEvent::class => ['onCopy', 100],
            TimesheetRestartPreEvent::class => ['onCopy', 100],
        ];
    }

    public function onSave(TimesheetCreatePreEvent|TimesheetUpdatePreEvent $event): void
    {
        $this->synchronize($event->getTimesheet());
    }

    public function onSaveMultiple(TimesheetUpdateMultiplePreEvent $event): void
    {
        foreach ($event->getTimesheets() as $timesheet) {
            $this->synchronize($timesheet);
        }
    }

    /**
     * Duplicates and restarts are new, independent entries. If the user explicitly ticked
     * "recurring" in the duplicate form, synchronize() assigns a fresh series on create.
     */
    public function onCopy(TimesheetDuplicatePreEvent|TimesheetRestartPreEvent $event): void
    {
        $timesheet = $event->getTimesheet();
        $settings = RecurrenceSettings::fromTimesheet($timesheet);

        if ($event instanceof TimesheetRestartPreEvent || $timesheet->getEnd() === null) {
            RecurrenceSettings::disable($timesheet);

            return;
        }

        if ($settings->getSeries() !== null && $settings->getSeries() === RecurrenceSettings::fromTimesheet($event->getOriginalTimesheet())->getSeries()) {
            RecurrenceSettings::clearSeries($timesheet);
        }
    }

    private function synchronize(Timesheet $timesheet): void
    {
        $settings = RecurrenceSettings::fromTimesheet($timesheet);

        if (!$settings->isRecurring()) {
            if ($settings->getSeries() !== null) {
                RecurrenceSettings::clearSeries($timesheet);
            }

            return;
        }

        if ($settings->getSeries() === null) {
            RecurrenceSettings::assignSeries($timesheet, RecurrenceSettings::generateSeriesId());
        }
    }
}
