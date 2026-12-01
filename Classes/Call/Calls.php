<?php

/**
 * Calls for proposals of events, with the settings of their templates
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwEvents
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-events
 */

declare(strict_types=1);

namespace Tollwerk\TwEvents\Call;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\Exception as DBALException;
use Exception;
use Tollwerk\TwEvents\Domain\CallKind;
use Tollwerk\TwEvents\Domain\CallSelection;
use Tollwerk\TwEvents\Domain\LocalTime;
use Tollwerk\TwEvents\Domain\Model\Event;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\Query\QueryBuilder;
use TYPO3\CMS\Core\Database\Query\Restriction\DeletedRestriction;

/**
 * Calls for proposals of events, with the settings of their templates
 *
 * Calls belong to the event in the default language. Their templates may be hidden; a call keeps its settings.
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwEvents
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-events
 */
final readonly class Calls
{
    /**
     * Columns of a call and its template and event
     *
     * @var list<string>
     */
    private const array COLUMNS = [
        'calls.uid', 'calls.event', 'calls.template', 'calls.active', 'calls.start', 'calls.end', 'calls.remote',
        'calls.jury', 'calls.revealed', 'calls.lead', 'calls.meeting', 'calls.decided', 'calls.selection_closed',
        'templates.slug', 'templates.kind', 'templates.selection', 'templates.durations', 'templates.response_days',
        'events.pid', 'events.start AS event_start', 'events.timezone', 'events.status AS event_status',
        'events.over_at',
    ];

    /**
     * Constructor
     *
     * @param ConnectionPool $connectionPool Database
     */
    public function __construct(private ConnectionPool $connectionPool) {}

    /**
     * A call
     *
     * @param integer $uid Uid of the call
     *
     * @return Call|null Call, or NULL if it does not exist
     *
     * @throws DBALException If it cannot be read
     */
    public function find(int $uid): ?Call
    {
        $query = $this->query();
        $row = $query->where($query->expr()->eq('calls.uid', $query->createNamedParameter($uid, Connection::PARAM_INT)))
            ->executeQuery()
            ->fetchAssociative();

        return \is_array($row) ? $this->call($row) : null;
    }

    /**
     * Calls of an event, ordered by their start
     *
     * @param integer $event Uid of the event in the default language
     *
     * @return list<Call>
     *
     * @throws DBALException If they cannot be read
     */
    public function ofEvent(int $event): array
    {
        $query = $this->query();
        $rows = $query
            ->where($query->expr()->eq('calls.event', $query->createNamedParameter($event, Connection::PARAM_INT)))
            ->orderBy('calls.start')
            ->addOrderBy('calls.uid')
            ->executeQuery()
            ->fetchAllAssociative();

        return array_map($this->call(...), $rows);
    }

    /**
     * Anonymous calls whose jury or lead is one of these groups, the newest event first
     *
     * @param list<integer> $groups Uids of the groups of a person
     *
     * @return list<Call>
     *
     * @throws DBALException If they cannot be read
     */
    public function ofJury(array $groups): array
    {
        $groups = array_values(array_filter($groups, static fn(int $group): bool => $group > 0));
        if ($groups === []) {
            return [];
        }

        $query = $this->query();
        $in = $query->createNamedParameter($groups, Connection::PARAM_INT_ARRAY);
        $rows = $query
            ->where(
                $query->expr()->eq(
                    'templates.selection',
                    $query->createNamedParameter(CallSelection::Anonymous->value),
                ),
                $query->expr()->or($query->expr()->in('calls.jury', $in), $query->expr()->in('calls.lead', $in)),
            )
            ->orderBy('events.start', 'DESC')
            ->addOrderBy('calls.uid')
            ->executeQuery()
            ->fetchAllAssociative();

        return array_map($this->call(...), $rows);
    }

    /**
     * The call of an event under a URL segment
     *
     * @param integer $event Uid of the event in the default language
     * @param string  $slug  URL segment
     *
     * @return Call|null Call, or NULL if the event has none under the segment
     *
     * @throws DBALException If it cannot be read
     */
    public function bySlug(int $event, string $slug): ?Call
    {
        return array_find($this->ofEvent($event), static fn(Call $call): bool => $call->slug === $slug);
    }

    /**
     * The call of an event under the URL segment of a template, as the address of the call names it
     *
     * Templates of different events may share a segment, so the segment counts, not the template.
     *
     * @param integer $event    Uid of the event in the default language
     * @param integer $template Uid of a template with the segment
     *
     * @return Call|null Call, or NULL if the event has none under the segment
     *
     * @throws DBALException If it cannot be read
     */
    public function bySegmentOf(int $event, int $template): ?Call
    {
        $query = $this->connectionPool->getQueryBuilderForTable('tx_twevents_call_template');
        $query->getRestrictions()->removeAll()->add(new DeletedRestriction());
        $slug = $query->select('slug')->from('tx_twevents_call_template')
            ->where($query->expr()->eq('uid', $query->createNamedParameter($template, Connection::PARAM_INT)))
            ->executeQuery()
            ->fetchOne();

        return \is_string($slug) && $slug !== '' ? $this->bySlug($event, $slug) : null;
    }

    /**
     * Query of calls with their templates and events, also hidden ones and events not announced yet
     *
     * @return QueryBuilder
     */
    private function query(): QueryBuilder
    {
        $query = $this->connectionPool->getQueryBuilderForTable('tx_twevents_call');
        $query->getRestrictions()->removeAll()->add(new DeletedRestriction());

        return $query->select(...self::COLUMNS)
            ->from('tx_twevents_call', 'calls')
            ->join('calls', 'tx_twevents_call_template', 'templates', 'templates.uid = calls.template')
            ->join('calls', 'tx_twevents_event', 'events', 'events.uid = calls.event');
    }

    /**
     * A call from a database row
     *
     * @param array<string, mixed> $row Row
     *
     * @return Call
     */
    private function call(array $row): Call
    {
        $zone = LocalTime::zone($this->text($row['timezone'] ?? null));
        $durations = array_values(array_filter(
            array_map(intval(...), (array) preg_split('/\D+/', $this->text($row['durations'] ?? null))),
            static fn(int $minutes): bool => $minutes > 0,
        ));

        return new Call(
            $this->int($row['uid'] ?? null),
            $this->int($row['event'] ?? null),
            $this->int($row['pid'] ?? null),
            $this->int($row['template'] ?? null),
            $this->text($row['slug'] ?? null),
            CallKind::tryFrom($this->text($row['kind'] ?? null)) ?? CallKind::Talk,
            CallSelection::tryFrom($this->text($row['selection'] ?? null)) ?? CallSelection::Open,
            $durations,
            $this->int($row['response_days'] ?? null),
            $this->int($row['active'] ?? null) === 1,
            $this->time($row['start'] ?? null, $zone),
            $this->time($row['end'] ?? null, $zone),
            $this->time($row['event_start'] ?? null, $zone),
            $this->int($row['remote'] ?? null) === 1,
            $this->int($row['jury'] ?? null),
            $this->text($row['event_status'] ?? null) === Event::STATUS_CANCELLED,
            $this->stamp($row['revealed'] ?? null),
            $this->int($row['lead'] ?? null),
            $this->stamp($row['meeting'] ?? null),
            $this->stamp($row['decided'] ?? null),
            $this->stamp($row['selection_closed'] ?? null),
            $zone,
            $this->stamp($row['over_at'] ?? null),
        );
    }

    /**
     * A stored timestamp
     *
     * @param mixed $value Stored timestamp
     *
     * @return DateTimeImmutable|null Time, or NULL for none
     */
    private function stamp(mixed $value): ?DateTimeImmutable
    {
        $stamp = $this->int($value);

        return $stamp > 0 ? new DateTimeImmutable()->setTimestamp($stamp) : null;
    }

    /**
     * A stored wall-clock time in the time zone of the event
     *
     * @param mixed        $value Stored time
     * @param DateTimeZone $zone  Time zone of the event
     *
     * @return DateTimeImmutable|null Time, or NULL without one
     */
    private function time(mixed $value, DateTimeZone $zone): ?DateTimeImmutable
    {
        $value = $this->text($value);
        if ($value === '' || str_starts_with($value, '0000-00-00')) {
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

    /**
     * A stored text
     *
     * @param mixed $value Value
     *
     * @return string
     */
    private function text(mixed $value): string
    {
        return \is_string($value) ? $value : '';
    }
}
