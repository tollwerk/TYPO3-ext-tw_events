<?php

/**
 * Tests of the points in time of events
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwEvents
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-events
 */

declare(strict_types=1);

namespace Tollwerk\TwEvents\Tests\Functional;

use DateInvalidTimeZoneException;
use DateMalformedStringException;
use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\Exception as DBALException;
use Override;
use Psr\Container\ContainerExceptionInterface;
use RuntimeException;
use Tollwerk\TwEvents\Domain\EventTimes;
use Tollwerk\TwEvents\Upgrades\EventTimesUpgradeWizard;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\DataHandling\DataHandler;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * Events store when they start and are over as points in time, whenever DataHandler saves them
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwEvents
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-events
 */
final class EventTimesTest extends FunctionalTestCase
{
    /**
     * Extensions of the core to load
     *
     * @var array<non-empty-string>
     */
    #[Override]
    protected array $coreExtensionsToLoad = ['filemetadata', 'felogin', 'rte_ckeditor'];

    /**
     * Extensions to load
     *
     * @var array<non-empty-string>
     */
    #[Override]
    protected array $testExtensionsToLoad = [
        'tollwerk/tw-base',
        'tollwerk/tw-fields',
        'tollwerk/tw-antibot',
        'tollwerk/tw-accounts',
        'tollwerk/tw-events',
    ];

