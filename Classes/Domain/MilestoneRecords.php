<?php

/**
 * Named points in time of events, from their records and their calls
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwEvents
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-events
 */

declare(strict_types=1);

namespace Tollwerk\TwEvents\Domain;

use Doctrine\DBAL\Exception as DBALException;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\Query\Restriction\DeletedRestriction;

/**
 * Named points in time of events, from their records and their calls
 *
 * Editors keep points in time as records at their event. The period of a call is the point in time of its kind, the
 * Call for Proposals or the Call for Workshops, so it is not kept twice: once an event has an active call of a kind,
 * records of that kind no longer count. A call without a period gives a point in time without start and end.
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwEvents
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-events
 */
final readonly class MilestoneRecords
{
    /**
     * Constructor
     *
     * @param ConnectionPool $connectionPool Database
     */
    public function __construct(private ConnectionPool $connectionPool) {}

    /**
     * Points in time of events in the default language, ordered by start
     *
     * @param list<integer> $events Uids of the events
     *
     * @return list<array{uid: integer, event: integer, kind: string, title: string, start: string, end: string}>
     *         Points in time with the stored wall-clock times of start and end, or empty strings without them
     *
     * @throws DBALException If they cannot be read
     */
    public function of(array $events): array
    {
        if ($events === []) {
            return [];
        }

        $calls = $this->calls($events);
        $called = array_map(static fn(array $call): string => $call['event'] . ':' . $call['kind'], $calls);
        $records = array_filter(
            $this->records($events),
            static fn(array $record): bool => !\in_array($record['event'] . ':' . $record['kind'], $called, true),
        );
        $milestones = [...$calls, ...$records];
        usort($milestones, static fn(array $one, array $other): int => [$one['start'], $one['uid']]
            <=> [$other['start'], $other['uid']]);

        return $milestones;
    }

    /**
     * Calls of events, as the points in time of their kinds
     *
     * @param list<integer> $events Uids of the events
     *
     * @return list<array{uid: integer, event: integer, kind: string, title: string, start: string, end: string}>
     *
     * @throws DBALException If they cannot be read
     */
    private function calls(array $events): array
    {
        $query = $this->connectionPool->getQueryBuilderForTable('tx_twevents_call');
        $query->getRestrictions()->removeAll()->add(new DeletedRestriction());
        $events = $query->createNamedParameter($events, Connection::PARAM_INT_ARRAY);
        $rows = $query->select('calls.uid', 'calls.event', 'templates.kind', 'calls.start', 'calls.end')
            ->from('tx_twevents_call', 'calls')
            ->join('calls', 'tx_twevents_call_template', 'templates', 'templates.uid = calls.template')
            ->where(
                $query->expr()->in('calls.event', $events),
                $query->expr()->eq('calls.active', $query->createNamedParameter(1, Connection::PARAM_INT)),
            )
            ->executeQuery()
            ->fetchAllAssociative();

        return array_map(static function (array $row): array {
            $kind = CallKind::tryFrom(self::text($row['kind'] ?? null)) ?? CallKind::Talk;

            return [...self::row($row), 'kind' => $kind->milestone()->value];
        }, $rows);
    }

    /**
     * Records of points in time of events in the default language
     *
     * @param list<integer> $events Uids of the events
     *
     * @return list<array{uid: integer, event: integer, kind: string, title: string, start: string, end: string}>
     *
     * @throws DBALException If they cannot be read
     */
    private function records(array $events): array
    {
        $query = $this->connectionPool->getQueryBuilderForTable('tx_twevents_milestone');
        $query->getRestrictions()->removeAll()->add(new DeletedRestriction());
        $rows = $query->select('uid', 'event', 'kind', 'title', 'start', 'end')->from('tx_twevents_milestone')
            ->where(
                $query->expr()->in('event', $query->createNamedParameter($events, Connection::PARAM_INT_ARRAY)),
                $query->expr()->eq('sys_language_uid', $query->createNamedParameter(0, Connection::PARAM_INT)),
            )
            ->executeQuery()
            ->fetchAllAssociative();

        return array_map(self::row(...), $rows);
    }

    /**
     * A point in time from a database row
     *
     * @param array<string, mixed> $row Row
     *
     * @return array{uid: integer, event: integer, kind: string, title: string, start: string, end: string}
     */
    private static function row(array $row): array
    {
        return [
            'uid' => is_numeric($row['uid'] ?? null) ? (int) $row['uid'] : 0,
            'event' => is_numeric($row['event'] ?? null) ? (int) $row['event'] : 0,
            'kind' => self::text($row['kind'] ?? null),
            'title' => self::text($row['title'] ?? null),
            'start' => self::text($row['start'] ?? null),
            'end' => self::text($row['end'] ?? null),
        ];
    }

    /**
     * A stored text
     *
     * @param mixed $value Value
     *
     * @return string Text, or an empty string without one
     */
    private static function text(mixed $value): string
    {
        return \is_string($value) ? $value : '';
    }
}
