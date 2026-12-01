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
 * Every proposal lies in the folder of its event. The list names the person who submitted it and the further
 * speakers in an open call, and in an anonymous call once it is revealed; before, the backend has no key to the
 * identities and shows none. Times are in the time zone of the event; an anonymous call stores only the day. Once
 * the jury of a call is closed, the list follows its order and shows the mean of the ratings; before, it shows
 * nothing of the ratings.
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
     *     day: boolean,
     *     decided: boolean,
     *     proposals: list<array{
     *         uid: integer,
     *         title: string,
     *         status: string,
     *         duration: integer,
     *         person: integer,
     *         name: string,
     *         speakers: list<array{person: integer, name: string}>,
     *         submitted: DateTimeImmutable,
     *         rank: integer,
     *         mean: float|null,
     *         until: DateTimeImmutable|null,
     *         session: integer
     *     }>
     * }>
     *
     * @throws DBALException If they cannot be read
     */
    public function onPage(int $page): array
    {
        $rows = $this->rows($page);
        $speakers = $this->speakers($rows);
        $people = array_merge(...array_values($speakers));
        foreach ($rows as $row) {
            if ($this->conceals($row)) {
                continue;
            }

            $people[] = $this->int($row['person'] ?? null);
        }

        $names = $this->names($people);
        $means = $this->means($rows);
        $calls = [];
        foreach ($rows as $row) {
            $call = $this->int($row['call_uid'] ?? null);
            $anonymous = $this->conceals($row);
            $calls[$call] ??= [
                'call' => $call,
                'event' => $this->text($row['event_title'] ?? null),
                'template' => $this->text($row['template_title'] ?? null),
                'anonymous' => $anonymous,
                'day' => $this->text($row['selection'] ?? null) === CallSelection::Anonymous->value,
                'decided' => $this->isDecided($row),
                'proposals' => [],
            ];
            $person = $anonymous ? 0 : $this->int($row['person'] ?? null);
            $uid = $this->int($row['uid'] ?? null);
            $calls[$call]['proposals'][] = [
                'uid' => $uid,
                'title' => $this->text($row['title'] ?? null),
                'status' => $this->text($row['status'] ?? null),
                'duration' => $this->int($row['duration'] ?? null),
                'person' => $person,
                'name' => $names[$person] ?? '',
                'speakers' => array_map(
                    static fn(int $speaker): array => ['person' => $speaker, 'name' => $names[$speaker] ?? ''],
                    $speakers[$uid] ?? [],
                ),
                'submitted' => new DateTimeImmutable()
                    ->setTimestamp($this->int($row['crdate'] ?? null))
                    ->setTimezone(LocalTime::zone($this->text($row['timezone'] ?? null))),
                'rank' => $this->isDecided($row) ? $this->int($row['jury_rank'] ?? null) : 0,
                'mean' => $means[$uid] ?? null,
                'until' => $this->int($row['respond_until'] ?? null) > 0
                    ? new DateTimeImmutable()
                        ->setTimestamp($this->int($row['respond_until'] ?? null))
                        ->setTimezone(LocalTime::zone($this->text($row['timezone'] ?? null)))
                    : null,
                'session' => $this->int($row['session'] ?? null),
            ];
        }

        foreach ($calls as $call => $proposals) {
            if (!$proposals['decided']) {
                continue;
            }

            usort($calls[$call]['proposals'], $this->byRank(...));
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
                'proposals.jury_rank',
                'proposals.respond_until',
                'proposals.session',
                'events.title AS event_title',
                'events.timezone',
                'templates.title AS template_title',
                'templates.selection',
                'calls.revealed',
                'calls.decided',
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
     * Further speakers of the proposals in open calls; in anonymous calls their rows name no person
     *
     * @param list<array<string, mixed>> $rows Proposals
     *
     * @return array<integer, list<integer>> Uids of the people by proposal, in the order they joined
     *
     * @throws DBALException If they cannot be read
     */
    private function speakers(array $rows): array
    {
        $proposals = [];
        foreach ($rows as $row) {
            if ($this->conceals($row)) {
                continue;
            }

            $proposals[] = $this->int($row['uid'] ?? null);
        }

        if ($proposals === []) {
            return [];
        }

        $query = $this->connectionPool->getQueryBuilderForTable('tx_twevents_proposal_person');
        $query->getRestrictions()->removeAll()->add(new DeletedRestriction());
        $records = $query->select('proposal', 'person')->from('tx_twevents_proposal_person')
            ->where(
                $query->expr()->in(
                    'proposal',
                    $query->createNamedParameter($proposals, Connection::PARAM_INT_ARRAY),
                ),
                $query->expr()->eq('role', $query->createNamedParameter('speaker')),
                $query->expr()->gt('person', $query->createNamedParameter(0, Connection::PARAM_INT)),
            )
            ->orderBy('uid')
            ->executeQuery()
            ->fetchAllAssociative();
        $speakers = [];
        foreach ($records as $record) {
            $speakers[$this->int($record['proposal'] ?? null)][] = $this->int($record['person'] ?? null);
        }

        return $speakers;
    }

    /**
     * Names of people
     *
     * @param list<integer> $people Uids of the people; 0 for none
     *
     * @return array<integer, string> Names by uid
     *
     * @throws DBALException If they cannot be read
     */
    private function names(array $people): array
    {
        $people = array_values(array_filter($people, static fn(int $person): bool => $person > 0));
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
     * Means of the ratings of the proposals in calls whose jury is closed
     *
     * @param list<array<string, mixed>> $rows Proposals
     *
     * @return array<integer, float> Means by proposal
     *
     * @throws DBALException If they cannot be read
     */
    private function means(array $rows): array
    {
        $proposals = [];
        foreach ($rows as $row) {
            if (!$this->isDecided($row)) {
                continue;
            }

            $proposals[] = $this->int($row['uid'] ?? null);
        }

        if ($proposals === []) {
            return [];
        }

        $query = $this->connectionPool->getQueryBuilderForTable('tx_twevents_rating');
        $records = $query->select('proposal')->addSelectLiteral('AVG(rating) AS mean')->from('tx_twevents_rating')
            ->where($query->expr()->in(
                'proposal',
                $query->createNamedParameter($proposals, Connection::PARAM_INT_ARRAY),
            ))
            ->groupBy('proposal')
            ->executeQuery()
            ->fetchAllAssociative();
        $means = [];
        foreach ($records as $record) {
            $mean = $record['mean'] ?? null;
            $means[$this->int($record['proposal'] ?? null)] = is_numeric($mean) ? round((float) $mean, 1) : 0.0;
        }

        return $means;
    }

    /**
     * The order of two proposals in a call whose jury is closed: the ranked ones first, the others after
     *
     * @param array{rank: integer} $one   One proposal
     * @param array{rank: integer} $other Other proposal
     *
     * @return integer
     */
    private function byRank(array $one, array $other): int
    {
        return [$one['rank'] === 0, $one['rank']] <=> [$other['rank'] === 0, $other['rank']];
    }

    /**
     * Whether the jury of the call of a proposal is closed
     *
     * @param array<string, mixed> $row Proposal with its call
     *
     * @return boolean
     */
    private function isDecided(array $row): bool
    {
        return $this->text($row['selection'] ?? null) === CallSelection::Anonymous->value
            && $this->int($row['decided'] ?? null) > 0;
    }

    /**
     * Whether the call of a proposal still hides its people: anonymous and not yet revealed
     *
     * @param array<string, mixed> $row Proposal with its call
     *
     * @return boolean
     */
    private function conceals(array $row): bool
    {
        return $this->text($row['selection'] ?? null) === CallSelection::Anonymous->value
            && $this->int($row['revealed'] ?? null) === 0;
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
