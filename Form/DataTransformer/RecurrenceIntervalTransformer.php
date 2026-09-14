<?php

/*
 * This file is part of the RecurringTimesheetBundle for Kimai.
 * Copyright (C) 2026 Sven Krefeld
 *
 * Licensed under the GNU Affero General Public License v3.0 or later.
 * See the LICENSE file that was distributed with this source code.
 */

namespace KimaiPlugin\RecurringTimesheetBundle\Form\DataTransformer;

use KimaiPlugin\RecurringTimesheetBundle\Recurrence\RecurrenceSettings;
use KimaiPlugin\RecurringTimesheetBundle\Recurrence\RecurrenceUnit;
use Symfony\Component\Form\DataTransformerInterface;
use Symfony\Component\Form\Exception\TransformationFailedException;

/**
 * Converts the stored meta value ("2 week") into the two form inputs and back.
 *
 * @implements DataTransformerInterface<string|null, array{amount: int|null, unit: string|null}>
 */
final class RecurrenceIntervalTransformer implements DataTransformerInterface
{
    public function transform(mixed $value): array
    {
        $parsed = RecurrenceSettings::parseInterval($value);
        if ($parsed === null) {
            return ['amount' => null, 'unit' => null];
        }

        return ['amount' => $parsed[0], 'unit' => $parsed[1]->value];
    }

    public function reverseTransform(mixed $value): ?string
    {
        if (!\is_array($value)) {
            throw new TransformationFailedException('Expected an array');
        }

        $amount = $value['amount'] ?? null;
        $unit = $value['unit'] ?? null;

        if ($amount === null || $amount === '') {
            return null;
        }

        if (!is_numeric($amount)) {
            throw new TransformationFailedException('Invalid interval');
        }

        $unit = \is_string($unit) ? RecurrenceUnit::tryFrom($unit) : null;
        if ($unit === null) {
            throw new TransformationFailedException('Invalid unit');
        }

        return RecurrenceSettings::formatInterval((int) $amount, $unit);
    }
}
