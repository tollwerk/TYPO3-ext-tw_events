<?php

/**
 * A proposal for a session, as one of its people sees it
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

/**
 * A proposal for a session, as one of its people sees it
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwEvents
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-events
 */
final readonly class Proposal
{
    /**
     * Constructor
     *
     * @param integer                $uid          Uid
     * @param integer                $call         Uid of the call
     * @param integer                $event        Uid of the event
     * @param ProposalStatus         $status       Status
     * @param ProposalData           $data         What the person entered
     * @param DateTimeImmutable      $submittedAt  When the person submitted it
     * @param ProposalRole|null      $role         Role of the person who sees it; NULL as the editors see it
     * @param integer                $language     Language of the site at the submission, for the mails
     * @param DateTimeImmutable|null $respondUntil Until when the person who submitted it confirms, once selected
     */
    public function __construct(
        public int $uid,
        public int $call,
        public int $event,
        public ProposalStatus $status,
        public ProposalData $data,
        public DateTimeImmutable $submittedAt,
        public ?ProposalRole $role = null,
        public int $language = 0,
        public ?DateTimeImmutable $respondUntil = null,
    ) {}

    /**
     * Whether the person can still change the proposal: the person who submitted it, in an anonymous call while the
     * call is open, in an open call until the editors decide
     *
     * @param Call              $call Call of the proposal
     * @param DateTimeImmutable $now  Time
     *
     * @return boolean
     */
    public function isEditable(Call $call, DateTimeImmutable $now): bool
    {
        return $this->isWithdrawable() && (!$call->isAnonymous() || $call->isOpen($now));
    }

    /**
     * Whether the person can still withdraw the proposal: the person who submitted it, until the editors decide
     *
     * @return boolean
     */
    public function isWithdrawable(): bool
    {
        return $this->role === ProposalRole::Submitter && $this->status === ProposalStatus::Submitted;
    }

    /**
     * Whether the person can still confirm or decline the proposal: the person who submitted it, once the editors
     * selected it, until the deadline
     *
     * @param DateTimeImmutable $now Time
     *
     * @return boolean
     */
    public function canAnswer(DateTimeImmutable $now): bool
    {
        return $this->role === ProposalRole::Submitter
            && $this->status === ProposalStatus::Selected
            && $this->respondUntil instanceof DateTimeImmutable
            && $now <= $this->respondUntil;
    }

    /**
     * Whether the person can still step back from the proposal: a further speaker, until the editors decide
     *
     * @return boolean
     */
    public function canStepBack(): bool
    {
        return $this->role === ProposalRole::Speaker && $this->status === ProposalStatus::Submitted;
    }
}
