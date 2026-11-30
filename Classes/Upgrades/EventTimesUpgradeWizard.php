<?php

/**
 * Stores when events start and are over, for events saved before tw_events stored it or written past DataHandler
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwEvents
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-events
 */

declare(strict_types=1);

namespace Tollwerk\TwEvents\Upgrades;

use Doctrine\DBAL\Exception as DBALException;
use Override;
use Symfony\Component\Console\Output\NullOutput;
use Symfony\Component\Console\Output\OutputInterface;
use Tollwerk\TwEvents\Domain\EventTimes;
use TYPO3\CMS\Core\Attribute\UpgradeWizard;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Upgrades\ChattyInterface;
use TYPO3\CMS\Core\Upgrades\DatabaseUpdatedPrerequisite;
use TYPO3\CMS\Core\Upgrades\RepeatableInterface;
use TYPO3\CMS\Core\Upgrades\UpgradeWizardInterface;

/**
 * Stores when events start and are over, for events saved before tw_events stored it or written past DataHandler
 *
 * Lists filter and sort events by these points in time; DataHandler stores them whenever it saves an event. Events
 * from a time before, or from imports that write to the database directly, need this wizard.
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwEvents
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-events
 */
#[UpgradeWizard('twEvents_eventTimes')]
final class EventTimesUpgradeWizard implements UpgradeWizardInterface, RepeatableInterface, ChattyInterface
{
    /**
     * Table of the events
     *
     * @var string
     */
    private const string TABLE = 'tx_twevents_event';

    /**
     * Output
     *
     * @var OutputInterface
     */
    private OutputInterface $output;

    /**
     * Constructor
     *
     * @param ConnectionPool $connectionPool Database
     * @param EventTimes     $eventTimes     Points in time of events
     */
    public function __construct(
        private readonly ConnectionPool $connectionPool,
        private readonly EventTimes $eventTimes,
    ) {
        $this->output = new NullOutput();
    }

    /**
     * Title
     *
     * @return string
     */
    #[Override]
    public function getTitle(): string
    {
        return 'Store when events start and are over';
    }

    /**
     * Description
     *
     * @return string
     */
    #[Override]
    public function getDescription(): string
    {
        return 'Lists of events filter and sort by when the events start and are over, as points in time that do not '
            . 'depend on the time zone. DataHandler stores them when it saves an event; this wizard stores them for '
            . 'events saved before or written to the database directly.';
    }

    /**
     * Set the output
     *
     * @param OutputInterface $output Output
     *
     * @return void
     */
    #[Override]
    public function setOutput(OutputInterface $output): void
    {
        $this->output = $output;
    }

    /**
     * Whether an event stores other points in time than its start, end and time zone give
     *
     * @return boolean
     *
     * @throws DBALException If the events cannot be read
     */
    #[Override]
    public function updateNecessary(): bool
    {
        return array_any($this->events(), fn(array $row): bool => !$this->eventTimes->isCurrent($row));
    }

    /**
     * Prerequisites: the columns
     *
     * @return list<class-string>
     */
    #[Override]
    public function getPrerequisites(): array
    {
        return [DatabaseUpdatedPrerequisite::class];
    }

    /**
     * Store the points in time
     *
     * @return boolean
     *
     * @throws DBALException If the events cannot be read or written
     */
    #[Override]
    public function executeUpdate(): bool
    {
        $count = 0;
        foreach ($this->events() as $row) {
            $uid = is_numeric($row['uid'] ?? null) ? (int) $row['uid'] : 0;
            if ($uid <= 0 || !$this->eventTimes->update($uid)) {
                continue;
            }

            ++$count;
        }

        $this->output->writeln(
            \sprintf('%d events store when they start, are over, are announced and sell tickets.', $count),
        );

        return true;
    }

    /**
     * All events, also hidden and deleted ones, which may come back
     *
     * @return list<array<string, mixed>>
     *
     * @throws DBALException If the events cannot be read
     */
    private function events(): array
    {
        $query = $this->connectionPool->getQueryBuilderForTable(self::TABLE);
        $query->getRestrictions()->removeAll();

        return array_values(
            $query->select('uid', 'l10n_parent', 'start', 'end', 'timezone', ...EventTimes::COLUMNS)
                ->from(self::TABLE)
                ->executeQuery()
                ->fetchAllAssociative(),
        );
    }
}
