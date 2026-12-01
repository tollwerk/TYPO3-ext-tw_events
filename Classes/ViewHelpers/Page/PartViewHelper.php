<?php

/**
 * Returns the heading of the part of the event the page shows, such as a call
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwEvents
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-events
 */

declare(strict_types=1);

namespace Tollwerk\TwEvents\ViewHelpers\Page;

use Tollwerk\TwEvents\Page\ShownEvent;
use TYPO3Fluid\Fluid\Core\ViewHelper\AbstractViewHelper;

/**
 * Returns the heading of the part of the event the page shows, such as a call
 *
 * The content of the page must be rendered before, since the views of an event set it.
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwEvents
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-events
 */
final class PartViewHelper extends AbstractViewHelper
{
    /**
     * Constructor
     *
     * @param ShownEvent $shownEvent Event and session the page shows
     */
    public function __construct(private readonly ShownEvent $shownEvent) {}

    /**
     * Return the heading
     *
     * @return string Heading, or an empty string if the page shows the event itself or a session
     */
    public function render(): string
    {
        return $this->shownEvent->getPart();
    }
}
