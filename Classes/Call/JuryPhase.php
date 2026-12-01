<?php

/**
 * Phase of the jury of a call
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
 * Phase of the jury of a call
 *
 * Only an anonymous call has a jury. It rates once the call is closed; the meeting begins when all members have
 * finished or its lead starts it, and ends when the lead decides on the order.
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwEvents
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-events
 */
enum JuryPhase: string
{
    /**
     * The call has no jury
     */
    case None = 'none';

    /**
     * The call is not closed yet
     */
    case Waiting = 'waiting';

    /**
     * Each member rates the proposals on their own
     */
    case Rating = 'rating';

    /**
     * The jury agrees on the order of the proposals
     */
    case Meeting = 'meeting';

    /**
     * The order is fixed and the people are revealed
     */
    case Decided = 'decided';
}
