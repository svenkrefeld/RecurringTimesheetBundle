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
use App\Entity\TimesheetMeta;

/**
 * Reads and writes the recurrence meta fields of a timesheet.
 *
 * Meta values are stored as strings; depending on whether the meta definition event ran,
 * getValue() might return the raw string or an already casted value - this class handles both.
 */
final class RecurrenceSettings
{
    private function __construct(
        private readonly bool $recurring,
        private readonly ?int $interval,
        private readonly ?RecurrenceUnit $unit,
        private readonly ?string $series,
        private readonly ?string $descriptionTemplate = null,
    ) {
    }

    public static function fromTimesheet(Timesheet $timesheet): self
    {
        $recurring = self::rawValue($timesheet, RecurrenceUnit::META_RECURRING);
        $interval = self::parseInterval(self::rawValue($timesheet, RecurrenceUnit::META_INTERVAL));
        $series = self::rawValue($timesheet, RecurrenceUnit::META_SERIES);
        $description = self::rawValue($timesheet, RecurrenceUnit::META_DESCRIPTION);

        return new self(
            \in_array($recurring, [true, 1, '1', 'true', 'yes', 'on'], true),
            $interval[0] ?? null,
            $interval[1] ?? null,
            (\is_string($series) && $series !== '') ? $series : null,
            (\is_string($description) && $description !== '') ? $description : null,
        );
    }

    /**
     * Parses the stored interval, e.g. "2 week".
     *
     * @return array{0: int, 1: RecurrenceUnit}|null
     */
    public static function parseInterval(mixed $value): ?array
    {
        if (!\is_string($value) || preg_match('/^\s*(\d{1,3})\s+([a-z]+)\s*$/i', $value, $matches) !== 1) {
            return null;
        }

        $unit = RecurrenceUnit::tryFrom(strtolower($matches[2]));
        if ($unit === null) {
            return null;
        }

        return [(int) $matches[1], $unit];
    }

    public static function formatInterval(int $interval, RecurrenceUnit $unit): string
    {
        return \sprintf('%d %s', $interval, $unit->value);
    }

    public function isRecurring(): bool
    {
        return $this->recurring;
    }

    public function getInterval(): ?int
    {
        return $this->interval;
    }

    public function hasValidInterval(): bool
    {
        return $this->interval !== null
            && $this->interval >= RecurrenceUnit::MIN_INTERVAL
            && $this->interval <= RecurrenceUnit::MAX_INTERVAL;
    }

    public function getUnit(): ?RecurrenceUnit
    {
        return $this->unit;
    }

    public function getSeries(): ?string
    {
        return $this->series;
    }

    /**
     * Description template for generated entries (with placeholders), null if the description is copied unchanged.
     */
    public function getDescriptionTemplate(): ?string
    {
        return $this->descriptionTemplate;
    }

    /**
     * A timesheet is an active template for the cron job if it is recurring and fully configured.
     */
    public function isActive(): bool
    {
        return $this->recurring && $this->hasValidInterval() && $this->unit !== null && $this->series !== null;
    }

    public static function assignSeries(Timesheet $timesheet, string $series): void
    {
        self::writeValue($timesheet, RecurrenceUnit::META_SERIES, $series);
    }

    public static function clearSeries(Timesheet $timesheet): void
    {
        self::writeValue($timesheet, RecurrenceUnit::META_SERIES, null);
    }

    /**
     * Turns a copied timesheet (duplicate, restart) into a plain non-recurring entry.
     */
    public static function disable(Timesheet $timesheet): void
    {
        self::writeValue($timesheet, RecurrenceUnit::META_RECURRING, false);
        self::writeValue($timesheet, RecurrenceUnit::META_SERIES, null);
    }

    public static function generateSeriesId(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = \chr((\ord($bytes[6]) & 0x0f) | 0x40);
        $bytes[8] = \chr((\ord($bytes[8]) & 0x3f) | 0x80);

        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
    }

    private static function rawValue(Timesheet $timesheet, string $name): mixed
    {
        $meta = $timesheet->getMetaField($name);
        if ($meta === null) {
            return null;
        }

        $value = $meta->getValue();
        if (\is_bool($value) || \is_int($value) || \is_float($value)) {
            return $value;
        }

        if (\is_string($value)) {
            $value = trim($value);

            return $value === '' ? null : $value;
        }

        return null;
    }

    private static function writeValue(Timesheet $timesheet, string $name, mixed $value): void
    {
        $meta = $timesheet->getMetaField($name);
        if ($meta === null) {
            $meta = new TimesheetMeta();
            $meta->setName($name);
            $meta->setIsVisible(false);
            $timesheet->setMetaField($meta);
        }
        $meta->setValue($value);
    }
}
