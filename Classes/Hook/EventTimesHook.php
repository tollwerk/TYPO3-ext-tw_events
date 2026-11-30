<?php

/**
 * Stores when events start and are over, once DataHandler has saved them
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwEvents
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-events
 */

declare(strict_types=1);

namespace Tollwerk\TwEvents\Hook;

use Doctrine\DBAL\Exception as DBALException;
use Tollwerk\TwEvents\Domain\EventTimes;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\DataHandling\DataHandler;

/**
 * Stores when events start and are over, once DataHandler has saved them
 *
 * New events, changed ones, copies and translations all pass here, and so do their named points in time, which
 * DataHandler saves after their event, copies with it and deletes on their own. Once all records are saved, each event
 * they touch stores its points in time again, with its translations.
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwEvents
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-events
 */
final readonly class EventTimesHook
{
    /**
     * Table of the events
     *
     * @var string
     */
    private const string EVENTS = 'tx_twevents_event';

    /**
     * Table of the named points in time
     *
     * @var string
     */
    private const string MILESTONES = 'tx_twevents_milestone';

    /**
     * Constructor
     *
     * @param EventTimes     $eventTimes     Points in time of events
     * @param ConnectionPool $connectionPool Database
     */
    public function __construct(private EventTimes $eventTimes, private ConnectionPool $connectionPool) {}

    /**
     * Store the points in time of the events that DataHandler saved, or whose named points in time it saved
     *
     * @param DataHandler $dataHandler DataHandler
     *
     * @return void
     *
     * @throws DBALException If an event cannot be read or written
     */
    public function processDatamap_afterAllOperations(DataHandler $dataHandler): void
    {
        $events = $this->uids($dataHandler, array_keys($dataHandler->datamap[self::EVENTS] ?? []));
        $milestones = $this->uids($dataHandler, array_keys($dataHandler->datamap[self::MILESTONES] ?? []));
        $this->update([...$events, ...$this->eventsOf($milestones)]);
    }

    /**
     * Store the points in time of the events that DataHandler copied, deleted or restored, or whose named points in
     * time it did
     *
     * @param DataHandler $dataHandler DataHandler
     *
     * @return void
     *
     * @throws DBALException If an event cannot be read or written
     */
    public function processCmdmap_afterFinish(DataHandler $dataHandler): void
    {
        $events = [
            ...$this->ids($dataHandler->cmdmap, self::EVENTS, true),
            ...$this->ids($dataHandler->copyMappingArray_merged, self::EVENTS, false),
        ];
        $milestones = [
            ...$this->ids($dataHandler->cmdmap, self::MILESTONES, true),
            ...$this->ids($dataHandler->copyMappingArray_merged, self::MILESTONES, false),
        ];
        $milestones = $this->eventsOf($this->uids($dataHandler, $milestones));
        $this->update([...$this->uids($dataHandler, $events), ...$milestones]);
    }

    /**
     * Store the points in time of events, with their translations
     *
     * @param list<integer> $events Uids of events, in any language
     *
     * @return void
     *
     * @throws DBALException If an event cannot be read or written
     */
    private function update(array $events): void
    {
        $events = array_values(array_unique(array_filter($events, static fn(int $uid): bool => $uid > 0)));
        if ($events === []) {
            return;
        }

        $query = $this->connectionPool->getQueryBuilderForTable(self::EVENTS);
        $query->getRestrictions()->removeAll();
        $rows = $query->select('uid', 'l10n_parent')->from(self::EVENTS)
            ->where($query->expr()->in('uid', $query->createNamedParameter($events, Connection::PARAM_INT_ARRAY)))
            ->executeQuery()
            ->fetchAllAssociative();
        $defaults = [];
        foreach ($rows as $row) {
            $parent = $this->int($row['l10n_parent'] ?? null);
            $defaults[] = $parent > 0 ? $parent : $this->int($row['uid'] ?? null);
        }

        foreach (array_unique($defaults) as $event) {
            $this->eventTimes->updateWithTranslations($event);
        }
    }

    /**
     * Events of named points in time, also of deleted ones
     *
     * @param list<integer> $milestones Uids of the points in time
     *
     * @return list<integer> Uids of their events
     *
     * @throws DBALException If they cannot be read
     */
    private function eventsOf(array $milestones): array
    {
        if ($milestones === []) {
            return [];
        }

        $query = $this->connectionPool->getQueryBuilderForTable(self::MILESTONES);
        $query->getRestrictions()->removeAll();
        $events = $query->select('event')->from(self::MILESTONES)
            ->where($query->expr()->in('uid', $query->createNamedParameter($milestones, Connection::PARAM_INT_ARRAY)))
            ->executeQuery()
            ->fetchFirstColumn();

        return array_map($this->int(...), $events);
    }

    /**
     * Uids or placeholders of the records of a table in a map of DataHandler
     *
     * @param mixed   $map   Map by table
     * @param string  $table Table
     * @param boolean $keys  Whether the keys or the values of the map of the table hold them
     *
     * @return list<integer|string> Uids or placeholders
     */
    private function ids(mixed $map, string $table, bool $keys): array
    {
        $records = \is_array($map) ? ($map[$table] ?? null) : null;
        if (!\is_array($records)) {
            return [];
        }

        $ids = $keys ? array_keys($records) : array_values($records);

        return array_values(array_filter($ids, static fn(mixed $id): bool => \is_int($id) || \is_string($id)));
    }

    /**
     * Uids of records, with the placeholders of new records replaced
     *
     * @param DataHandler           $dataHandler DataHandler
     * @param array<integer|string> $ids         Uids or placeholders
     *
     * @return list<integer> Uids
     */
    private function uids(DataHandler $dataHandler, array $ids): array
    {
        $uids = [];
        foreach ($ids as $id) {
            $uid = $this->int(is_numeric($id) ? $id : ($dataHandler->substNEWwithIDs[$id] ?? 0));
            if ($uid <= 0) {
                continue;
            }

            $uids[] = $uid;
        }

        return $uids;
    }

    /**
     * A stored number
     *
     * @param mixed $value Value
     *
     * @return integer
     */
    private function int(mixed $value): int
    {
        return is_numeric($value) ? (int) $value : 0;
    }
}
