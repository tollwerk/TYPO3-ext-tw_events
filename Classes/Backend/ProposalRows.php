<?php

/**
 * Proposals in a folder, grouped by their call, as the backend lists them
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwEvents
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-events
 */

declare(strict_types=1);

namespace Tollwerk\TwEvents\Backend;

use DateTimeImmutable;
use Doctrine\DBAL\Exception as DBALException;
use Tollwerk\TwAccounts\Person\Accounts;
use Tollwerk\TwEvents\Domain\CallSelection;
use Tollwerk\TwEvents\Domain\LocalTime;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\Query\Restriction\DeletedRestriction;

/**
 * Proposals in a folder, grouped by their call, as the backend lists them
 *
 * Every proposal lies in the folder of its event. The list names the person only in an open call; in an anonymous
 * call, the backend has no key to the identity and shows none. Times are in the time zone of the event.
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwEvents
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-events
 */
final readonly class ProposalRows
{
    /**
     * Constructor
     *
     * @param ConnectionPool $connectionPool Database
     */
    public function __construct(private ConnectionPool $connectionPool) {}

    /**
     * Proposals in a folder, grouped by their call, the newest event first
     *
     * @param integer $page Uid of the folder
     *
     * @return list<array{
     *     call: integer,
     *     event: string,
     *     template: string,
     *     anonymous: boolean,
     *     proposals: list<array{
     *         uid: integer,
     *         title: string,
     *         status: string,
     *         duration: integer,
     *         person: integer,
     *         name: string,
     *         submitted: DateTimeImmutable
     *     }>
     * }>
     *
     * @throws DBALException If they cannot be read
     */
    public function onPage(int $page): array
    {
        $rows = $this->rows($page);
        $names = $this->names($rows);
        $calls = [];
        foreach ($rows as $row) {
            $call = $this->int($row['call_uid'] ?? null);
            $anonymous = $this->text($row['selection'] ?? null) === CallSelection::Anonymous->value;
            $calls[$call] ??= [
                'call' => $call,
                'event' => $this->text($row['event_title'] ?? null),
                'template' => $this->text($row['template_title'] ?? null),
                'anonymous' => $anonymous,
                'proposals' => [],
            ];
            $person = $anonymous ? 0 : $this->int($row['person'] ?? null);
            $calls[$call]['proposals'][] = [
                'uid' => $this->int($row['uid'] ?? null),
                'title' => $this->text($row['title'] ?? null),
                'status' => $this->text($row['status'] ?? null),
                'duration' => $this->int($row['duration'] ?? null),
                'person' => $person,
                'name' => $names[$person] ?? '',
                'submitted' => new DateTimeImmutable()
                    ->setTimestamp($this->int($row['crdate'] ?? null))
                    ->setTimezone(LocalTime::zone($this->text($row['timezone'] ?? null))),
            ];
        }

        return array_values($calls);
    }

    /**
     * Proposals in a folder with their event, call and person
     *
     * @param integer $page Uid of the folder
     *
     * @return list<array<string, mixed>>
     *
     * @throws DBALException If they cannot be read
     */
    private function rows(int $page): array
    {
        $query = $this->connectionPool->getQueryBuilderForTable('tx_twevents_proposal');
        $query->getRestrictions()->removeAll()->add(new DeletedRestriction());
        return $query
            ->select(
                'proposals.uid',
                'proposals.title',
                'proposals.status',
                'proposals.duration',
                'proposals.crdate',
                'proposals.call_uid',
                'events.title AS event_title',
                'events.timezone',
                'templates.title AS template_title',
                'templates.selection',
                'people.person',
            )
            ->from('tx_twevents_proposal', 'proposals')
            ->join('proposals', 'tx_twevents_event', 'events', 'events.uid = proposals.event')
            ->leftJoin('proposals', 'tx_twevents_call', 'calls', 'calls.uid = proposals.call_uid')
            ->leftJoin('calls', 'tx_twevents_call_template', 'templates', 'templates.uid = calls.template')
            ->leftJoin(
                'proposals',
                'tx_twevents_proposal_person',
                'people',
                (string) $query->expr()->and(
                    $query->expr()->eq('people.proposal', $query->quoteIdentifier('proposals.uid')),
                    $query->expr()->eq('people.role', $query->createNamedParameter('submitter')),
                ),
            )
            ->where($query->expr()->eq('proposals.pid', $query->createNamedParameter($page, Connection::PARAM_INT)))
            ->orderBy('events.start', 'DESC')
            ->addOrderBy('proposals.call_uid')
            ->addOrderBy('proposals.crdate')
            ->addOrderBy('proposals.uid')
            ->executeQuery()
            ->fetchAllAssociative();
    }

    /**
     * Names of the people of open calls
     *
     * @param list<array<string, mixed>> $rows Proposals
     *
     * @return array<integer, string> Names by uid
     *
     * @throws DBALException If they cannot be read
     */
    private function names(array $rows): array
    {
        $people = [];
        foreach ($rows as $row) {
            $person = $this->int($row['person'] ?? null);
            if ($person <= 0 || $this->text($row['selection'] ?? null) === CallSelection::Anonymous->value) {
                continue;
            }

            $people[] = $person;
        }

        if ($people === []) {
            return [];
        }

        $query = $this->connectionPool->getQueryBuilderForTable('fe_users');
        $query->getRestrictions()->removeAll()->add(new DeletedRestriction());
        $names = [];
        $records = $query->select('uid', 'first_name', 'last_name')->from('fe_users')
            ->where($query->expr()->in(
                'uid',
                $query->createNamedParameter(array_unique($people), Connection::PARAM_INT_ARRAY),
            ))
            ->executeQuery()
            ->fetchAllAssociative();
        foreach ($records as $record) {
            $names[$this->int($record['uid'] ?? null)] = Accounts::name($record);
        }

        return $names;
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
