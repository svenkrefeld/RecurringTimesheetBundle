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
 * Renders the description of a generated entry from the description template of its series.
 *
 * The period of an occurrence starts at its begin and ends the day before the next occurrence,
 * e.g. "6 month" starting 2026-07-01 covers 2026-07-01 to 2026-12-31.
 */
final class DescriptionRenderer
{
    public const PLACEHOLDERS = ['{start}', '{end}', '{start_date}', '{end_date}', '{month}', '{year}'];

    public function render(string $template, \DateTimeImmutable $periodStart, \DateTimeImmutable $periodEnd, string $locale): string
    {
        return strtr($template, [
            '{start}' => $this->format($periodStart, 'MMMM y', $locale),
            '{end}' => $this->format($periodEnd, 'MMMM y', $locale),
            '{start_date}' => $this->formatDate($periodStart, $locale),
            '{end_date}' => $this->formatDate($periodEnd, $locale),
            '{month}' => $this->format($periodStart, 'MMMM', $locale),
            '{year}' => $periodStart->format('Y'),
        ]);
    }

    private function format(\DateTimeImmutable $date, string $pattern, string $locale): string
    {
        $formatter = new \IntlDateFormatter($locale, \IntlDateFormatter::NONE, \IntlDateFormatter::NONE, $date->getTimezone(), null, $pattern);

        return (string) $formatter->format($date);
    }

    private function formatDate(\DateTimeImmutable $date, string $locale): string
    {
        $formatter = new \IntlDateFormatter($locale, \IntlDateFormatter::MEDIUM, \IntlDateFormatter::NONE, $date->getTimezone());

        return (string) $formatter->format($date);
    }
}
