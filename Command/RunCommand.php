<?php

/*
 * This file is part of the RecurringTimesheetBundle for Kimai.
 * Copyright (C) 2026 Sven Krefeld
 *
 * Licensed under the GNU Affero General Public License v3.0 or later.
 * See the LICENSE file that was distributed with this source code.
 */

namespace KimaiPlugin\RecurringTimesheetBundle\Command;

use KimaiPlugin\RecurringTimesheetBundle\Recurrence\RecurringTimesheetGenerator;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'kimai:recurring-timesheet:run', description: 'Creates all due timesheets of recurring series (run daily via cron)')]
final class RunCommand extends Command
{
    public function __construct(private readonly RecurringTimesheetGenerator $generator)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Only report what would be created, do not write anything')
            ->addOption('date', null, InputOption::VALUE_REQUIRED, 'Pretend today is the given date (YYYY-MM-DD), useful for testing')
            ->setHelp(<<<'HELP'
                Finds the latest entry of every recurring series and creates the follow-up entries that are due today or earlier.
                Every created entry is a copy of the latest entry of its series, shifted by the configured interval.

                Register it as a daily cron job, e.g.:

                    5 0 * * * /usr/bin/php /var/www/kimai/bin/console kimai:recurring-timesheet:run --no-interaction
                HELP);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $dryRun = (bool) $input->getOption('dry-run');

        $now = null;
        $date = $input->getOption('date');
        if (\is_string($date) && $date !== '') {
            $now = \DateTimeImmutable::createFromFormat('!Y-m-d', $date);
            if ($now === false) {
                $io->error(\sprintf('Invalid date "%s", expected format YYYY-MM-DD', $date));

                return Command::INVALID;
            }
            $now = $now->setTime(23, 59, 59);
        }

        $result = $this->generator->generate($now, $dryRun);

        if (!$output->isQuiet()) {
            if ($dryRun) {
                $io->note('Dry run: nothing was saved.');
            }

            if ($output->isVerbose() && \count($result->getRows()) > 0) {
                $io->table(
                    ['Series', 'Template ID', 'User', 'Created', 'Error'],
                    array_map(static fn (array $row): array => [
                        $row['series'],
                        $row['template'],
                        $row['user'],
                        $row['created'],
                        $row['error'] ?? '',
                    ], $result->getRows())
                );
            }

            $summary = \sprintf(
                'Processed %d recurring series, created %d timesheet(s), %d failed.',
                \count($result->getRows()),
                $result->getCreatedCount(),
                $result->getErrorCount()
            );

            if ($result->hasErrors()) {
                $io->warning($summary);
                foreach ($result->getRows() as $row) {
                    if ($row['error'] !== null) {
                        $io->text(\sprintf(' - series %s (template #%d, %s): %s', $row['series'], $row['template'], $row['user'], $row['error']));
                    }
                }
            } else {
                $io->success($summary);
            }
        }

        return $result->hasErrors() ? Command::FAILURE : Command::SUCCESS;
    }
}
