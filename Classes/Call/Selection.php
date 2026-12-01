<?php

/**
 * The selection of the proposals of a call: the editors select, pass over and turn down, the people answer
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
use TYPO3\CMS\Core\Database\ConnectionPool;

/**
 * The selection of the proposals of a call: the editors select, pass over and turn down, the people answer
 *
 * The editors decide in an open call at any time, in an anonymous call once its jury is closed, and then go down its
 * order. Selecting tells the people of a proposal and gives the person who submitted it until the end of the day of
 * the deadline of the template to confirm; without an answer, the proposal expires, its people hear that it is too
 * late, and the editors select the next one. In an anonymous call, the editors pass over a proposal without a mail;
 * in an open call, they turn it down with one. Once no deadline runs, they close the selection: every proposal that is
 * still submitted is not selected, and its people hear so. Nothing is decided twice.
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwEvents
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-events
 */
final readonly class Selection
{
    /**
     * Constructor
     *
     * @param Proposals      $proposals      Proposals
     * @param Calls          $calls          Calls, for the calls of expired proposals
     * @param SelectionMails $mails          Mails about the selection
     * @param ConnectionPool $connectionPool Database
     * @param Takeover       $takeover       Takeover of confirmed proposals as sessions
     */
    public function __construct(
        private Proposals $proposals,
        private Calls $calls,
        private SelectionMails $mails,
        private ConnectionPool $connectionPool,
        private Takeover $takeover,
    ) {}

    /**
     * Whether the editors can decide on the proposals of a call: in an open call at any time, in an anonymous call
     * once its jury is closed, and until the selection is closed
     *
     * @param Call              $call Call
     * @param DateTimeImmutable $now  Time
     *
     * @return boolean
     */
    public function isDeciding(Call $call, DateTimeImmutable $now): bool
    {
        return !$call->selectionClosed instanceof DateTimeImmutable
            && (!$call->isAnonymous() || $call->juryPhase($now) === JuryPhase::Decided);
    }

    /**
     * Select a submitted proposal and ask the person who submitted it to confirm until the deadline
     *
     * @param Call              $call     Call
     * @param Proposal          $proposal Proposal of the call
     * @param DateTimeImmutable $now      Time
     *
     * @return boolean Whether it was selected
     *
     * @throws DBALException If it cannot be written
     */
    public function select(Call $call, Proposal $proposal, DateTimeImmutable $now): bool
    {
        $until = $this->deadline($call, $now);

        return $this->decide($call, $proposal, ProposalStatus::Submitted, ProposalStatus::Selected, $now, [
            'respond_until' => $until->getTimestamp(),
        ]) && $this->told('selected', $call, $proposal->uid);
    }

    /**
     * Pass over a submitted proposal of an anonymous call, without a mail
     *
     * @param Call              $call     Anonymous call
     * @param Proposal          $proposal Proposal of the call
     * @param DateTimeImmutable $now      Time
     *
     * @return boolean Whether it was passed over
     *
     * @throws DBALException If it cannot be written
     */
    public function skip(Call $call, Proposal $proposal, DateTimeImmutable $now): bool
    {
        return $call->isAnonymous()
            && $this->decide($call, $proposal, ProposalStatus::Submitted, ProposalStatus::Skipped, $now);
    }

    /**
     * Turn down a submitted proposal of an open call, and tell its people
     *
     * @param Call              $call     Open call
     * @param Proposal          $proposal Proposal of the call
     * @param DateTimeImmutable $now      Time
     *
     * @return boolean Whether it was turned down
     *
     * @throws DBALException If it cannot be written
     */
    public function reject(Call $call, Proposal $proposal, DateTimeImmutable $now): bool
    {
        return !$call->isAnonymous()
            && $this->decide($call, $proposal, ProposalStatus::Submitted, ProposalStatus::Rejected, $now)
            && $this->told('rejected', $call, $proposal->uid);
    }

    /**
     * Confirm or decline a selected proposal as the person who submitted it, until the deadline; a confirmed proposal
     * becomes a hidden session of its event
     *
     * @param Call              $call     Call
     * @param Proposal          $proposal Own proposal, as the person sees it
     * @param boolean           $confirm  Whether the person confirms
     * @param DateTimeImmutable $now      Time
     *
     * @return boolean Whether the answer counted
     *
     * @throws DBALException If it cannot be written
     */
    public function answer(Call $call, Proposal $proposal, bool $confirm, DateTimeImmutable $now): bool
    {
        if (!$proposal->canAnswer($now) || $proposal->call !== $call->uid) {
            return false;
        }

        $to = $confirm ? ProposalStatus::Confirmed : ProposalStatus::Declined;
        if (!$this->proposals->move($call, $proposal->uid, ProposalStatus::Selected, $to, [], $now)) {
            return false;
        }

        $stored = $this->proposals->get($proposal->uid);
        if ($confirm && $stored instanceof Proposal) {
            $this->takeover->session($call, $stored, $now);
        }

        return $this->told($confirm ? 'confirmed' : 'declined', $call, $proposal->uid);
    }

    /**
     * Let the selected proposals whose deadline passed expire, and tell their people and the editors
     *
     * @param DateTimeImmutable $now Time
     *
     * @return integer How many expired
     *
     * @throws DBALException If they cannot be read or written
     */
    public function expire(DateTimeImmutable $now): int
    {
        $expired = 0;
        foreach ($this->proposals->expired($now) as $proposal) {
            $call = $this->calls->find($proposal->call);
            if (!$call instanceof Call) {
                continue;
            }

            $from = ProposalStatus::Selected;
            if (!$this->proposals->move($call, $proposal->uid, $from, ProposalStatus::Expired, [], $now)) {
                continue;
            }

            $this->told('expired', $call, $proposal->uid);
            ++$expired;
        }

        return $expired;
    }

    /**
     * Whether the editors can close the selection of a call: while they decide, once the call is closed and no
     * deadline runs
     *
     * @param Call              $call Call
     * @param DateTimeImmutable $now  Time
     *
     * @return boolean
     *
     * @throws DBALException If the proposals cannot be read
     */
    public function canClose(Call $call, DateTimeImmutable $now): bool
    {
        return $this->isDeciding($call, $now) && !$call->isOpen($now) && array_all(
            $this->proposals->ofCall($call),
            static fn(Proposal $proposal): bool => $proposal->status !== ProposalStatus::Selected,
        );
    }

    /**
     * Close the selection of a call: every proposal that is still submitted is not selected, and its people hear so
     *
     * @param Call              $call Call
     * @param DateTimeImmutable $now  Time
     *
     * @return integer|null How many proposals were not selected, or NULL if the selection cannot be closed
     *
     * @throws DBALException If they cannot be read or written
     */
    public function close(Call $call, DateTimeImmutable $now): ?int
    {
        if (!$this->canClose($call, $now)) {
            return null;
        }

        $closed = $this->connectionPool->getConnectionForTable('tx_twevents_call')->update(
            'tx_twevents_call',
            ['selection_closed' => $now->getTimestamp()],
            ['uid' => $call->uid, 'selection_closed' => 0],
        );
        if ($closed !== 1) {
            return null;
        }

        $unselected = 0;
        foreach ($this->proposals->ofCall($call) as $proposal) {
            $moved = $this->proposals->move(
                $call,
                $proposal->uid,
                ProposalStatus::Submitted,
                ProposalStatus::Unselected,
                [],
                $now,
            );
            if (!$moved) {
                continue;
            }

            $this->told('unselected', $call, $proposal->uid);
            ++$unselected;
        }

        return $unselected;
    }

    /**
     * Decide on a proposal of a call while the editors decide
     *
     * @param Call                   $call     Call
     * @param Proposal               $proposal Proposal of the call
     * @param ProposalStatus         $from     Status it must have
     * @param ProposalStatus         $to       New status
     * @param DateTimeImmutable      $now      Time
     * @param array<string, integer> $columns  Further columns to write
     *
     * @return boolean Whether it was decided
     *
     * @throws DBALException If it cannot be written
     */
    private function decide(
        Call $call,
        Proposal $proposal,
        ProposalStatus $from,
        ProposalStatus $to,
        DateTimeImmutable $now,
        array $columns = [],
    ): bool {
        return $proposal->call === $call->uid
            && $this->isDeciding($call, $now)
            && $this->proposals->move($call, $proposal->uid, $from, $to, $columns, $now);
    }

    /**
     * Tell the people of a proposal, as it is stored now, of a decision
     *
     * @param string  $decision Decision
     * @param Call    $call     Call
     * @param integer $proposal Uid of the proposal
     *
     * @return true Always, as a failed mail does not undo the decision
     *
     * @throws DBALException If the proposal cannot be read
     */
    private function told(string $decision, Call $call, int $proposal): bool
    {
        $stored = $this->proposals->get($proposal);
        if ($stored instanceof Proposal) {
            $this->mails->send($decision, $call, $stored);
        }

        return true;
    }

    /**
     * The deadline to confirm: the end of the day, in the time zone of the event, after the days of the template
     *
     * @param Call              $call Call
     * @param DateTimeImmutable $now  Time
     *
     * @return DateTimeImmutable
     */
    private function deadline(Call $call, DateTimeImmutable $now): DateTimeImmutable
    {
        $days = max(1, $call->responseDays);

        $local = $now->setTimezone($call->zone ?? new DateTimeZone('UTC'));

        return $local->setDate((int) $local->format('Y'), (int) $local->format('n'), (int) $local->format('j') + $days)
            ->setTime(23, 59, 59);
    }
}
