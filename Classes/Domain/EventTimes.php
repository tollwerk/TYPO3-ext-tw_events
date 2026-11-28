<?php

/**
 * Start and end of events as points in time, for lists in any time zone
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

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\Exception as DBALException;
use Exception;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;

/**
 * Start and end of events as points in time, for lists in any time zone
 *
 * The columns start and end hold the wall-clock times of an event in its time zone. Lists compare and sort events in
 * different zones, so each event also stores when it starts and when it is over, as Unix timestamps: start_at and
 * over_at. An event without an end is over at the midnight after its start, in its zone. An event without a start
 * sorts after all others, and one without start and end is never over.
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwEvents
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-events
 */
final readonly class EventTimes
{
    /**
     * Start of an event without a start, so that it sorts after all others: the last second of the year 9999
     *
     * @var integer
     */
    public const int NO_START = 253402300799;

    /**
     * End of an event that is never over
     *
     * @var integer
     */
    public const int NEVER_OVER = 0;

    /**
     * Table of the events
     *
     * @var string
     */
    private const string TABLE = 'tx_twevents_event';

    /**
     * Constructor
     *
     * @param ConnectionPool $connectionPool Database
     */
    public function __construct(private ConnectionPool $connectionPool) {}

    /**
     * When an event is over: at its end, or without one at the midnight after its start
     *
     * @param DateTimeImmutable|null $start Start in the time zone of the event
     * @param DateTimeImmutable|null $end   End in the time zone of the event
     *
     * @return DateTimeImmutable|null Time, or NULL if the event has neither
     */
    public static function over(?DateTimeImmutable $start, ?DateTimeImmutable $end): ?DateTimeImmutable
    {
        return $end ?? $start?->modify('tomorrow');
    }

    /**
     * Store the points in time of an event, from its stored start, end and time zone
     *
     * @param integer $uid Uid of the event
     *
     * @return boolean Whether they changed
     *
     * @throws DBALException If the event cannot be read or written
     */
    public function update(int $uid): bool
    {
        $query = $this->connectionPool->getQueryBuilderForTable(self::TABLE);
        $query->getRestrictions()->removeAll();
        $row = $query->select('start', 'end', 'timezone', 'start_at', 'over_at')->from(self::TABLE)
            ->where($query->expr()->eq('uid', $query->createNamedParameter($uid, Connection::PARAM_INT)))
            ->executeQuery()
            ->fetchAssociative();
        if (!\is_array($row)) {
            return false;
        }

        if ($this->isCurrent($row)) {
            return false;
        }

        $connection = $this->connectionPool->getConnectionForTable(self::TABLE);
        $connection->update(self::TABLE, $this->of($row), ['uid' => $uid]);

        return true;
    }

    /**
     * Whether a stored event holds the points in time that its start, end and time zone give
     *
     * @param array<string, mixed> $row Stored event with start, end, time zone, start_at and over_at
     *
     * @return boolean
     */
    public function isCurrent(array $row): bool
    {
        $stored = $this->int($row['start_at'] ?? null);
        $over = $this->int($row['over_at'] ?? null);

        return $this->of($row) === ['start_at' => $stored, 'over_at' => $over];
    }

    /**
     * Points in time of a stored event
     *
     * @param array<string, mixed> $row Event with start, end and time zone as the database holds them
     *
     * @return array{start_at: integer, over_at: integer}
     */
    public function of(array $row): array
    {
        $zone = LocalTime::zone(\is_string($row['timezone'] ?? null) ? $row['timezone'] : '');
        $start = $this->time($row['start'] ?? null, $zone);
        $over = self::over($start, $this->time($row['end'] ?? null, $zone));

        return [
            'start_at' => $start?->getTimestamp() ?? self::NO_START,
            'over_at' => $over?->getTimestamp() ?? self::NEVER_OVER,
        ];
    }

    /**
     * A stored wall-clock time in a time zone
     *
     * @param mixed        $value Stored time, such as "2026-12-03 19:00:00"
     * @param DateTimeZone $zone  Time zone of the event
     *
     * @return DateTimeImmutable|null Time, or NULL without one
     */
    private function time(mixed $value, DateTimeZone $zone): ?DateTimeImmutable
    {
        if (!\is_string($value) || $value === '' || str_starts_with($value, '0000-00-00')) {
            return null;
        }

        try {
            return new DateTimeImmutable($value, $zone);
        } catch (Exception) {
            return null;
        }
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
