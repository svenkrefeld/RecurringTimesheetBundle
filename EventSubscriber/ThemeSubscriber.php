<?php

/*
 * This file is part of the RecurringTimesheetBundle for Kimai.
 * Copyright (C) 2026 Sven Krefeld
 *
 * Licensed under the GNU Affero General Public License v3.0 or later.
 * See the LICENSE file that was distributed with this source code.
 */

namespace KimaiPlugin\RecurringTimesheetBundle\EventSubscriber;

use App\Event\ThemeEvent;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Twig\Environment;

/**
 * Injects the small script that hides the interval row while "recurring" is unchecked.
 */
final class ThemeSubscriber implements EventSubscriberInterface
{
    public function __construct(private readonly Environment $twig)
    {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            ThemeEvent::JAVASCRIPT => ['renderJavascript', 100],
        ];
    }

    public function renderJavascript(ThemeEvent $event): void
    {
        if ($event->getUser() === null) {
            return;
        }

        $event->addContent($this->twig->render('@RecurringTimesheet/theme/javascript.html.twig'));
    }
}
