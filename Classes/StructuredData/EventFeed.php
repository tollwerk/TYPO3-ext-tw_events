<?php

/**
 * Feed of the current and upcoming events as JSON-LD
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwEvents
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-events
 */

declare(strict_types=1);

namespace Tollwerk\TwEvents\StructuredData;

use DateTimeImmutable;
use Doctrine\DBAL\Exception as DBALException;
use InvalidArgumentException;
use JsonException;
use Psr\Http\Message\ServerRequestInterface;
use Tollwerk\TwEvents\Domain\LocalTime;
use Tollwerk\TwEvents\Domain\Model\Event;
use Tollwerk\TwEvents\Domain\Model\Organization;
use Tollwerk\TwEvents\Domain\Repository\EventRepository;
use Tollwerk\TwEvents\Page\RecordUris;
use TYPO3\CMS\Core\Attribute\AsAllowedCallable;
use TYPO3\CMS\Core\Cache\CacheDataCollector;
use TYPO3\CMS\Core\Cache\CacheTag;
use TYPO3\CMS\Core\Routing\InvalidRouteArgumentsException;
use TYPO3\CMS\Extbase\Persistence\Exception\InvalidQueryException;
use UnexpectedValueException;

/**
 * Feed of the current and upcoming events as JSON-LD, for other websites that collect events
 *
 * An ItemList of the events that are not over, cancelled ones included, soonest first. Unlike the graph of a page,
 * every place and organiser is written out where it belongs, so readers need not resolve references. It holds only
 * what a calendar needs: no sessions, speakers, sponsors or images, and no email addresses or phone numbers.
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwEvents
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-events
 */
