<?php

/*
 * This file is part of the RecurringTimesheetBundle for Kimai.
 * Copyright (C) 2026 Sven Krefeld
 *
 * Licensed under the GNU Affero General Public License v3.0 or later.
 * See the LICENSE file that was distributed with this source code.
 */

namespace KimaiPlugin\RecurringTimesheetBundle\tests\Security;

use App\Entity\User;
use KimaiPlugin\RecurringTimesheetBundle\Security\RunAsUser;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;

/**
 * @covers \KimaiPlugin\RecurringTimesheetBundle\Security\RunAsUser
 */
class RunAsUserTest extends TestCase
{
    private function createUser(string $name): User
    {
        $user = new User();
        $user->setUserIdentifier($name);
        $user->setRoles([User::ROLE_SUPER_ADMIN]);

        return $user;
    }

    public function testRunsCallbackAsUserWithoutPreviousToken(): void
    {
        $storage = new TokenStorage();
        $user = $this->createUser('cron-owner');

        $result = (new RunAsUser($storage))->run($user, function () use ($storage, $user): string {
            $token = $storage->getToken();
            self::assertInstanceOf(UsernamePasswordToken::class, $token);
            self::assertSame($user, $token->getUser());
            self::assertSame(RunAsUser::FIREWALL, $token->getFirewallName());
            self::assertContains(User::ROLE_SUPER_ADMIN, $token->getRoleNames());

            return 'done';
        });

        self::assertSame('done', $result);
        self::assertNull($storage->getToken(), 'the cron context must not keep a logged-in user');
    }

    public function testRestoresPreviousToken(): void
    {
        $storage = new TokenStorage();
        $previous = new UsernamePasswordToken($this->createUser('browser'), 'secured_area', []);
        $storage->setToken($previous);

        (new RunAsUser($storage))->run($this->createUser('cron-owner'), function () use ($storage, $previous): void {
            self::assertNotSame($previous, $storage->getToken());
        });

        self::assertSame($previous, $storage->getToken());
    }

    public function testRestoresPreviousTokenOnException(): void
    {
        $storage = new TokenStorage();

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('save failed');

        try {
            (new RunAsUser($storage))->run($this->createUser('cron-owner'), function (): void {
                throw new \RuntimeException('save failed');
            });
        } finally {
            self::assertNull($storage->getToken());
        }
    }
}
