<?php

/*
 * This file is part of the RecurringTimesheetBundle for Kimai.
 * Copyright (C) 2026 Sven Krefeld
 *
 * Licensed under the GNU Affero General Public License v3.0 or later.
 * See the LICENSE file that was distributed with this source code.
 */

namespace KimaiPlugin\RecurringTimesheetBundle\Recurrence;

use App\Entity\Timesheet;

final class GenerationResult
{
    /** @var array<int, array{series: string, template: int, user: string, created: int, error: ?string}> */
    private array $rows = [];

    public function add(Timesheet $template, string $series, int $created, ?string $error = null): void
    {
        $this->rows[] = [
            'series' => $series,
            'template' => (int) $template->getId(),
            'user' => $template->getUser()?->getUserIdentifier() ?? '?',
            'created' => $created,
            'error' => $error,
        ];
    }

    /**
     * @return array<int, array{series: string, template: int, user: string, created: int, error: ?string}>
     */
    public function getRows(): array
    {
        return $this->rows;
    }

    public function getCreatedCount(): int
    {
        return array_sum(array_column($this->rows, 'created'));
    }

    public function getErrorCount(): int
    {
        return \count(array_filter($this->rows, static fn (array $row): bool => $row['error'] !== null));
    }

    public function hasErrors(): bool
    {
        return $this->getErrorCount() > 0;
    }
}
