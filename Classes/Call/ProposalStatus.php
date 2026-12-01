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
 * A proposal is submitted until the person withdraws it or the editors decide: they select it, pass over it after the
 * jury or turn it down in an open call. The person who submitted a selected proposal confirms or declines it until the
 * deadline, or it expires. Closing the selection marks every proposal that is still submitted as not selected.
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
     * The editors told the people; the person who submitted it confirms until the deadline
     */
    case Selected = 'selected';

    /**
     * The person who submitted it confirmed in time
     */
    case Confirmed = 'confirmed';

    /**
     * The person who submitted it declined
     */
    case Declined = 'declined';

    /**
     * Nobody confirmed until the deadline
     */
    case Expired = 'expired';

    /**
     * The editors passed over it after the jury, without a mail
     */
    case Skipped = 'skipped';

    /**
     * The editors turned it down in an open call
     */
    case Rejected = 'rejected';

    /**
     * The selection is closed without it
     */
    case Unselected = 'unselected';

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
