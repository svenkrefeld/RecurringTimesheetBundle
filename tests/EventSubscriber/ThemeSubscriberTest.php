<?php

/*
 * This file is part of the RecurringTimesheetBundle for Kimai.
 * Copyright (C) 2026 Sven Krefeld
 *
 * Licensed under the GNU Affero General Public License v3.0 or later.
 * See the LICENSE file that was distributed with this source code.
 */

namespace KimaiPlugin\RecurringTimesheetBundle\tests\EventSubscriber;

use App\Entity\User;
use App\Event\ThemeEvent;
use KimaiPlugin\RecurringTimesheetBundle\EventSubscriber\ThemeSubscriber;
use PHPUnit\Framework\TestCase;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;

/**
 * @covers \KimaiPlugin\RecurringTimesheetBundle\EventSubscriber\ThemeSubscriber
 */
class ThemeSubscriberTest extends TestCase
{
    private function createSubscriber(): ThemeSubscriber
    {
        $loader = new FilesystemLoader();
        $loader->addPath(__DIR__ . '/../../Resources/views', 'RecurringTimesheet');

        return new ThemeSubscriber(new Environment($loader, ['strict_variables' => true]));
    }

    public function testAddsScriptForLoggedInUser(): void
    {
        $event = new ThemeEvent(new User());
        $this->createSubscriber()->renderJavascript($event);

        $content = $event->getContent();
        self::assertStringContainsString('<script id="recurring-timesheet-toggle">', $content);
        self::assertStringContainsString('[metaFields][recurring][value]', $content);
        self::assertStringContainsString('_row_metaFields_recurring_interval', $content);
        self::assertStringContainsString('</script>', $content);
    }

    public function testAddsNothingWithoutUser(): void
    {
        $event = new ThemeEvent(null);
        $this->createSubscriber()->renderJavascript($event);

        self::assertSame('', $event->getContent());
    }
}
