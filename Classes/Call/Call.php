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
use Tollwerk\TwEvents\Domain\CallKind;
use Tollwerk\TwEvents\Domain\CallSelection;

/**
 * A call for proposals of an event, with the settings of its template
 *
 * An active call is open during its period, without one until it is switched off, and closes when its event starts
 * at the latest.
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
     * @param integer                $uid          Uid of the call
     * @param integer                $event        Uid of the event in the default language
     * @param integer                $pid          Page of the event, where proposals are stored
     * @param integer                $template     Uid of the template in the default language
     * @param string                 $slug         URL segment under the event
     * @param CallKind               $kind         Kind of the proposals
     * @param CallSelection          $selection    How the proposals are selected
     * @param list<integer>          $durations    Durations to choose from, in minutes
     * @param integer                $responseDays Days to accept a selection
     * @param boolean                $active       Whether the call is switched on
     * @param DateTimeImmutable|null $start        Start, or NULL without one
     * @param DateTimeImmutable|null $end          End, or NULL without one
     * @param DateTimeImmutable|null $eventStart   Start of the event, or NULL without one
     * @param boolean                $remote       Whether workshops may offer remote participation
     * @param integer                $jury         Uid of the group of the jury, or 0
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
            && (!$this->start instanceof DateTimeImmutable || $this->start <= $now)
            && (!$this->end instanceof DateTimeImmutable || $now < $this->end)
            && (!$this->eventStart instanceof DateTimeImmutable || $now < $this->eventStart);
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
     * Whether a proposal asks about remote participation: only workshops, and only if the call allows it
     *
     * @return boolean
     */
    public function asksForRemote(): bool
    {
        return $this->remote && $this->kind === CallKind::Workshop;
    }
}
