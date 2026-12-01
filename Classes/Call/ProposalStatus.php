<?php

/**
 * Status of a proposal for a session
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

/**
 * Status of a proposal for a session
 *
 * A proposal is submitted until the person withdraws it or the editors decide. The statuses after the decision come
 * with the selection: selected, accepted, declined, skipped, rejected and not selected.
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwEvents
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-events
 */
enum ProposalStatus: string
{
    case Submitted = 'submitted';
    case Withdrawn = 'withdrawn';

    /**
     * Label of the status in the backend
     *
     * @return string Reference to the label
     */
    public function label(): string
    {
        return 'tw_events.db:tx_twevents_proposal.status.' . $this->value;
    }
}
