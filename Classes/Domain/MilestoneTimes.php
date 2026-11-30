<?php

/**
 * Times of the named points in time of the events with a page of their own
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
use Psr\Http\Message\ServerRequestInterface;
use Tollwerk\TwEvents\Database\EventAnnouncementRestriction;
use Tollwerk\TwEvents\Tca\MilestoneItems;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\Query\Restriction\DeletedRestriction;
use WeakMap;

/**
 * Times of the named points in time of the events with a page of their own
 *
 * Content on the page of an event shows from one point in time of the event until another, see MilestoneItems. This
 * reads the start and end of each point in time once per request, for every event with a page of its own, and tells
 * which of them a time has reached. The event itself starts at its start and ends when it is over, as its phase does:
 * without an end at the midnight after its start. If an event has a kind of point in time more than once, the earliest
 * counts. A point in time that an event lacks is never reached.
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwEvents
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-events
 */
final class MilestoneTimes
{
    /**
     * Format of the stored wall-clock times
     *
     * @var string
     */
    private const string FORMAT = 'Y-m-d H:i:s';

    /**
     * Times of the points in time by page, by request
     *
     * @var WeakMap<ServerRequestInterface, array<integer, array<string, DateTimeImmutable>>>
     */
    private WeakMap $times;

    /**
     * Constructor
     *
     * @param ConnectionPool $connectionPool Database
     */
    public function __construct(private readonly ConnectionPool $connectionPool)
    {
        $this->times = new WeakMap();
    }

    /**
     * Pages of the events
     *
     * @param ServerRequestInterface $request Request
     *
     * @return list<integer> Uids of the pages
     *
     * @throws DBALException If the events cannot be read
     */
    public function pages(ServerRequestInterface $request): array
    {
        return array_keys($this->times($request));
    }

    /**
     * Pages whose event is not announced yet
     *
     * @param ServerRequestInterface $request Request
     * @param DateTimeImmutable      $now     Time
     *
     * @return list<integer> Uids of the pages
     *
     * @throws DBALException If the events cannot be read
     */
    public function unannounced(ServerRequestInterface $request, DateTimeImmutable $now): array
    {
        $announcement = MilestoneKind::Announcement->value . '.start';
        $pages = array_filter(
            $this->times($request),
            static fn(array $times): bool => ($times[$announcement] ?? $now) > $now,
        );

        return array_keys($pages);
    }

    /**
     * Points in time that the event on a page has reached
     *
     * @param ServerRequestInterface $request Request
     * @param integer                $page    Uid of the page
     * @param DateTimeImmutable      $now     Time
     *
     * @return list<string> Values of the visibility fields, such as "tickets.start"
     *
     * @throws DBALException If the events cannot be read
     */
    public function reached(ServerRequestInterface $request, int $page, DateTimeImmutable $now): array
    {
        $times = $this->times($request)[$page] ?? [];
        $reached = array_filter($times, static fn(DateTimeImmutable $time): bool => $time <= $now);

        return array_map(strval(...), array_keys($reached));
    }

    /**
     * Next time that the event on a page reaches one of its points in time
     *
     * @param ServerRequestInterface $request Request
     * @param integer                $page    Uid of the page
     * @param DateTimeImmutable      $now     Time
     *
     * @return DateTimeImmutable|null Time, or NULL if the event has reached all of them or the page shows none
     *
     * @throws DBALException If the events cannot be read
     */
    public function next(ServerRequestInterface $request, int $page, DateTimeImmutable $now): ?DateTimeImmutable
    {
        $next = null;
        foreach ($this->times($request)[$page] ?? [] as $time) {
            if ($time <= $now || ($next instanceof DateTimeImmutable && $time >= $next)) {
                continue;
            }

            $next = $time;
        }

        return $next;
    }

    /**
     * Times of the points in time by page, read once per request
     *
     * @param ServerRequestInterface $request Request
     *
     * @return array<integer, array<string, DateTimeImmutable>> Times by value of the visibility fields, by page
     *
     * @throws DBALException If the events cannot be read
     */
    private function times(ServerRequestInterface $request): array
    {
        $times = $this->times[$request] ?? null;
        if ($times === null) {
            $times = $this->read();
            $this->times[$request] = $times;
        }

        return $times;
    }

    /**
     * Read the times of the points in time by page
     *
     * @return array<integer, array<string, DateTimeImmutable>> Times by value of the visibility fields, by page
     *
     * @throws DBALException If the events cannot be read
     */
    private function read(): array
    {
        $times = [];
        $owners = [];
        foreach ($this->events() as $event) {
            // A page shows one event; if more name it, the first counts
            if (isset($times[$event['page']])) {
                continue;
            }

            $zone = LocalTime::zone($event['timezone']);
            $owners[$event['uid']] = [$event['page'], $zone];
            $start = $this->time($event['start'], $zone);
            $over = EventTimes::over($start, $this->time($event['end'], $zone));
            $times[$event['page']] = array_filter([
                MilestoneItems::EVENT . '.start' => $start,
                MilestoneItems::EVENT . '.end' => $over,
            ]);
        }

        foreach ($this->milestones(array_keys($owners)) as $milestone) {
            [$page, $zone] = $owners[$milestone['event']] ?? [0, null];
            if (!($zone instanceof DateTimeZone)) {
                continue;
            }

            // Ordered by start, so the earliest of a kind counts
            $times[$page] = [...$this->edges($milestone, $zone), ...$times[$page] ?? []];
        }

        return $times;
    }

