<?php

/**
 * Events
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwEvents
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-events
 */

declare(strict_types=1);

namespace Tollwerk\TwEvents\Domain\Repository;

use DateTimeImmutable;
use Override;
use Tollwerk\TwEvents\Domain\EventTimes;
use Tollwerk\TwEvents\Domain\LocalTime;
use Tollwerk\TwEvents\Domain\Model\Event;
use Tollwerk\TwEvents\Domain\Model\Organization;
use Tollwerk\TwEvents\Domain\Model\Person;
use TYPO3\CMS\Extbase\Persistence\Exception\InvalidQueryException;
use TYPO3\CMS\Extbase\Persistence\Generic\Qom\ConstraintInterface;
use TYPO3\CMS\Extbase\Persistence\QueryInterface;
use TYPO3\CMS\Extbase\Persistence\QueryResultInterface;
use TYPO3\CMS\Extbase\Persistence\Repository;

/**
 * Events
 *
 * @extends Repository<Event>
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwEvents
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-events
 */
final class EventRepository extends Repository
{
    use TagsTables;

    /**
     * Events from the latest on
     *
     * @var array<non-empty-string, QueryInterface::ORDER_*>
     */
    #[Override]
    protected $defaultOrderings = ['startAt' => QueryInterface::ORDER_DESCENDING];

    /**
     * Find records in every folder
     *
     * @return void
     */
    public function initializeObject(): void
    {
        $querySettings = $this->createQuery()->getQuerySettings();
        $querySettings->setRespectStoragePage(false);
        $this->setDefaultQuerySettings($querySettings);
    }

    /**
     * Events of a list
     *
     * An event is over once its end, or without one the midnight after its start, has passed, as for its phase. Lists
     * sort by the start as a point in time, so that events in different time zones keep their order; events without a
     * start come last.
     *
     * @param string                 $scope  "upcoming" for events that are not over and not cancelled, soonest first;
     *                                       "cancelled" for cancelled events that are not over, soonest first;
     *                                       "current" for both together, soonest first; "past" for events that are
     *                                       over, latest first; anything else for all events, latest first
     * @param list<integer>          $series Uids of the series to show, or an empty list for all series
     * @param integer                $limit  Maximum number of events, or 0 for all
     * @param DateTimeImmutable|null $now    Time, or NULL for now
     *
     * @return QueryResultInterface<integer, Event>
     *
     * @throws InvalidQueryException If the query is invalid
     */
    public function findForList(
        string $scope,
        array $series = [],
        int $limit = 0,
        ?DateTimeImmutable $now = null,
    ): QueryResultInterface {
        $query = $this->createQuery();
        $this->tagTables($query);
        $now ??= LocalTime::now();
        $constraints = [];
        if (($scope === 'upcoming') || ($scope === 'cancelled')) {
            $constraints[] = $this->overOrNot($query, $now, false);
            $constraints[] = ($scope === 'cancelled')
                ? $query->equals('status', Event::STATUS_CANCELLED)
                : $query->logicalNot($query->equals('status', Event::STATUS_CANCELLED));
            $query->setOrderings(['startAt' => QueryInterface::ORDER_ASCENDING]);
        } elseif ($scope === 'current') {
            $constraints[] = $this->overOrNot($query, $now, false);
            $query->setOrderings(['startAt' => QueryInterface::ORDER_ASCENDING]);
        } elseif ($scope === 'past') {
            $constraints[] = $this->overOrNot($query, $now, true);
        }

        if ($series !== []) {
            $constraints[] = $query->in('series', $series);
        }

        if ($constraints !== []) {
            $query->matching($query->logicalAnd(...$constraints));
        }

        if ($limit > 0) {
            $query->setLimit($limit);
        }

        return $query->execute();
    }

    /**
     * When a list changes next because an event in it is over
     *
     * An upcoming or cancelled event leaves its list once it is over, and joins the past events. Other lists do not
     * change by time.
     *
     * @param string                 $scope  Scope of the list, as for findForList()
     * @param list<integer>          $series Uids of the series to show, or an empty list for all series
     * @param DateTimeImmutable|null $now    Time, or NULL for now
     *
     * @return DateTimeImmutable|null End of the event that is over next, in its time zone, or NULL if the list does not
     *                                change by time
     *
     * @throws InvalidQueryException If the query is invalid
     */
    public function findNextListChange(
        string $scope,
        array $series = [],
        ?DateTimeImmutable $now = null,
    ): ?DateTimeImmutable {
        if (!\in_array($scope, ['upcoming', 'cancelled', 'current', 'past'], true)) {
            return null;
        }

        $query = $this->createQuery();
        $this->tagTables($query);
        $now ??= LocalTime::now();
        $constraints = [$this->overOrNot($query, $now, false)];
        if ($scope === 'upcoming') {
            $constraints[] = $query->logicalNot($query->equals('status', Event::STATUS_CANCELLED));
        } elseif ($scope === 'cancelled') {
            $constraints[] = $query->equals('status', Event::STATUS_CANCELLED);
        }

        if ($series !== []) {
            $constraints[] = $query->in('series', $series);
        }

        // Ends in different time zones only compare as points in time
        $change = null;
        foreach ($query->matching($query->logicalAnd(...$constraints))->execute() as $event) {
            $end = $event->getOverDate();
            if ((!($end instanceof DateTimeImmutable)) || ($change instanceof DateTimeImmutable && ($end >= $change))) {
                continue;
            }

            $change = $end;
        }

        return $change;
    }

    /**
     * Event that has a page of its own
     *
     * @param integer $page Uid of the page
     *
     * @return Event|null Event, or NULL if no event has this page
     */
    public function findOneByPage(int $page): ?Event
    {
        $query = $this->createQuery();
        $this->tagTables($query);
        $event = $query->matching($query->equals('page', $page))->setLimit(1)->execute()->getFirst();

        return ($event instanceof Event) ? $event : null;
    }

    /**
     * Events a person organises
     *
     * @param Person $person Person
     *
     * @return QueryResultInterface<integer, Event>
     *
     * @throws InvalidQueryException If a query is invalid
     */
    public function findByOrganizer(Person $person): QueryResultInterface
    {
        $query = $this->createQuery();
        $this->tagTables($query);

        return $query->matching($query->contains('organizers', $person))->execute();
    }

    /**
     * Events at a venue
     *
     * @param Organization $location Venue
     *
     * @return QueryResultInterface<integer, Event>
     *
     * @throws InvalidQueryException If a query is invalid
     */
    public function findByLocation(Organization $location): QueryResultInterface
    {
        $query = $this->createQuery();
        $this->tagTables($query);

        return $query->matching($query->equals('location', $location->getUid()))->execute();
    }

    /**
     * Events that are over, or that are not: their end, or without one the midnight after their start, has passed
     *
     * Events store when they are over as a point in time, so events in all time zones compare with the same time. An
     * event without start and end is never over.
     *
     * @param QueryInterface<Event> $query Query
     * @param DateTimeImmutable     $now   Time
     * @param boolean               $over  Whether the events are over
     *
     * @return ConstraintInterface
     *
     * @throws InvalidQueryException If the query is invalid
     */
    private function overOrNot(QueryInterface $query, DateTimeImmutable $now, bool $over): ConstraintInterface
    {
        $now = $now->getTimestamp();

        return $over
            ? $query->logicalAnd(
                $query->greaterThan('overAt', EventTimes::NEVER_OVER),
                $query->lessThan('overAt', $now),
            )
            : $query->logicalOr(
                $query->equals('overAt', EventTimes::NEVER_OVER),
                $query->greaterThanOrEqual('overAt', $now),
            );
    }
}
