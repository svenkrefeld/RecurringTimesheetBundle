<?php

/*
 * This file is part of the RecurringTimesheetBundle for Kimai.
 * Copyright (C) 2026 Sven Krefeld
 *
 * Licensed under the GNU Affero General Public License v3.0 or later.
 * See the LICENSE file that was distributed with this source code.
 */

namespace KimaiPlugin\RecurringTimesheetBundle\Validator\Constraints;

use App\Validator\Constraints\TimesheetConstraint;

final class RecurringTimesheet extends TimesheetConstraint
{
    public const END_REQUIRED_ERROR = 'recurring-timesheet-01';
    public const INTERVAL_INVALID_ERROR = 'recurring-timesheet-02';

    protected const ERROR_NAMES = [
        self::END_REQUIRED_ERROR => 'A recurring timesheet needs an end time.',
        self::INTERVAL_INVALID_ERROR => 'The recurrence interval must be between 1 and 30 days, weeks, months or years.',
    ];

    public string $messageEndRequired = 'recurring_timesheet.end_required';
    public string $messageIntervalInvalid = 'recurring_timesheet.interval_invalid';

    public function getTargets(): string
    {
        return self::CLASS_CONSTRAINT;
    }
}