    /**
     * Start and end of a point in time
     *
     * @param array{uid: integer, kind: string, start: string, end: string} $milestone Point in time
     * @param DateTimeZone                                                  $zone      Time zone of its event
     *
     * @return array<string, DateTimeImmutable> Times by value of the visibility fields
     */
    private function edges(array $milestone, DateTimeZone $zone): array
    {
        $name = $milestone['kind'] === MilestoneKind::Custom->value
            ? MilestoneItems::CUSTOM . $milestone['uid']
            : $milestone['kind'];

        return array_filter([
            $name . '.start' => $this->time($milestone['start'], $zone),
            $name . '.end' => $this->time($milestone['end'], $zone),
        ]);
    }

    /**
     * Events in the default language with a page of their own
     *
     * @return list<array{uid: integer, page: integer, start: string, end: string, timezone: string}> Events
     *
     * @throws DBALException If they cannot be read
     */
    private function events(): array
    {
        $query = $this->connectionPool->getQueryBuilderForTable('tx_twevents_event');
        // Also events that are not announced yet, whose pages wait for their announcement
        $query->getRestrictions()->removeAll()->removeByType(EventAnnouncementRestriction::class)
            ->add(new DeletedRestriction());
        $rows = $query->select('uid', 'page', 'start', 'end', 'timezone')->from('tx_twevents_event')
            ->where(
                $query->expr()->gt('page', $query->createNamedParameter(0, Connection::PARAM_INT)),
                $query->expr()->eq('sys_language_uid', $query->createNamedParameter(0, Connection::PARAM_INT)),
            )
            ->orderBy('uid')
            ->executeQuery()
            ->fetchAllAssociative();

        return array_map(static fn(array $row): array => [
            'uid' => self::int($row['uid'] ?? 0),
            'page' => self::int($row['page'] ?? 0),
            'start' => self::text($row['start'] ?? ''),
            'end' => self::text($row['end'] ?? ''),
            'timezone' => self::text($row['timezone'] ?? ''),
        ], $rows);
    }

    /**
     * Points in time of events in the default language, ordered by start
     *
     * @param list<integer> $events Uids of the events
     *
     * @return list<array{uid: integer, event: integer, kind: string, start: string, end: string}> Points in time
     *
     * @throws DBALException If they cannot be read
     */
    private function milestones(array $events): array
    {
        if ($events === []) {
            return [];
        }

        $query = $this->connectionPool->getQueryBuilderForTable('tx_twevents_milestone');
        $query->getRestrictions()->removeAll()->add(new DeletedRestriction());
        $rows = $query->select('uid', 'event', 'kind', 'start', 'end')->from('tx_twevents_milestone')
            ->where(
                $query->expr()->in('event', $query->createNamedParameter($events, Connection::PARAM_INT_ARRAY)),
                $query->expr()->eq('sys_language_uid', $query->createNamedParameter(0, Connection::PARAM_INT)),
            )
            ->orderBy('start')
            ->addOrderBy('uid')
            ->executeQuery()
            ->fetchAllAssociative();

        return array_map(static fn(array $row): array => [
            'uid' => self::int($row['uid'] ?? 0),
            'event' => self::int($row['event'] ?? 0),
            'kind' => self::text($row['kind'] ?? ''),
            'start' => self::text($row['start'] ?? ''),
            'end' => self::text($row['end'] ?? ''),
        ], $rows);
    }

    /**
     * A stored wall-clock time in the time zone of its event
     *
     * @param string       $value Stored time, or an empty string without one
     * @param DateTimeZone $zone  Time zone of the event
     *
     * @return DateTimeImmutable|null Time, or NULL without one
     */
    private function time(string $value, DateTimeZone $zone): ?DateTimeImmutable
    {
        $time = $value === '' ? false : DateTimeImmutable::createFromFormat(self::FORMAT, $value, $zone);

        return $time === false ? null : $time;
    }

    /**
     * Integer from a database value
     *
     * @param mixed $value Value
     *
     * @return integer Integer, 0 if the value is none
     */
    private static function int(mixed $value): int
    {
        return is_numeric($value) ? (int) $value : 0;
    }

    /**
     * Text from a database value
     *
     * @param mixed $value Value
     *
     * @return string Text, empty if the value is none
     */
    private static function text(mixed $value): string
    {
        return \is_string($value) ? $value : '';
    }
}