    /**
     * Set up an editor and Summit 2099, from 1 June 2099, 9:00, to 2 June 2099, 18:00, in Berlin
     *
     * @return void
     *
     * @throws RuntimeException If the editor cannot be set up
     * @throws ContainerExceptionInterface If the language service is not available
     */
    #[Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/Fixtures/Copy.csv');
        $user = $this->setUpBackendUser(1);
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($user);
    }

    /**
     * Forget the editor, whom tests that run after it in the same process would take as theirs
     *
     * @return void
     */
    #[Override]
    protected function tearDown(): void
    {
        unset($GLOBALS['BE_USER'], $GLOBALS['LANG']);
        parent::tearDown();
    }

    /**
     * A changed time zone moves the points in time of an event
     *
     * @return void
     *
     * @throws ContainerExceptionInterface If a service is missing
     * @throws DBALException If the event cannot be read
     * @throws DateInvalidTimeZoneException If a time zone is invalid
     * @throws DateMalformedStringException If a date is invalid
     */
    public function testChangedEventsStoreTheirTimes(): void
    {
        $this->process(['tx_twevents_event' => [1 => ['timezone' => 'America/New_York']]]);

        self::assertSame(
            [
                'start_at' => $this->timestamp('2099-06-01 09:00', 'America/New_York'),
                'over_at' => $this->timestamp('2099-06-02 18:00', 'America/New_York'),
            ],
            $this->times(1),
        );
    }

    /**
     * A new event without an end is over at the midnight after its start, in its time zone
     *
     * @return void
     *
     * @throws ContainerExceptionInterface If a service is missing
     * @throws DBALException If the event cannot be read
     * @throws DateInvalidTimeZoneException If a time zone is invalid
     * @throws DateMalformedStringException If a date is invalid
     */
    public function testNewEventsStoreTheirTimes(): void
    {
        $uid = $this->process(['tx_twevents_event' => ['NEW1' => [
            'pid' => 1,
            'title' => 'Turku meetup',
            'start' => '2099-12-03T19:00:00',
            'timezone' => 'Europe/Helsinki',
        ]]])['NEW1'] ?? 0;

        self::assertSame(
            [
                'start_at' => $this->timestamp('2099-12-03 19:00', 'Europe/Helsinki'),
                'over_at' => $this->timestamp('2099-12-04 00:00', 'Europe/Helsinki'),
            ],
            $this->times($uid),
        );
    }

    /**
     * A copy, such as the next edition, has the times of the original until it changes
     *
     * @return void
     *
     * @throws ContainerExceptionInterface If a service is missing
     * @throws DBALException If the events cannot be read
     * @throws DateInvalidTimeZoneException If a time zone is invalid
     * @throws DateMalformedStringException If a date is invalid
     */
    public function testCopiesStoreTheirTimes(): void
    {
        $dataHandler = $this->get(DataHandler::class);
        $dataHandler->start([], ['tx_twevents_event' => [1 => ['copy' => 1]]]);
        $dataHandler->process_cmdmap();
        $copies = $dataHandler->copyMappingArray_merged['tx_twevents_event'] ?? null;
        self::assertIsArray($copies);
        $copy = $copies[1] ?? null;
        self::assertIsInt($copy);
        self::assertSame(
            [
                'start_at' => $this->timestamp('2099-06-01 09:00', 'Europe/Berlin'),
                'over_at' => $this->timestamp('2099-06-02 18:00', 'Europe/Berlin'),
            ],
            $this->times($copy),
        );
    }

    /**
     * Saving, copying and deleting named points in time stores when the event is announced and sells tickets
     *
     * @return void
     *
     * @throws ContainerExceptionInterface If a service is missing
     * @throws DBALException If the events cannot be read
     * @throws DateInvalidTimeZoneException If a time zone is invalid
     * @throws DateMalformedStringException If a date is invalid
     */
    public function testNamedPointsInTimeStoreTheirTimes(): void
    {
        $new = $this->process([
            'tx_twevents_milestone' => [
                'NEW1' => ['pid' => 1, 'kind' => 'announcement', 'start' => '2099-01-10T10:00:00'],
                'NEW2' => [
                    'pid' => 1,
                    'kind' => 'tickets',
                    'start' => '2099-02-01T10:00:00',
                    'end' => '2099-05-31T23:59:00',
                ],
                'NEW3' => [
                    'pid' => 1,
                    'kind' => 'tickets',
                    'start' => '2099-03-01T10:00:00',
                    'end' => '2099-03-02T10:00:00',
                ],
            ],
            'tx_twevents_event' => [1 => ['milestones' => 'NEW1,NEW2,NEW3']],
        ]);
        $announced = [
            'announce_at' => $this->timestamp('2099-01-10 10:00', 'Europe/Berlin'),
            'sales_start_at' => $this->timestamp('2099-02-01 10:00', 'Europe/Berlin'),
            'sales_end_at' => $this->timestamp('2099-05-31 23:59', 'Europe/Berlin'),
        ];
        self::assertSame($announced, $this->namedTimes(1));
        $nextChange = $this->get(EventTimes::class)->nextChange(new DateTimeImmutable('2099-01-20T00:00:00Z'));
        self::assertSame($announced['sales_start_at'], $nextChange);

        $dataHandler = $this->get(DataHandler::class);
        $dataHandler->start([], ['tx_twevents_event' => [1 => ['copy' => 1]]]);
        $dataHandler->process_cmdmap();
        $copies = $dataHandler->copyMappingArray_merged['tx_twevents_event'] ?? null;
        self::assertIsArray($copies);
        $copy = $copies[1] ?? null;
        self::assertIsInt($copy);
        self::assertSame($announced, $this->namedTimes($copy));

        $dataHandler = $this->get(DataHandler::class);
        $dataHandler->start([], ['tx_twevents_milestone' => [($new['NEW2'] ?? 0) => ['delete' => 1]]]);
        $dataHandler->process_cmdmap();
        self::assertSame(
            [
                ...$announced,
                'sales_start_at' => $this->timestamp('2099-03-01 10:00', 'Europe/Berlin'),
                'sales_end_at' => $this->timestamp('2099-03-02 10:00', 'Europe/Berlin'),
            ],
            $this->namedTimes(1),
        );
    }

    /**
     * Events written past DataHandler need the wizard, which stores their times once
     *
     * @return void
     *
     * @throws ContainerExceptionInterface If a service is missing
     * @throws DBALException If the events cannot be read or written
     */
    public function testWizardStoresTheTimesOfEventsWrittenDirectly(): void
    {
        $this->get(ConnectionPool::class)->getConnectionForTable('tx_twevents_event')->insert('tx_twevents_event', [
            'uid' => 2,
            'pid' => 1,
            'title' => 'Date to follow',
            'slug' => 'date-to-follow',
            'start' => null,
            'end' => null,
            'timezone' => 'Europe/Berlin',
            'start_at' => 0,
        ]);
        $wizard = $this->get(EventTimesUpgradeWizard::class);

        self::assertTrue($wizard->updateNecessary());
        self::assertTrue($wizard->executeUpdate());
        self::assertFalse($wizard->updateNecessary());
        self::assertSame(['start_at' => EventTimes::NO_START, 'over_at' => EventTimes::NEVER_OVER], $this->times(2));
    }

    /**
     * Save records with DataHandler
     *
     * @param array<string, array<integer|string, array<string, mixed>>> $data Records by table and uid
     *
     * @return array<string, integer> Uids of the new records by placeholder
     *
     * @throws ContainerExceptionInterface If DataHandler is missing
     */
    private function process(array $data): array
    {
        $dataHandler = $this->get(DataHandler::class);
        $dataHandler->start($data, []);
        $dataHandler->process_datamap();
        self::assertSame([], $dataHandler->errorLog);

        return array_map(intval(...), array_filter($dataHandler->substNEWwithIDs, is_numeric(...)));
    }

    /**
     * Points in time of an event as stored
     *
     * @param integer $uid Uid of the event
     *
     * @return array{start_at: integer, over_at: integer}
     *
     * @throws DBALException If the event cannot be read
     * @throws ContainerExceptionInterface If the database is missing
     */
    private function times(int $uid): array
    {
        $row = $this->get(ConnectionPool::class)->getConnectionForTable('tx_twevents_event')
            ->select(['start_at', 'over_at'], 'tx_twevents_event', ['uid' => $uid])
            ->fetchAssociative();
        self::assertIsArray($row);

        return [
            'start_at' => is_numeric($row['start_at'] ?? null) ? (int) $row['start_at'] : -1,
            'over_at' => is_numeric($row['over_at'] ?? null) ? (int) $row['over_at'] : -1,
        ];
    }

    /**
     * Points in time of an event as stored from its named points in time
     *
     * @param integer $uid Uid of the event
     *
     * @return array<string, integer> Announcement, start and end of the ticket sales, -1 if unreadable
     *
     * @throws DBALException If the event cannot be read
     * @throws ContainerExceptionInterface If the database is missing
     */
    private function namedTimes(int $uid): array
    {
        $columns = ['announce_at', 'sales_start_at', 'sales_end_at'];
        $row = $this->get(ConnectionPool::class)->getConnectionForTable('tx_twevents_event')
            ->select($columns, 'tx_twevents_event', ['uid' => $uid])
            ->fetchAssociative();
        self::assertIsArray($row);
        $times = [];
        foreach ($columns as $column) {
            $times[$column] = is_numeric($row[$column] ?? null) ? (int) $row[$column] : -1;
        }

        return $times;
    }

    /**
     * Unix timestamp of a wall-clock time in a time zone
     *
     * @param string $time     Time
     * @param string $timezone Time zone
     *
     * @return integer
     *
     * @throws DateInvalidTimeZoneException If the time zone is invalid
     * @throws DateMalformedStringException If the time is invalid
     */
    private function timestamp(string $time, string $timezone): int
    {
        return new DateTimeImmutable($time, new DateTimeZone($timezone))->getTimestamp();
    }
}
