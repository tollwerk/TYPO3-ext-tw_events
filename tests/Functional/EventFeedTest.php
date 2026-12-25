<?php

/**
 * Tests of the feed of events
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

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\Exception as DBALException;
use InvalidArgumentException;
use JsonException;
use Override;
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Container\ContainerExceptionInterface;
use Psr\Http\Message\ResponseInterface;
use RuntimeException;
use Tollwerk\TwEvents\Upgrades\EventTimesUpgradeWizard;
use TYPO3\CMS\Core\Cache\Backend\Typo3DatabaseBackend;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\DataHandling\DataHandler;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequest;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * The feed holds the events that are not over, each written out, and leaves the cache when it changes
 *
 * The fixture has an event of every kind: over, running, upcoming, cancelled, hidden, not announced until 2096,
 * without place and end, online only and without a start. The records are in a folder two levels below the page of the
 * feed, since saving a record renews the pages next to its folder anyway, and TYPO3 does not tag pages with their
 * records, so the feed leaves the cache only by its own tags.
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwEvents
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-events
 */
final class EventFeedTest extends FunctionalTestCase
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
     * Set up the events and a site with the set of tw-events
     *
     * @return void
     *
     * @throws ContainerExceptionInterface If the wizard is not available
     * @throws DBALException If the events cannot be read or written
     * @throws RuntimeException If the folder of the site configuration cannot be created
     */
    #[Override]
    protected function setUp(): void
    {
        // Cached pages stay in the database, to see their lifetime
        $this->configurationToUseInTestInstance = [
            'SYS' => [
                'caching' => ['cacheConfigurations' => ['pages' => ['backend' => Typo3DatabaseBackend::class]]],
                'features' => ['frontend.cache.autoTagging' => false],
            ],
        ];
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/Fixtures/Feed.csv');
        $this->get(EventTimesUpgradeWizard::class)->executeUpdate();
        $sites = $this->instancePath . '/typo3conf/sites/events';
        GeneralUtility::mkdir_deep($sites);
        file_put_contents($sites . '/config.yaml', <<<'YAML'
            rootPageId: 1
            base: 'http://localhost/'
            dependencies:
              - tollwerk/tw-events
            languages:
              - title: English
                languageId: 0
                base: /
                locale: en_US.UTF-8
            YAML);
    }

    /**
     * Forget the user of the backend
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
     * The feed is JSON-LD and lists the running and upcoming events, cancelled ones included, by their start
     *
     * @return void
     *
     * @throws InvalidArgumentException If the request is invalid
     * @throws JsonException If the feed is no JSON
     */
    public function testFeedListsTheEventsThatAreNotOver(): void
    {
        $response = $this->response();
        self::assertSame(200, $response->getStatusCode());
        self::assertSame('application/ld+json; charset=utf-8', $response->getHeaderLine('Content-Type'));
        self::assertFalse($response->hasHeader('Set-Cookie'));

        $names = ['Running', 'Cancelled', 'Without place or end', 'Online', 'Upcoming'];
        $events = $this->events();
        self::assertSame($names, array_keys($events));
        self::assertSame(
            [
                '@context' => 'https://schema.org',
                '@type' => 'ItemList',
                'numberOfItems' => 5,
                'itemListElement' => array_map(
                    static fn(int $position, string $name): array => [
                        '@type' => 'ListItem',
                        'position' => $position,
                        'item' => $events[$name] ?? null,
                    ],
                    range(1, 5),
                    $names,
                ),
            ],
            $this->feed(),
        );
    }

    /**
     * An event is written out with its places and organisers, and holds nothing else of its records
     *
     * @return void
     *
     * @throws InvalidArgumentException If the request is invalid
     * @throws JsonException If the feed is no JSON
     */
    public function testEventIsWrittenOut(): void
    {
        self::assertSame(
            [
                '@type' => 'Event',
                '@id' => 'http://localhost/event/upcoming#event',
                'name' => 'Upcoming',
                'url' => 'http://localhost/event/upcoming',
                'description' => 'Talks & drinks',
                'startDate' => '2098-06-01T09:00:00+02:00',
                'endDate' => '2098-06-02T18:00:00+02:00',
                'eventStatus' => 'https://schema.org/EventScheduled',
                'eventAttendanceMode' => 'https://schema.org/MixedEventAttendanceMode',
                'location' => [
                    [
                        '@type' => 'Place',
                        'name' => 'tollwerk',
                        'address' => [
                            '@type' => 'PostalAddress',
                            'streetAddress' => 'Klingenhofstraße 5',
                            'postalCode' => '90411',
                            'addressLocality' => 'Nürnberg',
                            'addressCountry' => 'DE',
                        ],
                    ],
                    ['@type' => 'VirtualLocation', 'url' => 'https://stream.example.org/upcoming'],
                ],
                'organizer' => [
                    ['@type' => 'Person', 'name' => 'Ada Lovelace', 'url' => 'http://localhost/people/ada-lovelace'],
                    ['@type' => 'Organization', 'name' => 'tollwerk', 'url' => 'https://tollwerk.de'],
                    [
                        '@type' => 'Organization',
                        'name' => 'Local group',
                        'url' => 'http://localhost/organizations/local-group',
                    ],
                ],
            ],
            $this->events()['Upcoming'] ?? null,
        );
    }

    /**
     * Times have the offset of the time zone of the event, and what an event lacks is left out
     *
     * @return void
     *
     * @throws InvalidArgumentException If the request is invalid
     * @throws JsonException If the feed is no JSON
     */
    public function testEventsNameOnlyWhatTheyHave(): void
    {
        $events = $this->events();

        self::assertSame('2020-01-01T10:00:00-05:00', $events['Running']['startDate'] ?? null);
        self::assertSame('tollwerk', $this->place('Running'));
        self::assertSame('https://schema.org/EventCancelled', $events['Cancelled']['eventStatus'] ?? null);
        self::assertSame(
            ['@type' => 'VirtualLocation', 'url' => 'https://stream.example.org/online'],
            $events['Online']['location'] ?? null,
        );
        self::assertSame(
            ['@type', '@id', 'name', 'url', 'startDate', 'eventStatus', 'eventAttendanceMode'],
            array_keys($events['Without place or end'] ?? []),
        );
    }

    /**
     * Without events, the feed is an empty list
     *
     * @return void
     *
     * @throws ContainerExceptionInterface If a service is missing
     * @throws DBALException If the events cannot be deleted
     * @throws InvalidArgumentException If the request is invalid
     */
    public function testFeedWithoutEvents(): void
    {
        $this->get(ConnectionPool::class)->getConnectionForTable('tx_twevents_event')->truncate('tx_twevents_event');

        $response = $this->response();

        self::assertSame(200, $response->getStatusCode());
        self::assertSame(
            '{"@context":"https://schema.org","@type":"ItemList","numberOfItems":0,"itemListElement":[]}',
            (string) $response->getBody(),
        );
    }

    /**
     * Records whose next change is the next change of the feed
     *
     * @return array<string, array{string, integer, string}> Table, uid and column of the time
     */
    public static function changes(): array
    {
        return [
            'end of an upcoming event' => ['tx_twevents_event', 2, 'end'],
            'end of a cancelled event' => ['tx_twevents_event', 4, 'end'],
            'announcement of an event' => ['tx_twevents_milestone', 1, 'start'],
        ];
    }

    /**
     * The feed stays in the cache until an event in it is over or another is announced, up to the second after it
     *
     * @param string  $table  Table
     * @param integer $uid    Uid of the record
     * @param string  $column Column of the time
     *
     * @return void
     *
     * @throws ContainerExceptionInterface If a service is missing
     * @throws DBALException If the records or the cache cannot be read or written
     * @throws InvalidArgumentException If the request is invalid
     */
    #[DataProvider('changes')]
    public function testFeedIsCachedUntilItChanges(string $table, int $uid, string $column): void
    {
        // An hour from now, as the wall-clock time of the event
        $next = new DateTimeImmutable()->setTimestamp(time() + 3600)->setTimezone(new DateTimeZone('Europe/Berlin'));
        $connections = $this->get(ConnectionPool::class);
        $connections->getConnectionForTable($table)
            ->update($table, [$column => $next->format('Y-m-d H:i:s')], ['uid' => $uid]);
        $this->get(EventTimesUpgradeWizard::class)->executeUpdate();

        $this->response();

        $expires = $connections->getConnectionForTable('cache_pages')->select(['expires'], 'cache_pages')->fetchOne();
        self::assertEqualsWithDelta($next->getTimestamp() + 1, is_numeric($expires) ? (int) $expires : 0, 2);
    }

    /**
     * Saving an event, its place or a hidden event renews the feed
     *
     * @return void
     *
     * @throws ContainerExceptionInterface If a service is missing
     * @throws InvalidArgumentException If the request is invalid
     * @throws JsonException If the feed is no JSON
     */
    public function testSavingRecordsRenewsTheFeed(): void
    {
        self::assertCount(5, $this->events());

        $this->save([
            'tx_twevents_event' => [4 => ['title' => 'Called off'], 5 => ['hidden' => 0]],
        ]);
        $events = $this->events();
        self::assertArrayHasKey('Called off', $events);
        self::assertArrayHasKey('Hidden', $events);

        $this->save(['tx_twevents_organization' => [1 => ['name' => 'New house']]]);
        self::assertSame('New house', $this->place('Running'));
    }

    /**
     * Save records as the backend does
     *
     * @param array<string, array<integer, array<string, integer|string>>> $data Values by table and uid
     *
     * @return void
     *
     * @throws ContainerExceptionInterface If a service is missing
     */
    private function save(array $data): void
    {
        $user = $this->setUpBackendUser(1);
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($user);
        $dataHandler = $this->get(DataHandler::class);
        $dataHandler->start($data, [], $user);
        $dataHandler->process_datamap();
        self::assertSame([], $dataHandler->errorLog);
        unset($GLOBALS['BE_USER'], $GLOBALS['LANG']);
    }

    /**
     * Name of the only place of an event in the feed
     *
     * @param string $event Name of the event
     *
     * @return mixed Name, or NULL without a place
     *
     * @throws InvalidArgumentException If the request is invalid
     * @throws JsonException If the feed is no JSON
     */
    private function place(string $event): mixed
    {
        $location = $this->events()[$event]['location'] ?? null;
        self::assertIsArray($location);
        self::assertSame('Place', $location['@type'] ?? null);

        return $location['name'] ?? null;
    }

    /**
     * Events in the feed by name
     *
     * @return array<string, array<mixed>>
     *
     * @throws InvalidArgumentException If the request is invalid
     * @throws JsonException If the feed is no JSON
     */
    private function events(): array
    {
        $items = $this->feed()['itemListElement'] ?? null;
        self::assertIsArray($items);

        $events = [];
        foreach (array_column($items, 'item') as $event) {
            self::assertIsArray($event);
            self::assertIsString($event['name'] ?? null);
            $events[$event['name']] = $event;
        }

        return $events;
    }

    /**
     * The decoded feed
     *
     * @return array<mixed>
     *
     * @throws InvalidArgumentException If the request is invalid
     * @throws JsonException If the feed is no JSON
     */
    private function feed(): array
    {
        $feed = json_decode((string) $this->response()->getBody(), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($feed);

        return $feed;
    }

    /**
     * Response with the feed
     *
     * @return ResponseInterface
     *
     * @throws InvalidArgumentException If the request is invalid
     */
    private function response(): ResponseInterface
    {
        return $this->executeFrontendSubRequest(new InternalRequest('http://localhost/events.jsonld'));
    }
}
