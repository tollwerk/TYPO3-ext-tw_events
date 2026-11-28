<?php

/**
 * Leaves out the page of its own when an event is copied
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwEvents
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-events
 */

declare(strict_types=1);

namespace Tollwerk\TwEvents\Page\EventListener;

use TYPO3\CMS\Core\Attribute\AsEventListener;
use TYPO3\CMS\Core\DataHandling\Event\BeforeRemoveNonCopyableFieldsEvent;

/**
 * Leaves out the page of its own when an event is copied
 *
 * A page shows one event. A copy, such as the next edition of a recurring event, would keep the page and take it over
 * from the original. A translation keeps the page.
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwEvents
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-events
 */
#[AsEventListener('tw-events/forget-own-page-of-copy')]
final readonly class ForgetOwnPageOfCopy
{
    /**
     * Operations of DataHandler that copy a record
     *
     * @var list<string>
     */
    private const array COPIES = ['copyRecord', 'copyRecord_raw'];

    /**
     * Leave out the page of its own
     *
     * @param BeforeRemoveNonCopyableFieldsEvent $event Fields that a copy leaves out
     *
     * @return void
     */
    public function __invoke(BeforeRemoveNonCopyableFieldsEvent $event): void
    {
        $copies = \in_array($event->getCallingOperation(), self::COPIES, true);
        if ($event->getTable() !== 'tx_twevents_event' || !$copies) {
            return;
        }

        $event->setNonCopyableFields([...$event->getNonCopyableFields(), 'page']);
    }
}
