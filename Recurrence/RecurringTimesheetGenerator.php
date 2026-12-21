<?php

/*
 * This file is part of the RecurringTimesheetBundle for Kimai.
 * Copyright (C) 2026 Sven Krefeld
 *
 * Licensed under the GNU Affero General Public License v3.0 or later.
 * See the LICENSE file that was distributed with this source code.
 */

namespace KimaiPlugin\RecurringTimesheetBundle\Recurrence;

use App\Timesheet\TimesheetService;
use App\Validator\Constraints\TimesheetFutureTimes;
use App\Validator\ValidationFailedException;
use KimaiPlugin\RecurringTimesheetBundle\Repository\RecurringTimesheetRepository;
use KimaiPlugin\RecurringTimesheetBundle\Security\RunAsUser;
use Psr\Log\LoggerInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

/**
 * Creates the due occurrences of every active series.
 *
 * The template for each new entry is always the latest entry of the series, so any change made
 * to the latest booking (description, duration, project, interval ...) carries over to the next one.
 *
 * Entries are created as the owner of the series, so Kimai's permission checks apply as if the
 * owner created them (the cron job itself has no logged-in user).
 */
final class RecurringTimesheetGenerator
{
    /**
     * Safety net against runaway loops (e.g. daily series that was not executed for years).
     */
    public const MAX_OCCURRENCES_PER_RUN = 100;

    public function __construct(
        private readonly RecurringTimesheetRepository $repository,
        private readonly TimesheetService $timesheetService,
        private readonly NextOccurrenceFactory $factory,
        private readonly LoggerInterface $logger,
        private readonly RunAsUser $runAsUser,
        private readonly AuthorizationCheckerInterface $auth,
    ) {
    }

    /**
     * @param \DateTimeImmutable|null $now the reference "today" (defaults to the current time), evaluated in each users timezone
     */
    public function generate(?\DateTimeImmutable $now = null, bool $dryRun = false): GenerationResult
    {
        $now ??= new \DateTimeImmutable('now');
        $result = new GenerationResult();

        // the daily cron usually runs before the bookings of the day happen, so "future" entries for today are fine
        $this->timesheetService->setIgnoreValidationCodes([
            TimesheetFutureTimes::BEGIN_IN_FUTURE_ERROR,
            TimesheetFutureTimes::END_IN_FUTURE_ERROR,
        ]);

        foreach ($this->repository->findActiveTemplates() as $template) {
            $settings = RecurrenceSettings::fromTimesheet($template);
            $series = $settings->getSeries() ?? '?';

            if (!$settings->isActive()) {
                $result->add($template, $series, 0, 'Incomplete recurrence settings');
                continue;
            }

            $user = $template->getUser();
            if ($user === null || !$user->isEnabled()) {
                $result->add($template, $series, 0, 'User is disabled');
                continue;
            }

            $created = 0;
            $error = null;
            $current = $template;

            try {
                $userNow = $now->setTimezone(new \DateTimeZone($user->getTimezone()));

                $this->runAsUser->run($user, function () use ($settings, $userNow, $dryRun, &$created, &$current): void {
                    while ($created < self::MAX_OCCURRENCES_PER_RUN) {
                        $next = $this->factory->create($current, $settings, $userNow);
                        if ($next === null) {
                            break;
                        }

                        if ($dryRun) {
                            // same permission check as TimesheetService::saveTimesheet(), so a dry run reveals it
                            if (!$this->auth->isGranted('create', $next)) {
                                throw new \RuntimeException('You are not allowed to create this timesheet record');
                            }
                        } else {
                            $this->timesheetService->saveTimesheet($next);
                        }

                        $created++;
                        $current = $next;
                    }
                });
            } catch (ValidationFailedException $ex) {
                $error = $this->formatValidationErrors($ex);
            } catch (\Throwable $ex) {
                $error = $ex->getMessage();
            }

            if ($error !== null) {
                $this->logger->error('Recurring timesheet series {series} failed: {error}', ['series' => $series, 'error' => $error]);
            }

            $result->add($template, $series, $created, $error);
        }

        $this->timesheetService->setIgnoreValidationCodes([]);

        return $result;
    }

    private function formatValidationErrors(ValidationFailedException $ex): string
    {
        $messages = [];
        foreach ($ex->getViolations() as $violation) {
            $messages[] = \sprintf('%s: %s', $violation->getPropertyPath(), $violation->getMessage());
        }

        return implode('; ', array_unique($messages)) ?: $ex->getMessage();
    }
}