final readonly class EventFeed
{
    /**
     * Tables whose records the feed shows
     *
     * @var list<string>
     */
    private const array TABLES = [
        'tx_twevents_event',
        'tx_twevents_organization',
        'tx_twevents_participation',
        'fe_users',
    ];

    /**
     * Constructor
     *
     * @param EventRepository $eventRepository Events
     * @param RecordUris      $recordUris      Addresses of records
     * @param SchemaValues    $values          Values of the properties
     */
    public function __construct(
        private EventRepository $eventRepository,
        private RecordUris $recordUris,
        private SchemaValues $values,
    ) {}

    /**
     * Render the feed as the content of a page, which stays in the cache until an event in the feed is over
     *
     * The announcement of an event limits the lifetime of every page, see CacheUntilNextMilestone.
     *
     * @param string                 $content Content so far
     * @param array<mixed>           $conf    TypoScript
     * @param ServerRequestInterface $request Request
     *
     * @return string Content with the feed
     *
     * @throws DBALException If a page cannot be read
     * @throws InvalidArgumentException If an address cannot be built
     * @throws InvalidQueryException If the query for the events is invalid
     * @throws InvalidRouteArgumentsException If an address cannot be built
     * @throws JsonException If a value cannot be encoded
     * @throws UnexpectedValueException If a page cannot be read
     */
    #[AsAllowedCallable]
    public function render(string $content, array $conf, ServerRequestInterface $request): string
    {
        $now = LocalTime::now();
        $this->limitCache($request, $now);
        $items = [];
        foreach ($this->eventRepository->findForList('current', now: $now) as $event) {
            $item = $this->event($request, $event);
            if ($item === null) {
                continue;
            }

            $items[] = ['@type' => 'ListItem', 'position' => \count($items) + 1, 'item' => $item];
        }

        // Escaped tags keep TYPO3 and extensions from taking a text for markup when they process the page
        return $content . json_encode(
            [
                '@context' => 'https://schema.org',
                '@type' => 'ItemList',
                'numberOfItems' => \count($items),
                'itemListElement' => $items,
            ],
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG,
        );
    }

    /**
     * Describe an event
     *
     * @param ServerRequestInterface $request Request
     * @param Event                  $event   Event
     *
     * @return array<string, mixed>|null Event, or NULL without a start or an address, which every event in the feed has
     *
     * @throws DBALException If a page cannot be read
     * @throws InvalidRouteArgumentsException If an address cannot be built
     * @throws UnexpectedValueException If a page cannot be read
     */
    private function event(ServerRequestInterface $request, Event $event): ?array
    {
        $url = $this->recordUris->event($request, $event);
        $start = $this->values->date($event->getStartDate());
        if ($url === '' || $start === null) {
            return null;
        }

        return array_filter([
            '@type' => 'Event',
            // The id of the event in the graph of its page
            '@id' => $url . '#event',
            'name' => $event->getTitle(),
            'url' => $url,
            'description' => $this->values->text($event->getSummary()),
            'startDate' => $start,
            'endDate' => $this->values->date($event->getEndDate()),
            'eventStatus' => $event->getSchemaStatus(),
            'eventAttendanceMode' => $event->getSchemaAttendanceMode(),
            'location' => $this->location($event),
            'organizer' => $this->organizers($request, $event),
        ], $this->values->filled(...));
    }

    /**
     * Where an event takes place: its venue, and its live stream if people take part online
     *
     * @param Event $event Event
     *
     * @return array<mixed>|null Place, virtual location, a list of both, or NULL without any
     */
    private function location(Event $event): ?array
    {
        $locations = [];
        $venue = $event->getVenue();
        if ($venue instanceof Organization) {
            $locations[] = array_filter([
                '@type' => 'Place',
                'name' => $venue->getName(),
                'address' => $this->values->address($venue),
            ], $this->values->filled(...));
        }

        if ($event->getLivestreamUrl() !== '' && $event->getAttendanceMode() !== 'offline') {
            $locations[] = ['@type' => 'VirtualLocation', 'url' => $event->getLivestreamUrl()];
        }

        return \count($locations) > 1 ? $locations : ($locations[0] ?? null);
    }

    /**
     * People and organisations that organise an event
     *
     * @param ServerRequestInterface $request Request
     * @param Event                  $event   Event
     *
     * @return list<array<string, string>> People, then organisations, without an address if they have none
     *
     * @throws DBALException If a page cannot be read
     * @throws InvalidRouteArgumentsException If an address cannot be built
     */
    private function organizers(ServerRequestInterface $request, Event $event): array
    {
        $organizers = [];
        foreach ($event->getOrganizers() as $person) {
            $url = $this->recordUris->person($request, $person);
            $organizers[] = ['@type' => 'Person', 'name' => $person->getName(), 'url' => $url];
        }

        foreach ($event->getParticipationsByRole()['initiator'] ?? [] as $participation) {
            $organization = $participation->getOrganization();
            if (!$organization instanceof Organization) {
                continue;
            }

            $url = $organization->getWebsite();
            $organizers[] = [
                '@type' => 'Organization',
                'name' => $organization->getName(),
                'url' => $url !== '' ? $url : $this->recordUris->organization($request, $organization),
            ];
        }

        return array_map(
            fn(array $organizer): array => array_filter($organizer, $this->values->filled(...)),
            $organizers,
        );
    }

    /**
     * Keep the feed in the cache until an event in it is over, up to the second after it, or a record in it changes
     *
     * The tags name the tables, so a new record or one that becomes visible renews the feed, too, also where TYPO3 does
     * not tag pages with the records they show.
     *
     * @param ServerRequestInterface $request Request
     * @param DateTimeImmutable      $now     Time of the request
     *
     * @return void
     *
     * @throws InvalidQueryException If the query for the events is invalid
     */
    private function limitCache(ServerRequestInterface $request, DateTimeImmutable $now): void
    {
        $cache = $request->getAttribute('frontend.cache.collector');
        if (!$cache instanceof CacheDataCollector) {
            return;
        }

        $cache->addCacheTags(...array_map(static fn(string $table): CacheTag => new CacheTag($table), self::TABLES));
        $change = $this->eventRepository->findNextListChange('current', now: $now);
        if (!$change instanceof DateTimeImmutable) {
            return;
        }

        $cache->restrictMaximumLifetime(max(1, $change->getTimestamp() - $now->getTimestamp() + 1));
    }
}
