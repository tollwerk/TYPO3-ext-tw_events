<?php

/**
 * Stores when events start and are over, once DataHandler has saved them
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwEvents
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-events
 */

declare(strict_types=1);

namespace Tollwerk\TwEvents\Hook;

use Doctrine\DBAL\Exception as DBALException;
use Tollwerk\TwEvents\Domain\EventTimes;
use TYPO3\CMS\Core\DataHandling\DataHandler;

/**
 * Stores when events start and are over, once DataHandler has saved them
 *
 * New events, changed ones, copies and translations all pass here.
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwEvents
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-events
 */
final readonly class EventTimesHook
{
    /**
     * Constructor
     *
     * @param EventTimes $eventTimes Points in time of events
     */
    public function __construct(private EventTimes $eventTimes) {}

    /**
     * Store the points in time of a saved event
     *
     * @param string               $status      "new" or "update"
     * @param string               $table       Table
     * @param integer|string       $id          Uid, or the placeholder of a new record
     * @param array<string, mixed> $fieldArray  Saved fields
     * @param DataHandler          $dataHandler DataHandler
     *
     * @return void
     *
     * @throws DBALException If the event cannot be read or written
     */
    public function processDatamap_afterDatabaseOperations(
        string $status,
        string $table,
        int|string $id,
        array $fieldArray,
        DataHandler $dataHandler,
    ): void {
        if ($table !== 'tx_twevents_event') {
            return;
        }

        $uid = is_numeric($id) ? (int) $id : ($dataHandler->substNEWwithIDs[$id] ?? 0);
        if (!is_numeric($uid) || (int) $uid <= 0) {
            return;
        }

        $this->eventTimes->update((int) $uid);
    }
}
