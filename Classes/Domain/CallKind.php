<?php

/**
 * Kind of a call for proposals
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
 * Kind of a call for proposals
 *
 * A call asks for talks or for workshops. An accepted proposal becomes a session of the same type, and the period of
 * the call is the named point in time of its kind at its event.
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwEvents
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-events
 */
enum CallKind: string
{
    case Talk = 'talk';
    case Workshop = 'workshop';

    /**
     * Label of the kind in the backend
     *
     * @return string Reference to the label
     */
    public function label(): string
    {
        return 'tw_events.db:tx_twevents_call_template.kind.' . $this->value;
    }

    /**
     * Named point in time that the period of a call of this kind gives
     *
     * @return MilestoneKind
     */
    public function milestone(): MilestoneKind
    {
        return match ($this) {
            self::Talk => MilestoneKind::CallForProposals,
            self::Workshop => MilestoneKind::CallForWorkshops,
        };
    }
}
