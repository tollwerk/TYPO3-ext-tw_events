<?php

/**
 * Proposals for sessions: submit, change, withdraw, join further speakers and find the own ones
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
use Doctrine\DBAL\Exception as DBALException;
use SodiumException;
use TYPO3\CMS\Core\Crypto\Cipher\CipherException;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\Query\Restriction\DeletedRestriction;

/**
 * Proposals for sessions: submit, change, withdraw, join further speakers and find the own ones
 *
 * Every call stores its proposals alike, in the folder of its event. Only the records that connect a proposal with
 * its people differ: in an anonymous call, they hold the people encrypted, see Identities. Each person, who submitted
 * a proposal or joined it as a further speaker, finds their own proposals by a keyed hash in every call.
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwEvents
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-events
 */
final readonly class Proposals
{
    /**
     * Table of the proposals
     *
     * @var string
     */
    private const string TABLE = 'tx_twevents_proposal';

    /**
     * Table of the people of the proposals
     *
     * @var string
     */
    private const string PEOPLE = 'tx_twevents_proposal_person';

    /**
     * Constructor
     *
     * @param ConnectionPool $connectionPool Database
     * @param Identities     $identities     Hidden identities in anonymous calls
     */
    public function __construct(
        private ConnectionPool $connectionPool,
        private Identities $identities,
    ) {}

    /**
     * Submit a proposal to a call
     *
     * The proposal and its person are written together, so an anonymous proposal never exists with its person in the
     * clear, and none exists without its person.
     *
     * @param Call              $call     Call
     * @param integer           $person   Uid of the person
     * @param ProposalData      $data     What the person entered
     * @param DateTimeImmutable $now      Time, when the person agreed to the conditions
     * @param integer           $language Language of the site, in which the mails about it go out
     *
     * @return integer Uid of the proposal
     *
     * @throws DBALException   If it cannot be written
     * @throws CipherException If the person cannot be encrypted
     * @throws SodiumException If the person cannot be encrypted
     */
    public function submit(Call $call, int $person, ProposalData $data, DateTimeImmutable $now, int $language = 0): int
    {
        $connection = $this->connectionPool->getConnectionForTable(self::TABLE);

        return $connection->transactional(function () use ($connection, $call, $person, $data, $now, $language): int {
            $time = $this->time($call, $now);
            $connection->insert(self::TABLE, [
                'pid' => $call->pid,
                'event' => $call->event,
                'call_uid' => $call->uid,
                'kind' => $call->kind->value,
                'status' => ProposalStatus::Submitted->value,
                'language' => $language,
                'consented_at' => $time,
                'crdate' => $time,
                'tstamp' => $time,
                ...$data->columns(),
            ]);
            $proposal = (int) $connection->lastInsertId();
            $this->connectionPool->getConnectionForTable(self::PEOPLE)->insert(self::PEOPLE, [
                'proposal' => $proposal,
                'person' => $call->conceals() ? 0 : $person,
                'identity' => $call->conceals() ? $this->identities->encrypt($person, $proposal) : '',
                'lookup' => $this->identities->lookup($person),
                'role' => ProposalRole::Submitter->value,
                'crdate' => $time,
            ]);

            return $proposal;
        });
    }

    /**
     * Change what the person entered for a proposal
     *
     * @param Call              $call     Call of the proposal
     * @param Proposal          $proposal Proposal of the person
     * @param ProposalData      $data     What the person entered
     * @param DateTimeImmutable $now      Time
     *
     * @return void
     *
     * @throws DBALException If it cannot be written
     */
    public function change(Call $call, Proposal $proposal, ProposalData $data, DateTimeImmutable $now): void
    {
        $this->connectionPool->getConnectionForTable(self::TABLE)->update(
            self::TABLE,
            ['tstamp' => $this->time($call, $now), ...$data->columns()],
            ['uid' => $proposal->uid, 'status' => ProposalStatus::Submitted->value],
        );
    }

    /**
     * Withdraw a proposal
     *
     * @param Call              $call     Call of the proposal
     * @param Proposal          $proposal Proposal of the person
     * @param DateTimeImmutable $now      Time
     *
     * @return void
     *
     * @throws DBALException If it cannot be written
     */
    public function withdraw(Call $call, Proposal $proposal, DateTimeImmutable $now): void
    {
        $this->connectionPool->getConnectionForTable(self::TABLE)->update(
            self::TABLE,
            ['tstamp' => $this->time($call, $now), 'status' => ProposalStatus::Withdrawn->value],
            ['uid' => $proposal->uid, 'status' => ProposalStatus::Submitted->value],
        );
    }

    /**
     * Proposals of a person, the newest first
     *
     * @param integer      $person Uid of the person
     * @param integer|null $call   Uid of a call, or NULL for all calls
     *
     * @return list<Proposal>
     *
     * @throws DBALException If they cannot be read
     */
    public function ofPerson(int $person, ?int $call = null): array
    {
        $query = $this->connectionPool->getQueryBuilderForTable(self::TABLE);
        $query->getRestrictions()->removeAll()->add(new DeletedRestriction());
        $query->select('proposals.*', 'people.person AS person', 'people.identity AS identity', 'people.role AS role')
            ->from(self::TABLE, 'proposals')
            ->join('proposals', self::PEOPLE, 'people', 'people.proposal = proposals.uid')
            ->where($query->expr()->eq(
                'people.lookup',
                $query->createNamedParameter($this->identities->lookup($person)),
            ))
            ->orderBy('proposals.crdate', 'DESC')
            ->addOrderBy('proposals.uid', 'DESC')
            ->addOrderBy('proposals.uid', 'DESC');
        if ($call !== null) {
            $query->andWhere($query->expr()->eq(
                'proposals.call_uid',
                $query->createNamedParameter($call, Connection::PARAM_INT),
            ));
        }

        $proposals = [];
        foreach ($query->executeQuery()->fetchAllAssociative() as $row) {
            // The hash only finds the records; the person or the identity proves them
            if ($this->personOf($row) !== $person) {
                continue;
            }

            $proposals[] = $this->proposal($row, ProposalRole::tryFrom($this->text($row['role'] ?? null)));
        }

        return $proposals;
    }

    /**
     * Reveal who submitted the proposals of an anonymous call and speaks along, and mark the call as revealed
     *
     * Each person is decrypted and stored in the clear; a person that cannot be decrypted, such as after the key was
     * lost, stays encrypted. The call is revealed all the same, so that new rows are stored in the clear.
     *
     * @param Call              $call Anonymous call
     * @param DateTimeImmutable $now  Time
     *
     * @return array{revealed: integer, lost: integer} How many people were revealed, and how many could not be
     *     decrypted
     *
     * @throws DBALException If they cannot be read or written
     */
    public function reveal(Call $call, DateTimeImmutable $now): array
    {
        $connection = $this->connectionPool->getConnectionForTable(self::PEOPLE);

        return $connection->transactional(function () use ($connection, $call, $now): array {
            $query = $connection->createQueryBuilder();
            $query->getRestrictions()->removeAll();
            $rows = $query->select('people.uid', 'people.proposal', 'people.identity')
                ->from(self::PEOPLE, 'people')
                ->join('people', self::TABLE, 'proposals', 'proposals.uid = people.proposal')
                ->where(
                    $query->expr()->eq(
                        'proposals.call_uid',
                        $query->createNamedParameter($call->uid, Connection::PARAM_INT),
                    ),
                    $query->expr()->neq('people.identity', $query->createNamedParameter('')),
                )
                ->executeQuery()
                ->fetchAllAssociative();
            $revealed = 0;
            foreach ($rows as $row) {
                $person = $this->identities->decrypt(
                    $this->text($row['identity'] ?? null),
                    $this->int($row['proposal'] ?? null),
                );
                if ($person === null) {
                    continue;
                }

                $connection->update(
                    self::PEOPLE,
                    ['person' => $person, 'identity' => ''],
                    ['uid' => $this->int($row['uid'] ?? null)],
                );
                ++$revealed;
            }

            $connection->update(
                'tx_twevents_call',
                ['revealed' => $now->getTimestamp()],
                ['uid' => $call->uid],
            );

            return ['revealed' => $revealed, 'lost' => \count($rows) - $revealed];
        });
    }

    /**
     * Proposals of a call except the withdrawn, in the order of the jury and then as submitted
     *
     * @param Call $call Call
     *
     * @return list<Proposal>
     *
     * @throws DBALException If they cannot be read
     */
    public function ofCall(Call $call): array
    {
        $query = $this->connectionPool->getQueryBuilderForTable(self::TABLE);
        $rows = $query->select('*')->from(self::TABLE)
            ->where(
                $query->expr()->eq('call_uid', $query->createNamedParameter($call->uid, Connection::PARAM_INT)),
                $query->expr()->neq('status', $query->createNamedParameter(ProposalStatus::Withdrawn->value)),
            )
            ->orderBy('jury_rank')
            ->addOrderBy('uid')
            ->executeQuery()
            ->fetchAllAssociative();

        return array_map(fn(array $row): Proposal => $this->proposal($row, null), $rows);
    }

    /**
     * A proposal as the editors see it, without the role of a person
     *
     * @param integer $uid Uid of the proposal
     *
     * @return Proposal|null Proposal, or NULL if it does not exist
     *
     * @throws DBALException If it cannot be read
     */
    public function get(int $uid): ?Proposal
    {
        $row = $this->connectionPool->getConnectionForTable(self::TABLE)
            ->select(['*'], self::TABLE, ['uid' => $uid, 'deleted' => 0])
            ->fetchAssociative();

        return \is_array($row) ? $this->proposal($row, null) : null;
    }

    /**
     * Further speakers of a proposal, in the order they joined
     *
     * @param integer $proposal Uid of the proposal
     *
     * @return list<integer> Uids of the people
     *
     * @throws DBALException If they cannot be read
     */
    public function speakers(int $proposal): array
    {
        $rows = $this->connectionPool->getConnectionForTable(self::PEOPLE)->select(
            ['uid', 'proposal', 'person', 'identity'],
            self::PEOPLE,
            ['proposal' => $proposal, 'role' => ProposalRole::Speaker->value],
            [],
            ['crdate' => 'ASC', 'uid' => 'ASC'],
        )->fetchAllAssociative();
        $speakers = [];
        foreach ($rows as $row) {
            $person = $this->personOf([...$row, 'uid' => $row['proposal'] ?? null]);
            if ($person === null) {
                continue;
            }

            $speakers[] = $person;
        }

        return $speakers;
    }

    /**
     * All people of a proposal: the person who submitted it first, then the further speakers in the order they joined
     *
     * @param integer $proposal Uid of the proposal
     *
     * @return list<integer> Uids of the people; in an anonymous call that is not revealed, as far as they decrypt
     *
     * @throws DBALException If they cannot be read
     */
    public function people(int $proposal): array
    {
        $rows = $this->connectionPool->getConnectionForTable(self::PEOPLE)->select(
            ['uid', 'proposal', 'person', 'identity', 'role'],
            self::PEOPLE,
            ['proposal' => $proposal],
            [],
            ['crdate' => 'ASC', 'uid' => 'ASC'],
        )->fetchAllAssociative();
        usort(
            $rows,
            static fn(array $one, array $other): int => (($other['role'] ?? '') === ProposalRole::Submitter->value)
                <=> (($one['role'] ?? '') === ProposalRole::Submitter->value),
        );
        $people = [];
        foreach ($rows as $row) {
            $person = $this->personOf([...$row, 'uid' => $row['proposal'] ?? null]);
            if ($person === null) {
                continue;
            }

            $people[] = $person;
        }

        return $people;
    }

    /**
     * Move a proposal from one status to another, unless something else changed its status meanwhile
     *
     * @param Call                   $call    Call of the proposal
     * @param integer                $uid     Uid of the proposal
     * @param ProposalStatus         $from    Status it must have
     * @param ProposalStatus         $to      New status
     * @param array<string, integer> $columns Further columns to write
     * @param DateTimeImmutable      $now     Time
     *
     * @return boolean Whether it moved
     *
     * @throws DBALException If it cannot be written
     */
    public function move(
        Call $call,
        int $uid,
        ProposalStatus $from,
        ProposalStatus $to,
        array $columns,
        DateTimeImmutable $now,
    ): bool {
        return $this->connectionPool->getConnectionForTable(self::TABLE)->update(
            self::TABLE,
            [...$columns, 'status' => $to->value, 'tstamp' => $this->time($call, $now)],
            ['uid' => $uid, 'status' => $from->value, 'deleted' => 0],
        ) === 1;
    }

    /**
     * Selected proposals whose deadline passed
     *
     * @param DateTimeImmutable $now Time
     *
     * @return list<Proposal>
     *
     * @throws DBALException If they cannot be read
     */
    public function expired(DateTimeImmutable $now): array
    {
        $query = $this->connectionPool->getQueryBuilderForTable(self::TABLE);
        $query->getRestrictions()->removeAll()->add(new DeletedRestriction());
        $rows = $query->select('*')->from(self::TABLE)
            ->where(
                $query->expr()->eq('status', $query->createNamedParameter(ProposalStatus::Selected->value)),
                $query->expr()->gt('respond_until', $query->createNamedParameter(0, Connection::PARAM_INT)),
                $query->expr()->lt(
                    'respond_until',
                    $query->createNamedParameter($now->getTimestamp(), Connection::PARAM_INT),
                ),
            )
            ->orderBy('uid')
            ->executeQuery()
            ->fetchAllAssociative();

        return array_map(fn(array $row): Proposal => $this->proposal($row, null), $rows);
    }

    /**
     * Join a person to a proposal as a further speaker, hidden like the person who submitted it in an anonymous call
     *
     * @param Call              $call     Call of the proposal
     * @param integer           $proposal Uid of the proposal
     * @param integer           $person   Uid of the person
     * @param DateTimeImmutable $now      Time
     *
     * @return void
     *
     * @throws DBALException   If it cannot be written
     * @throws CipherException If the person cannot be encrypted
     * @throws SodiumException If the person cannot be encrypted
     */
    public function join(Call $call, int $proposal, int $person, DateTimeImmutable $now): void
    {
        $this->connectionPool->getConnectionForTable(self::PEOPLE)->insert(self::PEOPLE, [
            'proposal' => $proposal,
            'person' => $call->conceals() ? 0 : $person,
            'identity' => $call->conceals() ? $this->identities->encrypt($person, $proposal) : '',
            'lookup' => $this->identities->lookup($person),
            'role' => ProposalRole::Speaker->value,
            'crdate' => $this->time($call, $now),
        ]);
    }

    /**
     * Remove a further speaker from a proposal
     *
     * @param integer $proposal Uid of the proposal
     * @param integer $person   Uid of the person
     *
     * @return boolean Whether the person was a further speaker of the proposal
     *
     * @throws DBALException If it cannot be read or written
     */
    public function leave(int $proposal, int $person): bool
    {
        $connection = $this->connectionPool->getConnectionForTable(self::PEOPLE);
        $rows = $connection->select(['uid', 'proposal', 'person', 'identity'], self::PEOPLE, [
            'proposal' => $proposal,
            'role' => ProposalRole::Speaker->value,
            'lookup' => $this->identities->lookup($person),
        ])->fetchAllAssociative();
        $left = false;
        foreach ($rows as $row) {
            if ($this->personOf([...$row, 'uid' => $row['proposal'] ?? null]) !== $person) {
                continue;
            }

            $left = $connection->delete(self::PEOPLE, ['uid' => $this->int($row['uid'] ?? null)]) > 0 || $left;
        }

        return $left;
    }

    /**
     * A proposal of a person
     *
     * @param integer $uid    Uid of the proposal
     * @param integer $person Uid of the person
     *
     * @return Proposal|null Proposal, or NULL if the person did not submit or join it
     *
     * @throws DBALException If it cannot be read
     */
    public function find(int $uid, int $person): ?Proposal
    {
        return array_find(
            $this->ofPerson($person),
            static fn(Proposal $proposal): bool => $proposal->uid === $uid,
        );
    }

    /**
     * Person of a stored proposal
     *
     * @param array<string, mixed> $row Proposal with person and identity
     *
     * @return integer|null Uid of the person, or NULL if it is unknown
     */
    private function personOf(array $row): ?int
    {
        $person = $this->int($row['person'] ?? null);
        if ($person > 0) {
            return $person;
        }

        $identity = $row['identity'] ?? null;

        return \is_string($identity) && $identity !== ''
            ? $this->identities->decrypt($identity, $this->int($row['uid'] ?? null))
            : null;
    }

    /**
     * A proposal from a database row
     *
     * @param array<string, mixed> $row  Row
     * @param ProposalRole|null    $role Role of the person who sees it; NULL as the editors see it
     *
     * @return Proposal
     */
    private function proposal(array $row, ?ProposalRole $role): Proposal
    {
        return new Proposal(
            $this->int($row['uid'] ?? null),
            $this->int($row['call_uid'] ?? null),
            $this->int($row['event'] ?? null),
            ProposalStatus::tryFrom($this->text($row['status'] ?? null)) ?? ProposalStatus::Submitted,
            new ProposalData(
                $this->text($row['title'] ?? null),
                $this->text($row['summary'] ?? null),
                $this->text($row['description'] ?? null),
                $this->int($row['duration'] ?? null),
                $this->text($row['attendance_mode'] ?? null),
                $this->text($row['note'] ?? null),
                $this->int($row['revenue'] ?? null) === 1,
                $this->int($row['invoice'] ?? null) === 1,
            ),
            new DateTimeImmutable()->setTimestamp($this->int($row['crdate'] ?? null)),
            $role,
            $this->int($row['language'] ?? null),
            $this->int($row['respond_until'] ?? null) > 0
                ? new DateTimeImmutable()->setTimestamp($this->int($row['respond_until'] ?? null))
                : null,
        );
    }

    /**
     * Time to store for a proposal or its people
     *
     * A call that hides its people stores only the day, as noon UTC, which is the same date in the time zones of
     * Europe and the Americas, so that no time links a proposal to the person who was active at that moment.
     *
     * @param Call              $call Call of the proposal
     * @param DateTimeImmutable $now  Time
     *
     * @return integer Timestamp
     */
    private function time(Call $call, DateTimeImmutable $now): int
    {
        $time = $now->getTimestamp();

        return $call->conceals() ? intdiv($time, 86400) * 86400 + 43200 : $time;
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
