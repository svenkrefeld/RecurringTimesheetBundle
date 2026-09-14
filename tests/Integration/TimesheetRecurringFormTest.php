<?php

/*
 * This file is part of the RecurringTimesheetBundle for Kimai.
 * Copyright (C) 2026 Sven Krefeld
 *
 * Licensed under the GNU Affero General Public License v3.0 or later.
 * See the LICENSE file that was distributed with this source code.
 */

namespace KimaiPlugin\RecurringTimesheetBundle\tests\Integration;

use App\Entity\Timesheet;
use App\Tests\Controller\AbstractControllerBaseTestCase;
use KimaiPlugin\RecurringTimesheetBundle\Recurrence\RecurrenceSettings;
use KimaiPlugin\RecurringTimesheetBundle\Recurrence\RecurrenceUnit;
use KimaiPlugin\RecurringTimesheetBundle\Recurrence\RecurringTimesheetGenerator;
use KimaiPlugin\RecurringTimesheetBundle\Repository\RecurringTimesheetRepository;
use PHPUnit\Framework\Attributes\Group;

/**
 * Full stack test: form rendering, form submission, series assignment and generation via the real kernel.
 *
 * Run from the Kimai root (needs the test database):
 * vendor/bin/phpunit -c var/plugins/RecurringTimesheetBundle/phpunit.integration.xml.dist
 */
#[Group('integration')]
class TimesheetRecurringFormTest extends AbstractControllerBaseTestCase
{
    public function testCreateFormShowsRecurrenceFieldsWithDefaults(): void
    {
        $client = $this->getClientForAuthenticatedUser();
        $this->request($client, '/timesheet/create');
        self::assertTrue($client->getResponse()->isSuccessful());

        $form = $client->getCrawler()->filter('form[name=timesheet_edit_form]')->form();
        self::assertTrue($form->has('timesheet_edit_form[metaFields][recurring][value]'));
        self::assertTrue($form->has('timesheet_edit_form[metaFields][recurring_interval][value][amount]'));
        self::assertTrue($form->has('timesheet_edit_form[metaFields][recurring_interval][value][unit]'));
        self::assertTrue($form->has('timesheet_edit_form[metaFields][recurring_series][value]'));

        $values = $form->getValues();
        // unchecked checkboxes are not part of the submitted values
        self::assertArrayNotHasKey('timesheet_edit_form[metaFields][recurring][value]', $values);
        self::assertSame('1', $values['timesheet_edit_form[metaFields][recurring_interval][value][amount]'] ?? null);
        self::assertSame('week', $values['timesheet_edit_form[metaFields][recurring_interval][value][unit]'] ?? null);
        self::assertSame('', $values['timesheet_edit_form[metaFields][recurring_series][value]'] ?? null);

        $html = $client->getResponse()->getContent();
        self::assertIsString($html);
        self::assertStringContainsString('name="timesheet_edit_form[metaFields][recurring_series][value]"', $html);
        self::assertStringContainsString('type="hidden"', $html);

        // one label for both inputs, rendered side by side
        self::assertSame(1, substr_count($html, 'Repeat every'));
        $crawler = $client->getCrawler();
        $row = $crawler->filter('#timesheet_edit_form_metaFields_recurring_interval_value .row .col-6');
        self::assertCount(2, $row);
        self::assertCount(1, $row->eq(0)->filter('input#timesheet_edit_form_metaFields_recurring_interval_value_amount'));
        self::assertCount(1, $row->eq(1)->filter('select#timesheet_edit_form_metaFields_recurring_interval_value_unit'));
        self::assertCount(1, $crawler->filter('legend:contains("Repeat every")'));

        // the toggle script is part of every page
        self::assertCount(1, $crawler->filter('script#recurring-timesheet-toggle'));
    }

