<?php

/*
 * This file is part of the RecurringTimesheetBundle for Kimai.
 * Copyright (C) 2026 Sven Krefeld
 *
 * Licensed under the GNU Affero General Public License v3.0 or later.
 * See the LICENSE file that was distributed with this source code.
 */

namespace KimaiPlugin\RecurringTimesheetBundle\Validator\Constraints;

use App\Entity\Timesheet as TimesheetEntity;
use KimaiPlugin\RecurringTimesheetBundle\Recurrence\RecurrenceSettings;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;
use Symfony\Component\Validator\Exception\UnexpectedTypeException;

final class RecurringTimesheetValidator extends ConstraintValidator
{
    public function validate(mixed $value, Constraint $constraint): void
    {
        if (!($constraint instanceof RecurringTimesheet)) {
            throw new UnexpectedTypeException($constraint, RecurringTimesheet::class);
        }

        if (!\is_object($value) || !($value instanceof TimesheetEntity)) {
            throw new UnexpectedTypeException($value, TimesheetEntity::class);
        }

        $settings = RecurrenceSettings::fromTimesheet($value);
        if (!$settings->isRecurring()) {
            return;
        }

        if ($value->getEnd() === null) {
            $this->context->buildViolation($constraint->messageEndRequired)
                ->atPath('end_time')
                ->setTranslationDomain('validators')
                ->setCode(RecurringTimesheet::END_REQUIRED_ERROR)
                ->addViolation();
        }

        if (!$settings->hasValidInterval() || $settings->getUnit() === null) {
            $this->context->buildViolation($constraint->messageIntervalInvalid)
                ->atPath('metaFields')
                ->setTranslationDomain('validators')
                ->setCode(RecurringTimesheet::INTERVAL_INVALID_ERROR)
                ->addViolation();
        }
    }
}
