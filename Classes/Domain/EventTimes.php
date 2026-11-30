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
use Tollwerk\TwEvents\Database\EventAnnouncementRestriction;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\Query\Restriction\DeletedRestriction;

/**
 * Start and end of events as points in time, for lists in any time zone
 *
 * The columns start and end hold the wall-clock times of an event in its time zone. Lists compare and sort events in
 * different zones, so each event also stores when it starts and when it is over, as Unix timestamps: start_at and
 * over_at. An event without an end is over at the midnight after its start, in its zone. An event without a start
 * sorts after all others, and one without start and end is never over.
 *
 * From its named points in time, an event also stores when it is announced (announce_at) and when its ticket sales
 * start and end (sales_start_at, sales_end_at), or 0 without them. The earliest point in time of a kind counts, and
 * translations take those of the event in the default language.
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
     * A point in time from the named points in time that the event does not have
     *
     * @var integer
     */
    public const int NOT_SET = 0;

    /**
     * Stored points in time
     *
     * @var list<string>
     */
    public const array COLUMNS = ['start_at', 'over_at', 'announce_at', 'sales_start_at', 'sales_end_at'];

    /**
     * Points in time from the named points in time, which change pages when they pass
     *
     * @var list<string>
     */
    private const array CHANGES = ['announce_at', 'sales_start_at', 'sales_end_at'];

    /**
     * Table of the events
     *
     * @var string
     */
    private const string TABLE = 'tx_twevents_event';

    /**
     * Table of the named points in time
     *
     * @var string
     */
    private const string MILESTONES = 'tx_twevents_milestone';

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
     * Store the points in time of an event, from its stored start, end, time zone and named points in time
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
        $query->getRestrictions()->removeAll()->removeByType(EventAnnouncementRestriction::class);
        $row = $query->select('uid', 'l10n_parent', 'start', 'end', 'timezone', ...self::COLUMNS)->from(self::TABLE)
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
     * Store the points in time of an event and of its translations
     *
     * @param integer $uid Uid of the event in the default language
     *
     * @return void
     *
     * @throws DBALException If the events cannot be read or written
     */
    public function updateWithTranslations(int $uid): void
    {
        $this->update($uid);
        $query = $this->connectionPool->getQueryBuilderForTable(self::TABLE);
        $query->getRestrictions()->removeAll()->removeByType(EventAnnouncementRestriction::class);
        $translations = $query->select('uid')->from(self::TABLE)
            ->where($query->expr()->eq('l10n_parent', $query->createNamedParameter($uid, Connection::PARAM_INT)))
            ->executeQuery()
            ->fetchFirstColumn();
        foreach ($translations as $translation) {
            $this->update($this->int($translation));
        }
    }

    /**
     * Whether a stored event holds the points in time that its start, end, time zone and named points in time give
     *
     * @param array<string, mixed> $row Stored event with uid, l10n_parent, start, end, time zone and stored times
     *
     * @return boolean
     *
     * @throws DBALException If the named points in time cannot be read
     */
    public function isCurrent(array $row): bool
    {
        $stored = [];
        foreach (self::COLUMNS as $column) {
            $stored[$column] = $this->int($row[$column] ?? null);
        }

        return $this->of($row) === $stored;
    }

    /**
     * Points in time of a stored event
     *
     * @param array<string, mixed> $row Event with uid, l10n_parent, start, end and time zone as the database holds them
     *
     * @return array{start_at: integer, over_at: integer, announce_at: integer, sales_start_at: integer,
     *               sales_end_at: integer}
     *
     * @throws DBALException If the named points in time cannot be read
     */
    public function of(array $row): array
    {
        $zone = LocalTime::zone(\is_string($row['timezone'] ?? null) ? $row['timezone'] : '');
        $start = $this->time($row['start'] ?? null, $zone);
        $over = self::over($start, $this->time($row['end'] ?? null, $zone));
        $parent = $this->int($row['l10n_parent'] ?? null);
        $milestones = $this->milestones($parent > 0 ? $parent : $this->int($row['uid'] ?? null));
        $announcement = $milestones[MilestoneKind::Announcement->value] ?? [];
        $sales = $milestones[MilestoneKind::Tickets->value] ?? [];

        return [
            'start_at' => $start?->getTimestamp() ?? self::NO_START,
            'over_at' => $over?->getTimestamp() ?? self::NEVER_OVER,
            'announce_at' => $this->time($announcement['start'] ?? null, $zone)?->getTimestamp() ?? self::NOT_SET,
            'sales_start_at' => $this->time($sales['start'] ?? null, $zone)?->getTimestamp() ?? self::NOT_SET,
            'sales_end_at' => $this->time($sales['end'] ?? null, $zone)?->getTimestamp() ?? self::NOT_SET,
        ];
    }

    /**
     * Next time that an event is announced or that its ticket sales start or end
     *
     * Lists, menus and the pages of events change then, so no page stays in the cache longer.
     *
     * @param DateTimeImmutable $now Time
     *
     * @return integer|null Timestamp, or NULL if none is ahead
     *
     * @throws DBALException If the events cannot be read
     */
    public function nextChange(DateTimeImmutable $now): ?int
    {
        $next = null;
        foreach (self::CHANGES as $column) {
            $query = $this->connectionPool->getQueryBuilderForTable(self::TABLE);
            // Also events that are not announced yet, whose announcement is a change
            $query->getRestrictions()->removeAll()->removeByType(EventAnnouncementRestriction::class)
                ->add(new DeletedRestriction());
            $time = $query->selectLiteral($query->expr()->min($column, 'next'))->from(self::TABLE)
                ->where($query->expr()->gt(
                    $column,
                    $query->createNamedParameter($now->getTimestamp(), Connection::PARAM_INT),
                ))
                ->executeQuery()
                ->fetchOne();
            if (!is_numeric($time) || ($next !== null && (int) $time >= $next)) {
                continue;
            }

            $next = (int) $time;
        }

        return $next;
    }

    /**
     * Earliest named point in time of each kind of an event
     *
     * @param integer $event Uid of the event in the default language
     *
     * @return array<string, array<string, mixed>> Points in time with start and end, by kind
     *
     * @throws DBALException If they cannot be read
     */
    private function milestones(int $event): array
    {
        if ($event <= 0) {
            return [];
        }

        $query = $this->connectionPool->getQueryBuilderForTable(self::MILESTONES);
        $query->getRestrictions()->removeAll()->add(new DeletedRestriction());
        $rows = $query->select('kind', 'start', 'end')->from(self::MILESTONES)
            ->where(
                $query->expr()->eq('event', $query->createNamedParameter($event, Connection::PARAM_INT)),
                $query->expr()->eq('sys_language_uid', $query->createNamedParameter(0, Connection::PARAM_INT)),
            )
            ->orderBy('start')
            ->addOrderBy('uid')
            ->executeQuery()
            ->fetchAllAssociative();

        $milestones = [];
        foreach ($rows as $row) {
            $kind = \is_string($row['kind'] ?? null) ? $row['kind'] : '';
            $milestones[$kind] ??= $row;
        }

        return $milestones;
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
