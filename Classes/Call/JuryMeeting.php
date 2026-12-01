<?php

/**
 * How the jury of an anonymous call finishes rating, meets and decides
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
use TYPO3\CMS\Core\Database\ConnectionPool;

/**
 * How the jury of an anonymous call finishes rating, meets and decides
 *
 * A member who finishes cannot rate again and sees the ratings of all. When the last member finishes, or the lead
 * starts it, the meeting begins: the proposals get their places by the mean of their ratings, and the lead moves them
 * up and down while the jury talks. Deciding fixes the order and reveals the people of the call.
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwEvents
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-events
 */
final readonly class JuryMeeting
{
    /**
     * Constructor
     *
     * @param ConnectionPool $connectionPool Database
     * @param Jury           $jury           Members and ratings
     * @param Proposals      $proposals      Proposals, to reveal their people
     */
    public function __construct(
        private ConnectionPool $connectionPool,
        private Jury $jury,
        private Proposals $proposals,
    ) {}

    /**
     * Finish rating as a member, and begin the meeting once all members have finished
     *
     * @param Call              $call   Call
     * @param integer           $person Uid of the member
     * @param DateTimeImmutable $now    Time
     *
     * @return boolean Whether the member finished now
     *
     * @throws DBALException If the jury cannot be read or written
     * @throws InvalidArgumentException If the group of the jury cannot be searched for
     * @throws RuntimeException If the database cannot search the lists of groups
     */
    public function finish(Call $call, int $person, DateTimeImmutable $now): bool
    {
        $members = $this->jury->members($call);
        if (
            $call->juryPhase($now) !== JuryPhase::Rating
            || !\in_array($person, $members, true)
            || $this->jury->hasFinished($call, $person)
        ) {
            return false;
        }

        $this->connectionPool->getConnectionForTable(Jury::JURORS)->insert(Jury::JURORS, [
            'call_uid' => $call->uid,
            'person' => $person,
            'finished' => $now->getTimestamp(),
        ]);
        if (array_diff($members, $this->jury->finished($call)) === []) {
            $this->start($call, $now);
        }

        return true;
    }

    /**
     * Begin the meeting: the proposals get their places by the mean of all ratings
     *
     * @param Call              $call Call
     * @param DateTimeImmutable $now  Time
     *
     * @return boolean Whether the meeting began now
     *
     * @throws DBALException If the proposals cannot be read or written
     */
    public function start(Call $call, DateTimeImmutable $now): bool
    {
        if ($call->juryPhase($now) !== JuryPhase::Rating) {
            return false;
        }

        $connection = $this->connectionPool->getConnectionForTable('tx_twevents_call');

        return $connection->transactional(function () use ($connection, $call, $now): bool {
            $started = $connection->update(
                'tx_twevents_call',
                ['meeting' => $now->getTimestamp()],
                ['uid' => $call->uid, 'meeting' => 0],
            );
            if ($started === 0) {
                return false;
            }

            $place = 0;
            foreach ($this->jury->ranking($call, 0, true, $now) as $entry) {
                $this->place($entry['proposal']->uid, ++$place);
            }

            return true;
        });
    }

    /**
     * Move a proposal one place up or down during the meeting
     *
     * @param Call              $call     Call
     * @param integer           $proposal Uid of the proposal
     * @param boolean           $up       Whether it moves up, to a better place
     * @param DateTimeImmutable $now      Time
     *
     * @return boolean Whether it moved
     *
     * @throws DBALException If the proposals cannot be read or written
     */
    public function move(Call $call, int $proposal, bool $up, DateTimeImmutable $now): bool
    {
        if ($call->juryPhase($now) !== JuryPhase::Meeting) {
            return false;
        }

        $order = array_map(static fn(Proposal $entry): int => $entry->uid, $this->jury->proposals($call));
        $index = array_search($proposal, $order, true);
        $other = $index === false ? null : $order[$up ? $index - 1 : $index + 1] ?? null;
        if ($index === false || $other === null) {
            return false;
        }

        $this->place($proposal, $up ? $index : $index + 2);
        $this->place($other, $up ? $index + 1 : $index + 1);

        return true;
    }

    /**
     * Close the jury with its order and reveal the people of the call
     *
     * @param Call              $call Call
     * @param DateTimeImmutable $now  Time
     *
     * @return boolean Whether the jury was closed now
     *
     * @throws DBALException If the call or its proposals cannot be read or written
     */
    public function decide(Call $call, DateTimeImmutable $now): bool
    {
        if ($call->juryPhase($now) !== JuryPhase::Meeting) {
            return false;
        }

        $decided = $this->connectionPool->getConnectionForTable('tx_twevents_call')->update(
            'tx_twevents_call',
            ['decided' => $now->getTimestamp()],
            ['uid' => $call->uid, 'decided' => 0],
        );
        if ($decided === 0) {
            return false;
        }

        $this->proposals->reveal($call, $now);

        return true;
    }

    /**
     * Give a proposal its place
     *
     * @param integer $proposal Uid of the proposal
     * @param integer $place    Place, from 1
     *
     * @return void
     *
     * @throws DBALException If it cannot be written
     */
    private function place(int $proposal, int $place): void
    {
        $this->connectionPool->getConnectionForTable('tx_twevents_proposal')
            ->update('tx_twevents_proposal', ['jury_rank' => $place], ['uid' => $proposal]);
    }
}
