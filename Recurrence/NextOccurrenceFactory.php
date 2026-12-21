<?php

/*
 * This file is part of the RecurringTimesheetBundle for Kimai.
 * Copyright (C) 2026 Sven Krefeld
 *
 * Licensed under the GNU Affero General Public License v3.0 or later.
 * See the LICENSE file that was distributed with this source code.
 */

namespace KimaiPlugin\RecurringTimesheetBundle\Recurrence;

use App\Entity\Timesheet;

/**
 * Builds the next occurrence of a recurring timesheet from its template (the latest entry of the series).
 */
final class NextOccurrenceFactory
{
    public function __construct(
        private readonly OccurrenceCalculator $calculator,
        private readonly DescriptionRenderer $descriptions = new DescriptionRenderer(),
    ) {
    }

    /**
     * Returns the next occurrence, or null if the template is incomplete or the next occurrence is not due yet.
     *
     * @param \DateTimeImmutable $userNow "now" in the timezone of the timesheet owner
     */
    public function create(Timesheet $template, RecurrenceSettings $settings, \DateTimeImmutable $userNow): ?Timesheet
    {
        $begin = $template->getBegin();
        $end = $template->getEnd();
        $interval = $settings->getInterval();
        $unit = $settings->getUnit();

        if ($begin === null || $end === null || $interval === null || $unit === null) {
            return null;
        }

        $timezone = $userNow->getTimezone();
        $localBegin = \DateTimeImmutable::createFromInterface($begin)->setTimezone($timezone);
        $localEnd = \DateTimeImmutable::createFromInterface($end)->setTimezone($timezone);

        $nextBegin = $this->calculator->nextBegin($localBegin, $interval, $unit);
        if (!$this->calculator->isDue($nextBegin, $userNow)) {
            return null;
        }
        $nextEnd = $this->calculator->nextEnd($localBegin, $localEnd, $nextBegin);

        $next = clone $template;
        // calculated values are refreshed by the rate calculators on save, explicit hourly/fixed rates are kept
        $next->setRate(0.00);
        $next->setInternalRate(null);
        $next->setBegin(\DateTime::createFromImmutable($nextBegin));
        $next->setEnd(\DateTime::createFromImmutable($nextEnd));
        $next->setDuration($nextEnd->getTimestamp() - $nextBegin->getTimestamp());

        $descriptionTemplate = $settings->getDescriptionTemplate();
        if ($descriptionTemplate !== null) {
            $locale = $template->getUser()?->getLanguage() ?? 'en';
            $periodEnd = $this->calculator->periodEnd($nextBegin, $interval, $unit);
            $next->setDescription($this->descriptions->render($descriptionTemplate, $nextBegin, $periodEnd, $locale));
        }

        return $next;
    }
}
