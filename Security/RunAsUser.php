<?php

/*
 * This file is part of the RecurringTimesheetBundle for Kimai.
 * Copyright (C) 2026 Sven Krefeld
 *
 * Licensed under the GNU Affero General Public License v3.0 or later.
 * See the LICENSE file that was distributed with this source code.
 */

namespace KimaiPlugin\RecurringTimesheetBundle\Security;

use App\Entity\User;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;

/**
 * Executes code as the given user.
 *
 * The cron job runs without a logged-in user, so Kimai would deny every permission check
 * (e.g. in TimesheetService::saveTimesheet()). Running as the owner of a series means the
 * regular permission checks apply: only entries the owner may create are created.
 */
final class RunAsUser
{
    /**
     * Same firewall name Kimai uses for interactive logins (App\User\LoginManager).
     */
    public const FIREWALL = 'secured_area';

    public function __construct(private readonly TokenStorageInterface $tokenStorage)
    {
    }

    /**
     * @template T
     * @param callable(): T $callback
     * @return T
     */
    public function run(User $user, callable $callback): mixed
    {
        $previous = $this->tokenStorage->getToken();
        $this->tokenStorage->setToken(new UsernamePasswordToken($user, self::FIREWALL, $user->getRoles()));

        try {
            return $callback();
        } finally {
            $this->tokenStorage->setToken($previous);
        }
    }
}
