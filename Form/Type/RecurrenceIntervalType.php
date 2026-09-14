<?php

/*
 * This file is part of the RecurringTimesheetBundle for Kimai.
 * Copyright (C) 2026 Sven Krefeld
 *
 * Licensed under the GNU Affero General Public License v3.0 or later.
 * See the LICENSE file that was distributed with this source code.
 */

namespace KimaiPlugin\RecurringTimesheetBundle\Form\Type;

use KimaiPlugin\RecurringTimesheetBundle\Form\DataTransformer\RecurrenceIntervalTransformer;
use KimaiPlugin\RecurringTimesheetBundle\Recurrence\RecurrenceUnit;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Range;

/**
 * One label, two inputs side by side: "Repeat every [ 2 ] [ weeks ]".
 * The model value is the string stored in the meta field, e.g. "2 week".
 *
 * Rendered by Resources/views/form/recurrence.html.twig (block recurrence_interval_widget).
 *
 * @extends AbstractType<string|null>
 */
final class RecurrenceIntervalType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('amount', IntegerType::class, [
                'label' => false,
                'required' => false,
                'attr' => [
                    'min' => RecurrenceUnit::MIN_INTERVAL,
                    'max' => RecurrenceUnit::MAX_INTERVAL,
                    'step' => 1,
                ],
                'constraints' => [
                    new Range(min: RecurrenceUnit::MIN_INTERVAL, max: RecurrenceUnit::MAX_INTERVAL),
                ],
            ])
            ->add('unit', ChoiceType::class, [
                'label' => false,
                'required' => false,
                'placeholder' => false,
                'choices' => RecurrenceUnit::choices(),
            ])
            ->addModelTransformer(new RecurrenceIntervalTransformer());
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'compound' => true,
            'label' => 'recurring_timesheet.interval',
            'error_bubbling' => false,
        ]);
    }

    public function getBlockPrefix(): string
    {
        return 'recurrence_interval';
    }
}
