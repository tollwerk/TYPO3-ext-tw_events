<?php

/**
 * Kind of a named point in time of an event
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwEvents
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-events
 */

declare(strict_types=1);

namespace Tollwerk\TwEvents\Domain;

/**
 * Kind of a named point in time of an event
 *
 * Content of an event page shows relative to these points in time, for example from the start of ticket sales until
 * the start of the event. A kind names the same point in time at every event, so content keeps its visibility when an
 * editor copies the page of one event for the next. A point in time of its own kind has a name and stays at its event.
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwEvents
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-events
 */
enum MilestoneKind: string
{
    case Announcement = 'announcement';
    case Tickets = 'tickets';
    case CallForProposals = 'call_for_proposals';
    case CallForWorkshops = 'call_for_workshops';
    case Custom = 'custom';

    /**
     * Label of the kind in the backend
     *
     * @return string Reference to the label
     */
    public function label(): string
    {
        return 'tw_events.db:tx_twevents_milestone.kind.' . $this->value;
    }

    /**
     * Whether the kind lasts from a start to an end; an announcement only happens
     *
     * @return boolean Whether the kind has an end
     */
    public function hasEnd(): bool
    {
        return $this !== self::Announcement;
    }
}
