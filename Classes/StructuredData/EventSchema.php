<?php

/**
 * Event written out for lists and the feed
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

use Doctrine\DBAL\Exception as DBALException;
use Psr\Http\Message\ServerRequestInterface;
use Tollwerk\TwEvents\Domain\Model\Event;
use Tollwerk\TwEvents\Domain\Model\Organization;
use Tollwerk\TwEvents\Page\RecordUris;
use TYPO3\CMS\Core\Routing\InvalidRouteArgumentsException;
use UnexpectedValueException;

/**
 * Event written out for lists and the feed
 *
 * Unlike the graph of a page, every place and organiser is written out where it belongs, so readers need not resolve
 * references. It holds only what a calendar needs: no sessions, speakers, sponsors or images, and no email addresses
 * or phone numbers.
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwEvents
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-events
 */
final readonly class EventSchema
{
    /**
     * Constructor
     *
     * @param RecordUris   $recordUris Addresses of records
     * @param SchemaValues $values     Values of the properties
     */
    public function __construct(
        private RecordUris $recordUris,
        private SchemaValues $values,
    ) {}

    /**
     * Describe an event
     *
     * @param ServerRequestInterface $request Request
     * @param Event                  $event   Event
     *
     * @return array<string, mixed>|null Event, or NULL without a start or an address, which every description has
     *
     * @throws DBALException If a page cannot be read
     * @throws InvalidRouteArgumentsException If an address cannot be built
     * @throws UnexpectedValueException If a page cannot be read
     */
    public function describe(ServerRequestInterface $request, Event $event): ?array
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
}
