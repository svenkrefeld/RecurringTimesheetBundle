<?php

/*
 * This file is part of the RecurringTimesheetBundle for Kimai.
 * Copyright (C) 2026 Sven Krefeld
 *
 * Licensed under the GNU Affero General Public License v3.0 or later.
 * See the LICENSE file that was distributed with this source code.
 */

namespace KimaiPlugin\RecurringTimesheetBundle\tests\Integration;

use App\Kernel;
use KimaiPlugin\RecurringTimesheetBundle\RecurringTimesheetBundle;

/**
 * The Kimai kernel does not load plugins in the "test" environment, so the integration tests boot this kernel instead.
 * It is configured via KERNEL_CLASS in phpunit.integration.xml.dist.
 */
final class TestKernel extends Kernel
{
    public function getProjectDir(): string
    {
        // Symfony derives the project dir from the kernel class location, which would be the plugin directory
        return \dirname(__DIR__, 5);
    }

    public function registerBundles(): iterable
    {
        yield from parent::registerBundles();
        yield new RecurringTimesheetBundle();
    }
}
