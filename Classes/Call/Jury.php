<?php

/**
 * Members, ratings and ranking of the jury of an anonymous call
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
use InvalidArgumentException;
use RuntimeException;
use Tollwerk\TwAccounts\Person\Accounts;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Context\Exception\AspectNotFoundException;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;

/**
 * Members, ratings and ranking of the jury of an anonymous call
 *
 * Members of the jury are the website users in the group the call names. Each rates every proposal on their own and
 * sees only their own ratings, until they finish; then they see the ratings and notes of all. The jury sees only the
 * contents of the proposals, never their people.
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwEvents
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-events
 */
final readonly class Jury
{
    /**
     * Table of the ratings
     *
     * @var string
     */
    public const string RATINGS = 'tx_twevents_rating';

    /**
     * Table of the members who finished
     *
     * @var string
     */
    public const string JURORS = 'tx_twevents_juror';

    /**
     * Constructor
     *
     * @param ConnectionPool $connectionPool Database
     * @param Proposals      $proposals      Proposals
     * @param Accounts       $accounts       Accounts, for the names of the members
     */
    public function __construct(
        private ConnectionPool $connectionPool,
        private Proposals $proposals,
        private Accounts $accounts,
    ) {}

    /**
     * Whether a person with these groups is a member of the jury of a call
     *
     * @param Call          $call   Call
     * @param list<integer> $groups Uids of the groups of the person
     *
     * @return boolean
     */
    public function isMember(Call $call, array $groups): bool
    {
        return $call->isAnonymous() && $call->jury > 0 && \in_array($call->jury, $groups, true);
    }

    /**
     * Uids of the groups of the signed-in person
     *
     * @param Context $context Context of the request
     *
     * @return list<integer>
     *
     * @throws AspectNotFoundException If the groups of the person are unknown
     */
    public static function groups(Context $context): array
    {
        $groups = $context->getPropertyFromAspect('frontend.user', 'groupIds', []);
        $groups = \is_array($groups) ? $groups : [];

        return array_values(array_filter(
            array_map(static fn(mixed $group): int => is_numeric($group) ? (int) $group : 0, $groups),
            static fn(int $group): bool => $group > 0,
        ));
    }

    /**
     * Whether a person with these groups leads the meeting of the jury of a call
     *
     * @param Call          $call   Call
     * @param list<integer> $groups Uids of the groups of the person
     *
     * @return boolean
     */
    public function isLead(Call $call, array $groups): bool
    {
        return $call->isAnonymous() && $call->lead > 0 && \in_array($call->lead, $groups, true);
    }

    /**
     * Members of the jury of a call
     *
     * @param Call $call Call
     *
     * @return list<integer> Uids of the website users
     *
     * @throws DBALException If they cannot be read
     * @throws InvalidArgumentException If the group cannot be searched for
     * @throws RuntimeException If the database cannot search the list of groups
     */
    public function members(Call $call): array
    {
        if ($call->jury <= 0) {
            return [];
        }

        $query = $this->connectionPool->getQueryBuilderForTable('fe_users');
        $uids = $query->select('uid')->from('fe_users')
            ->where($query->expr()->inSet('usergroup', (string) $call->jury))
            ->orderBy('uid')
            ->executeQuery()
            ->fetchFirstColumn();

        return array_map($this->int(...), $uids);
    }

    /**
     * Proposals the jury rates: all but the withdrawn, in the order of the meeting and then as submitted
     *
     * @param Call $call Call
     *
     * @return list<Proposal>
     *
     * @throws DBALException If they cannot be read
     */
    public function proposals(Call $call): array
    {
        return $this->proposals->ofCall($call);
    }

    /**
     * Rating of a proposal by a member
     *
     * @param integer $proposal Uid of the proposal
     * @param integer $person   Uid of the member
     *
     * @return Rating|null Rating, or NULL if the member has not rated it yet
     *
     * @throws DBALException If it cannot be read
     */
    public function rating(int $proposal, int $person): ?Rating
    {
        $row = $this->connectionPool->getConnectionForTable(self::RATINGS)
            ->select(['*'], self::RATINGS, ['proposal' => $proposal, 'person' => $person])
            ->fetchAssociative();

        return \is_array($row) ? $this->ratingOf($row) : null;
    }

    /**
     * Rate a proposal, while the jury rates and the member has not finished
     *
     * @param Call              $call     Call
     * @param Proposal          $proposal Proposal of the call
     * @param integer           $person   Uid of the member
     * @param Rating            $rating   Rating
     * @param DateTimeImmutable $now      Time
     *
     * @return boolean Whether the rating was stored
     *
     * @throws DBALException If it cannot be read or written
     */
    public function rate(Call $call, Proposal $proposal, int $person, Rating $rating, DateTimeImmutable $now): bool
    {
        if (
            $call->juryPhase($now) !== JuryPhase::Rating
            || $proposal->call !== $call->uid
            || $proposal->status === ProposalStatus::Withdrawn
            || !$rating->isValid()
            || $this->hasFinished($call, $person)
        ) {
            return false;
        }

        $connection = $this->connectionPool->getConnectionForTable(self::RATINGS);
        $values = [
            'rating' => $rating->rating,
            'axis_x' => $rating->x,
            'axis_y' => $rating->y,
            'note' => trim($rating->note),
            'tstamp' => $now->getTimestamp(),
        ];
        $where = ['proposal' => $proposal->uid, 'person' => $person];
        if ($connection->update(self::RATINGS, $values, $where) === 0) {
            $connection->insert(self::RATINGS, [...$where, ...$values, 'crdate' => $now->getTimestamp()]);
        }

        return true;
    }

    /**
     * Whether a member has finished rating the proposals of a call
     *
     * @param Call    $call   Call
     * @param integer $person Uid of the member
     *
     * @return boolean
     *
     * @throws DBALException If it cannot be read
     */
    public function hasFinished(Call $call, int $person): bool
    {
        return $this->connectionPool->getConnectionForTable(self::JURORS)
            ->count('uid', self::JURORS, ['call_uid' => $call->uid, 'person' => $person]) > 0;
    }

    /**
     * Members who have finished rating
     *
     * @param Call $call Call
     *
     * @return list<integer> Uids of the members
     *
     * @throws DBALException If they cannot be read
     */
    public function finished(Call $call): array
    {
        $uids = $this->connectionPool->getConnectionForTable(self::JURORS)
            ->select(['person'], self::JURORS, ['call_uid' => $call->uid])
            ->fetchFirstColumn();

        return array_map($this->int(...), $uids);
    }

    /**
     * The proposals of a call with the ratings a person may see
     *
     * With only the own ratings, the list follows them, the best first; with all ratings, it follows their mean
     * until the meeting, and the order of the meeting from then on.
     *
     * @param Call              $call   Call
     * @param integer           $person Uid of the person who looks; 0 for none
     * @param boolean           $all    Whether the person sees the ratings of all members
     * @param DateTimeImmutable $now    Time
     *
     * @return list<array{proposal: Proposal, own: Rating|null, mean: float|null, x: float|null, y: float|null,
     *     lowest: integer|null, highest: integer|null, count: integer}>
     *
     * @throws DBALException If they cannot be read
     */
    public function ranking(Call $call, int $person, bool $all, DateTimeImmutable $now): array
    {
        $proposals = $this->proposals($call);
        $ratings = $this->ratings($proposals);
        $ranking = [];
        foreach ($proposals as $proposal) {
            $own = $ratings[$proposal->uid][$person] ?? null;
            $counted = $all ? $ratings[$proposal->uid] ?? [] : array_filter([$own]);
            $values = array_map(static fn(Rating $rating): int => $rating->rating, $counted);
            $ranking[] = [
                'proposal' => $proposal,
                'own' => $own,
                'mean' => $this->mean($values),
                'x' => $this->mean(array_map(static fn(Rating $rating): int => $rating->x, $counted)),
                'y' => $this->mean(array_map(static fn(Rating $rating): int => $rating->y, $counted)),
                'lowest' => $values === [] ? null : min($values),
                'highest' => $values === [] ? null : max($values),
                'count' => \count($values),
            ];
        }

        if (\in_array($call->juryPhase($now), [JuryPhase::Meeting, JuryPhase::Decided], true)) {
            return $ranking;
        }

        // Unrated proposals go last; equal ones stay in the order they were submitted
        usort($ranking, static fn(array $one, array $other): int => ($other['mean'] ?? 0) <=> ($one['mean'] ?? 0));

        return $ranking;
    }

    /**
     * Notes of the members on a proposal, with their names
     *
     * @param Proposal $proposal Proposal
     *
     * @return list<array{name: string, note: string}>
     *
     * @throws DBALException If they cannot be read
     */
    public function notes(Proposal $proposal): array
    {
        $rows = $this->connectionPool->getConnectionForTable(self::RATINGS)
            ->select(['person', 'note'], self::RATINGS, ['proposal' => $proposal->uid], [], ['uid' => 'ASC'])
            ->fetchAllAssociative();
        $notes = [];
        foreach ($rows as $row) {
            $note = trim(Accounts::text($row['note'] ?? null));
            if ($note === '') {
                continue;
            }

            $person = is_numeric($row['person'] ?? null) ? (int) $row['person'] : 0;
            $notes[] = ['name' => Accounts::name($this->accounts->person($person)), 'note' => $note];
        }

        return $notes;
    }

    /**
     * Ratings of proposals by proposal and member
     *
     * @param list<Proposal> $proposals Proposals
     *
     * @return array<integer, array<integer, Rating>>
     *
     * @throws DBALException If they cannot be read
     */
    private function ratings(array $proposals): array
    {
        if ($proposals === []) {
            return [];
        }

        $query = $this->connectionPool->getQueryBuilderForTable(self::RATINGS);
        $rows = $query->select('*')->from(self::RATINGS)
            ->where($query->expr()->in('proposal', $query->createNamedParameter(
                array_map(static fn(Proposal $proposal): int => $proposal->uid, $proposals),
                Connection::PARAM_INT_ARRAY,
            )))
            ->executeQuery()
            ->fetchAllAssociative();
        $ratings = [];
        foreach ($rows as $row) {
            $proposal = is_numeric($row['proposal'] ?? null) ? (int) $row['proposal'] : 0;
            $person = is_numeric($row['person'] ?? null) ? (int) $row['person'] : 0;
            $ratings[$proposal][$person] = $this->ratingOf($row);
        }

        return $ratings;
    }

    /**
     * Rating of a stored row
     *
     * @param array<string, mixed> $row Row
     *
     * @return Rating
     */
    private function ratingOf(array $row): Rating
    {
        $int = static fn(mixed $value): int => is_numeric($value) ? (int) $value : 0;

        return new Rating(
            $int($row['rating'] ?? null),
            $int($row['axis_x'] ?? null),
            $int($row['axis_y'] ?? null),
            Accounts::text($row['note'] ?? null),
        );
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
     * Mean of values
     *
     * @param array<integer> $values Values
     *
     * @return float|null Mean, or NULL without values
     */
    private function mean(array $values): ?float
    {
        return $values === [] ? null : array_sum($values) / \count($values);
    }
}
