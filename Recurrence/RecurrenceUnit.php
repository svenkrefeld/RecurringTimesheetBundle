<?php

/*
 * This file is part of the RecurringTimesheetBundle for Kimai.
 * Copyright (C) 2026 Sven Krefeld
 *
 * Licensed under the GNU Affero General Public License v3.0 or later.
 * See the LICENSE file that was distributed with this source code.
 */

namespace KimaiPlugin\RecurringTimesheetBundle\Recurrence;

enum RecurrenceUnit: string
{
    case DAY = 'day';
    case WEEK = 'week';
    case MONTH = 'month';
    case YEAR = 'year';

    /**
     * Meta field names stored on every recurring timesheet.
     */
    public const META_RECURRING = 'recurring';
    /** value format: "<amount> <unit>", e.g. "2 week" */
    public const META_INTERVAL = 'recurring_interval';
    public const META_SERIES = 'recurring_series';
    /** optional description template for generated entries, see DescriptionRenderer */
    public const META_DESCRIPTION = 'recurring_description';

    public const MIN_INTERVAL = 1;
    public const MAX_INTERVAL = 30;

    /**
     * @return array<string, string> translation key => value, ready for a ChoiceType
     */
    public static function choices(): array
    {
        $choices = [];
        foreach (self::cases() as $case) {
            $choices['recurring_timesheet.unit.' . $case->value] = $case->value;
        }

        return $choices;
    }
}
