<?php

/**
 * Event and session the page shows
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwEvents
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-events
 */

declare(strict_types=1);

namespace Tollwerk\TwEvents\Page;

use Tollwerk\TwEvents\Domain\Model\Event;
use Tollwerk\TwEvents\Domain\Model\Session;

/**
 * Event and session the page shows
 *
 * The views of an event set them, so the templates of the page can show the event outside of the plugin, such as in
 * the banner. A page may also show another part of the event under a heading of its own, such as a call; then the
 * part, not the event, is the subject of the page.
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwEvents
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-events
 */
final class ShownEvent
{
    /**
     * Event
     *
     * @var Event|null
     */
    private ?Event $event = null;

    /**
     * Session
     *
     * @var Session|null
     */
    private ?Session $session = null;

    /**
     * Heading of another part of the event that the page shows, such as a call
     *
     * @var string
     */
    private string $part = '';

    /**
     * Show an event, or a session of it
     *
     * @param Event        $event   Event
     * @param Session|null $session Session
     *
     * @return void
     */
    public function show(Event $event, ?Session $session = null): void
    {
        $this->event = $event;
        $this->session = $session;
        $this->part = '';
    }

    /**
     * Show a part of an event under a heading of its own, such as a call
     *
     * @param Event  $event   Event
     * @param string $heading Heading of the part
     *
     * @return void
     */
    public function showPart(Event $event, string $heading): void
    {
        $this->event = $event;
        $this->session = null;
        $this->part = $heading;
    }

    /**
     * Heading of the part of the event that the page shows
     *
     * @return string Heading, or an empty string if the page shows the event or a session
     */
    public function getPart(): string
    {
        return $this->part;
    }

    /**
     * Event the page shows
     *
     * @return Event|null Event, or NULL if the page shows none
     */
    public function getEvent(): ?Event
    {
        return $this->event;
    }

    /**
     * Session the page shows
     *
     * @return Session|null Session, or NULL if the page shows none
     */
    public function getSession(): ?Session
    {
        return $this->session;
    }

    /**
     * Forget the event and the session, for the next page
     *
     * @return void
     */
    public function reset(): void
    {
        $this->event = null;
        $this->session = null;
        $this->part = '';
    }
}
