<?php

/**
 * Selection of the proposals of a call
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
 * Selection of the proposals of a call
 *
 * In an open call, the editors choose from the proposals. In an anonymous call, a jury rates them without knowing who
 * submitted them, and the editors follow its ranking.
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwEvents
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-events
 */
enum CallSelection: string
{
    case Open = 'open';
    case Anonymous = 'anonymous';

    /**
     * Label of the selection in the backend
     *
     * @return string Reference to the label
     */
    public function label(): string
    {
        return 'tw_events.db:tx_twevents_call_template.selection.' . $this->value;
    }
}
