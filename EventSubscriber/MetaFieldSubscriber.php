<?php

/*
 * This file is part of the RecurringTimesheetBundle for Kimai.
 * Copyright (C) 2026 Sven Krefeld
 *
 * Licensed under the GNU Affero General Public License v3.0 or later.
 * See the LICENSE file that was distributed with this source code.
 */

namespace KimaiPlugin\RecurringTimesheetBundle\EventSubscriber;

use App\Entity\TimesheetMeta;
use App\Event\TimesheetMetaDefinitionEvent;
use App\Event\TimesheetMetaDisplayEvent;
use App\Form\Type\YesNoType;
use KimaiPlugin\RecurringTimesheetBundle\Form\Type\RecurrenceIntervalType;
use KimaiPlugin\RecurringTimesheetBundle\Recurrence\RecurrenceSettings;
use KimaiPlugin\RecurringTimesheetBundle\Recurrence\RecurrenceUnit;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\Regex;

/**
 * Adds the recurrence fields to the timesheet edit form and the "recurring" column to timesheet listings.
 */
final class MetaFieldSubscriber implements EventSubscriberInterface
{
    public static function getSubscribedEvents(): array
    {
        return [
            TimesheetMetaDefinitionEvent::class => ['loadTimesheetMeta', 200],
            TimesheetMetaDisplayEvent::class => ['loadTimesheetField', 200],
        ];
    }

    public function loadTimesheetMeta(TimesheetMetaDefinitionEvent $event): void
    {
        $timesheet = $event->getEntity();
        $settings = RecurrenceSettings::fromTimesheet($timesheet);
        $isNew = $timesheet->getId() === null;

        // a new entity that already carries a series id is a copy (duplicate / restart):
        // it must not silently continue or fork the existing series
        if ($isNew && $settings->getSeries() !== null) {
            RecurrenceSettings::disable($timesheet);
            $settings = RecurrenceSettings::fromTimesheet($timesheet);
        }

        $recurring = (new TimesheetMeta())
            ->setName(RecurrenceUnit::META_RECURRING)
            ->setLabel('recurring_timesheet.recurring')
            ->setType(YesNoType::class)
            ->setOptions(['help' => 'recurring_timesheet.help'])
            ->setOrder(1000)
            ->setIsVisible(true);

        $interval = (new TimesheetMeta())
            ->setName(RecurrenceUnit::META_INTERVAL)
            ->setLabel('recurring_timesheet.interval')
            ->setType(RecurrenceIntervalType::class)
            ->setOrder(1001)
            ->setIsVisible(false);

        $description = (new TimesheetMeta())
            ->setName(RecurrenceUnit::META_DESCRIPTION)
            ->setLabel('recurring_timesheet.description')
            ->setType(TextareaType::class)
            ->setOptions(['required' => false, 'help' => 'recurring_timesheet.description_help', 'attr' => ['rows' => 2]])
            ->addConstraint(new Length(max: 500))
            ->setOrder(1002)
            ->setIsVisible(false);

        $series = (new TimesheetMeta())
            ->setName(RecurrenceUnit::META_SERIES)
            ->setType(HiddenType::class)
            ->setOptions(['label' => false])
            ->addConstraint(new Length(max: 36))
            ->addConstraint(new Regex('/^[a-f0-9-]*$/'))
            ->setOrder(1003)
            ->setIsVisible(false);

        // sensible default for brand new entries
        if ($isNew && $settings->getInterval() === null) {
            $interval->setValue(RecurrenceSettings::formatInterval(1, RecurrenceUnit::WEEK));
        }

        $timesheet->setMetaField($recurring);
        $timesheet->setMetaField($interval);
        $timesheet->setMetaField($description);
        $timesheet->setMetaField($series);
    }

    public function loadTimesheetField(TimesheetMetaDisplayEvent $event): void
    {
        $event->addField(
            (new TimesheetMeta())
                ->setName(RecurrenceUnit::META_RECURRING)
                ->setLabel('recurring_timesheet.recurring')
                ->setType(YesNoType::class)
                ->setIsVisible(true)
        );
    }
}
