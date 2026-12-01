<?php

/**
 * A call for proposals of an event, with the settings of its template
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
use Tollwerk\TwEvents\Domain\CallKind;
use Tollwerk\TwEvents\Domain\CallSelection;

/**
 * A call for proposals of an event, with the settings of its template
 *
 * An active call is open during its period, without one until it is switched off, and closes when its event starts
 * at the latest. A call of a cancelled event is closed. An anonymous call hides who submits and speaks along until it
 * is revealed, once the jury is done.
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwEvents
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-events
 */
final readonly class Call
{
    /**
     * Constructor
     *
     * @param integer                $uid             Uid of the call
     * @param integer                $event           Uid of the event in the default language
     * @param integer                $pid             Page of the event, where proposals are stored
     * @param integer                $template        Uid of the template in the default language
     * @param string                 $slug            URL segment under the event
     * @param CallKind               $kind            Kind of the proposals
     * @param CallSelection          $selection       How the proposals are selected
     * @param list<integer>          $durations       Durations to choose from, in minutes
     * @param integer                $responseDays    Days to accept a selection
     * @param boolean                $active          Whether the call is switched on
     * @param DateTimeImmutable|null $start           Start, or NULL without one
     * @param DateTimeImmutable|null $end             End, or NULL without one
     * @param DateTimeImmutable|null $eventStart      Start of the event, or NULL without one
     * @param boolean                $remote          Whether workshops may offer remote participation
     * @param integer                $jury            Uid of the group of the jury, or 0
     * @param boolean                $cancelled       Whether the event is cancelled
     * @param DateTimeImmutable|null $revealed        When the people of an anonymous call were revealed; null before
     * @param integer                $lead            Uid of the group that leads the meeting of the jury, or 0
     * @param DateTimeImmutable|null $meeting         When the meeting of the jury began; null before
     * @param DateTimeImmutable|null $decided         When the jury was closed with its order; null before
     * @param DateTimeImmutable|null $selectionClosed When the editors closed the selection; null before
     * @param DateTimeZone|null      $zone            Time zone of the event; NULL for UTC
     * @param DateTimeImmutable|null $eventOver       When the event is over; NULL if it has no start
     */
    public function __construct(
        public int $uid,
        public int $event,
        public int $pid,
        public int $template,
        public string $slug,
        public CallKind $kind,
        public CallSelection $selection,
        public array $durations,
        public int $responseDays,
        public bool $active,
        public ?DateTimeImmutable $start,
        public ?DateTimeImmutable $end,
        public ?DateTimeImmutable $eventStart,
        public bool $remote,
        public int $jury,
        public bool $cancelled = false,
        public ?DateTimeImmutable $revealed = null,
        public int $lead = 0,
        public ?DateTimeImmutable $meeting = null,
        public ?DateTimeImmutable $decided = null,
        public ?DateTimeImmutable $selectionClosed = null,
        public ?DateTimeZone $zone = null,
        public ?DateTimeImmutable $eventOver = null,
    ) {}

    /**
     * Whether people can submit proposals
     *
     * @param DateTimeImmutable $now Time
     *
     * @return boolean
     */
    public function isOpen(DateTimeImmutable $now): bool
    {
        return $this->active
            && !$this->cancelled
            && (!$this->start instanceof DateTimeImmutable || $this->start <= $now)
            && (!$this->end instanceof DateTimeImmutable || $now < $this->end)
            && (!$this->eventStart instanceof DateTimeImmutable || $now < $this->eventStart);
    }

    /**
     * Phase of the call: "open", "upcoming" while its start is ahead, or "closed"
     *
     * @param DateTimeImmutable $now Time
     *
     * @return string
     */
    public function phase(DateTimeImmutable $now): string
    {
        if ($this->isOpen($now)) {
            return 'open';
        }

        $upcoming = $this->active && !$this->cancelled && $this->start instanceof DateTimeImmutable
            && $now < $this->start
            && (!$this->eventStart instanceof DateTimeImmutable || $this->start < $this->eventStart);

        return $upcoming ? 'upcoming' : 'closed';
    }

    /**
     * Next time that the call opens or closes
     *
     * @param DateTimeImmutable $now Time
     *
     * @return DateTimeImmutable|null Time, or NULL if none is ahead or the call is switched off
     */
    public function nextChange(DateTimeImmutable $now): ?DateTimeImmutable
    {
        if (!$this->active || $this->cancelled) {
            return null;
        }

        $times = array_filter(
            [$this->start, $this->end, $this->eventStart],
            static fn(?DateTimeImmutable $time): bool => $time instanceof DateTimeImmutable && $now < $time,
        );

        return $times === [] ? null : min($times);
    }

    /**
     * Whether the call is anonymous, with a jury
     *
     * @return boolean
     */
    public function isAnonymous(): bool
    {
        return $this->selection === CallSelection::Anonymous;
    }

    /**
     * Whether the call hides who submits and speaks along: anonymous and not yet revealed
     *
     * @return boolean
     */
    public function conceals(): bool
    {
        return $this->isAnonymous() && !$this->revealed instanceof DateTimeImmutable;
    }

    /**
     * Phase of the jury of the call
     *
     * @param DateTimeImmutable $now Time
     *
     * @return JuryPhase
     */
    public function juryPhase(DateTimeImmutable $now): JuryPhase
    {
        return match (true) {
            !$this->isAnonymous() => JuryPhase::None,
            $this->decided instanceof DateTimeImmutable => JuryPhase::Decided,
            $this->meeting instanceof DateTimeImmutable => JuryPhase::Meeting,
            $this->phase($now) === 'closed' => JuryPhase::Rating,
            default => JuryPhase::Waiting,
        };
    }

    /**
     * Whether the event is over: then its proposals and its jury are no longer shown to the people, only kept
     *
     * @param DateTimeImmutable $now Time
     *
     * @return boolean
     */
    public function isEventOver(DateTimeImmutable $now): bool
    {
        return $this->eventOver instanceof DateTimeImmutable && $now >= $this->eventOver;
    }

    /**
     * Whether a proposal asks about remote participation: only workshops, and only if the call allows it
     *
     * @return boolean
     */
    public function asksForRemote(): bool
    {
        return $this->remote && $this->kind === CallKind::Workshop;
    }
}