    public function testCreateRecurringTimesheetAssignsSeriesAndGeneratorCreatesDueEntries(): void
    {
        $client = $this->getClientForAuthenticatedUser();
        $this->request($client, '/timesheet/create');
        self::assertTrue($client->getResponse()->isSuccessful());

        $begin = new \DateTime('-3 days');
        $form = $client->getCrawler()->filter('form[name=timesheet_edit_form]')->form();
        $client->submit($form, [
            'timesheet_edit_form' => [
                'description' => 'Recurring standup',
                'begin_date' => $begin->format('m/d/Y'),
                'begin_time' => '09:00 AM',
                'end_time' => '09:30 AM',
                'project' => 1,
                'activity' => 1,
                'metaFields' => [
                    'recurring' => ['value' => '1'],
                    'recurring_interval' => ['value' => ['amount' => '2', 'unit' => 'day']],
                ],
            ]
        ]);

        $this->assertIsRedirect($client, $this->createUrl('/timesheet/'));
        $client->followRedirect();
        $this->assertHasFlashSuccess($client);

        $em = $this->getEntityManager();
        /** @var Timesheet $timesheet */
        $timesheet = $em->getRepository(Timesheet::class)->findOneBy(['description' => 'Recurring standup']);
        self::assertNotNull($timesheet);

        $settings = RecurrenceSettings::fromTimesheet($timesheet);
        self::assertTrue($settings->isRecurring());
        self::assertSame(2, $settings->getInterval());
        self::assertSame(RecurrenceUnit::DAY, $settings->getUnit());
        self::assertNotNull($settings->getSeries());
        self::assertTrue($settings->isActive());
        $series = $settings->getSeries();

        // 3 days ago + 2 days = yesterday (due), + 2 days = tomorrow (not due)
        /** @var RecurringTimesheetGenerator $generator */
        $generator = self::getContainer()->get(RecurringTimesheetGenerator::class);
        $result = $generator->generate();
        self::assertFalse($result->hasErrors(), print_r($result->getRows(), true));
        self::assertSame(1, $result->getCreatedCount());

        /** @var RecurringTimesheetRepository $repository */
        $repository = self::getContainer()->get(RecurringTimesheetRepository::class);
        $entries = $repository->findSeries($series);
        self::assertCount(2, $entries);
        [$first, $second] = $entries;

        self::assertSame($timesheet->getId(), $first->getId());
        self::assertNotNull($second->getId());
        self::assertSame('Recurring standup', $second->getDescription());
        self::assertSame($first->getProject()?->getId(), $second->getProject()?->getId());
        self::assertSame($first->getActivity()?->getId(), $second->getActivity()?->getId());
        self::assertSame($first->getUser()?->getId(), $second->getUser()?->getId());
        self::assertSame(1800, $second->getDuration());
        self::assertFalse($second->isExported());

        $firstBegin = $first->getBegin();
        self::assertNotNull($firstBegin);
        $expectedBegin = \DateTimeImmutable::createFromInterface($firstBegin)->modify('+2 days');
        self::assertSame($expectedBegin->format('Y-m-d H:i'), $second->getBegin()?->format('Y-m-d H:i'));
        self::assertSame($series, RecurrenceSettings::fromTimesheet($second)->getSeries());
        self::assertTrue(RecurrenceSettings::fromTimesheet($second)->isRecurring());

        // second run: nothing is due anymore
        $result = $generator->generate();
        self::assertSame(0, $result->getCreatedCount());
        self::assertFalse($result->hasErrors());

        // only the latest entry is used as template
        self::assertCount(1, $repository->findActiveTemplates());
        self::assertSame($second->getId(), $repository->findActiveTemplates()[0]->getId());
    }

    public function testRunningTimesheetCannotBeRecurring(): void
    {
        $client = $this->getClientForAuthenticatedUser();

        $this->assertHasValidationError(
            $client,
            '/timesheet/create',
            'form[name=timesheet_edit_form]',
            [
                'timesheet_edit_form' => [
                    'description' => 'Still running',
                    'end_time' => null,
                    'project' => 1,
                    'activity' => 1,
                    'metaFields' => [
                        'recurring' => ['value' => '1'],
                        'recurring_interval' => ['value' => ['amount' => '1', 'unit' => 'day']],
                    ],
                ]
            ],
            ['#timesheet_edit_form_end_time']
        );
    }
}
