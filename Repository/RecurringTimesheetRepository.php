<?php

/*
 * This file is part of the RecurringTimesheetBundle for Kimai.
 * Copyright (C) 2026 Sven Krefeld
 *
 * Licensed under the GNU Affero General Public License v3.0 or later.
 * See the LICENSE file that was distributed with this source code.
 */

namespace KimaiPlugin\RecurringTimesheetBundle\Repository;

use App\Entity\Timesheet;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Mapping\ClassMetadata;
use KimaiPlugin\RecurringTimesheetBundle\Recurrence\RecurrenceUnit;

final class RecurringTimesheetRepository
{
    public function __construct(private readonly EntityManagerInterface $entityManager)
    {
    }

    /**
     * Returns the latest timesheet (by begin, then id) of every series whose latest entry is still marked as recurring.
     * Only stopped entries qualify as templates.
     *
     * @return Timesheet[]
     */
    public function findActiveTemplates(): array
    {
        $dql = <<<DQL
            SELECT t
            FROM App\Entity\Timesheet t
            JOIN t.meta s WITH s.name = :seriesName
            JOIN t.meta r WITH r.name = :recurringName AND r.value = :yes
            WHERE s.value IS NOT NULL AND s.value <> ''
              AND t.end IS NOT NULL
              AND NOT EXISTS (
                SELECT t2.id
                FROM App\Entity\Timesheet t2
                JOIN t2.meta s2 WITH s2.name = :seriesName
                WHERE s2.value = s.value
                  AND (t2.begin > t.begin OR (t2.begin = t.begin AND t2.id > t.id))
              )
            ORDER BY t.begin ASC, t.id ASC
            DQL;

        $query = $this->entityManager->createQuery($dql)
            ->setParameter('seriesName', RecurrenceUnit::META_SERIES)
            ->setParameter('recurringName', RecurrenceUnit::META_RECURRING)
            ->setParameter('yes', '1');

        $query->setFetchMode(Timesheet::class, 'meta', ClassMetadata::FETCH_EAGER);
        $query->setFetchMode(Timesheet::class, 'user', ClassMetadata::FETCH_EAGER);

        /** @var Timesheet[] $result */
        $result = $query->getResult();

        return $result;
    }

    /**
     * @return Timesheet[] all entries of one series, oldest first
     */
    public function findSeries(string $series): array
    {
        $qb = $this->entityManager->createQueryBuilder();
        $qb->select('t')
            ->from(Timesheet::class, 't')
            ->join('t.meta', 's', 'WITH', 's.name = :name AND s.value = :series')
            ->setParameter('name', RecurrenceUnit::META_SERIES)
            ->setParameter('series', $series)
            ->orderBy('t.begin', 'ASC')
            ->addOrderBy('t.id', 'ASC');

        /** @var Timesheet[] $result */
        $result = $qb->getQuery()->getResult();

        return $result;
    }
}
