<?php

/**
 * An event with its programme, the people and organisations taking part and its documentation
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwEvents
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-events
 */

declare(strict_types=1);

namespace Tollwerk\TwEvents\Domain\Model;

use DateTime;
use DateTimeImmutable;
use Tollwerk\TwEvents\Domain\EventTimes;
use Tollwerk\TwEvents\Domain\LocalTime;
use TYPO3\CMS\Extbase\Attribute\ORM\Lazy;
use TYPO3\CMS\Extbase\Domain\Model\FileReference;
use TYPO3\CMS\Extbase\DomainObject\AbstractEntity;
use TYPO3\CMS\Extbase\Persistence\ObjectStorage;

/**
 * An event with its programme, the people and organisations taking part and its documentation
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwEvents
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-events
 */
final class Event extends AbstractEntity
{
    /**
     * Phase before the event starts
     *
     * @var string
     */
    public const string PHASE_UPCOMING = 'upcoming';

    /**
     * Phase while the event lasts
     *
     * @var string
     */
    public const string PHASE_RUNNING = 'running';

    /**
     * Phase after the event ends
     *
     * @var string
     */
    public const string PHASE_PAST = 'past';

    /**
     * Status of an event that takes place as planned
     *
     * @var string
     */
    public const string STATUS_SCHEDULED = 'scheduled';

    /**
     * Status of an event that takes place at a new date, the one it shows
     *
     * @var string
     */
    public const string STATUS_RESCHEDULED = 'rescheduled';

    /**
     * Status of an event that takes place online instead of at its venue
     *
     * @var string
     */
    public const string STATUS_MOVED_ONLINE = 'moved_online';

    /**
     * Status of a cancelled event
     *
     * @var string
     */
    public const string STATUS_CANCELLED = 'cancelled';

    /**
     * Status of a postponed event, which has no new date yet
     *
     * @var string
     */
    public const string STATUS_POSTPONED = 'postponed';

    /**
     * Title
     *
     * @var string
     */
    protected string $title = '';

    /**
     * Slug
     *
     * @var string
     */
    protected string $slug = '';

    /**
     * Series
     *
     * @var Series|null
     */
    protected ?Series $series = null;

    /**
     * Start as local time of the event
     *
     * @var DateTime|null
     */
    protected ?DateTime $start = null;

    /**
     * End as local time of the event
     *
     * @var DateTime|null
     */
    protected ?DateTime $end = null;

    /**
     * When the ticket sales start, as a timestamp from the named points in time, or 0 without them
     *
     * @var integer
     */
    protected int $salesStartAt = EventTimes::NOT_SET;

    /**
     * When the ticket sales end, as a timestamp from the named points in time, or 0 without an end
     *
     * @var integer
     */
    protected int $salesEndAt = EventTimes::NOT_SET;

    /**
     * Time zone
     *
     * @var string
     */
    protected string $timezone = LocalTime::DEFAULT_TIMEZONE;

    /**
     * Main language, as a language tag of BCP 47, or empty for the language of the site
     *
     * @var string
     */
    protected string $mainLanguage = '';

    /**
     * Status: scheduled, rescheduled, postponed, moved_online or cancelled
     *
     * @var string
     */
    protected string $status = self::STATUS_SCHEDULED;

    /**
     * Attendance: offline, online or mixed
     *
     * @var string
     */
    protected string $attendanceMode = 'offline';

    /**
     * Summary as plain text
     *
     * @var string
     */
    protected string $summary = '';

    /**
     * Description
     *
     * @var string
     */
    protected string $description = '';

    /**
     * Venue
     *
     * @var Organization|null
     */
    protected ?Organization $location = null;

    /**
     * Directions to the venue
     *
     * @var string
     */
    protected string $locationDescription = '';

    /**
     * People who organise the event
     *
     * @var ObjectStorage<Person>
     */
    #[Lazy]
    protected ObjectStorage $organizers;

    /**
     * Organisations taking part
     *
     * @var ObjectStorage<Participation>
     */
    #[Lazy]
    protected ObjectStorage $participations;

    /**
     * Programme
     *
     * @var ObjectStorage<Session>
     */
    #[Lazy]
    protected ObjectStorage $sessions;

    /**
     * Coverage
     *
     * @var ObjectStorage<Coverage>
     */
    #[Lazy]
    protected ObjectStorage $coverage;

    /**
     * Uid of the page of the event
     *
     * @var integer
     */
    protected int $page = 0;

    /**
     * Website
     *
     * @var string
     */
    protected string $website = '';

    /**
     * Hashtag
     *
     * @var string
     */
    protected string $hashtag = '';

    /**
     * Address of the tickets
     *
     * @var string
     */
    protected string $ticketUrl = '';

    /**
     * Whether the link to register shows
     *
     * @var boolean
     */
    protected bool $showTicketLink = true;

    /**
     * Description of the tickets
     *
     * @var string
     */
    protected string $ticketDescription = '';

    /**
     * Address of the livestream
     *
     * @var string
     */
    protected string $livestreamUrl = '';

    /**
     * Downloads
     *
     * @var ObjectStorage<FileReference>
     */
    #[Lazy]
    protected ObjectStorage $downloads;

    /**
     * Constructor
     */
    public function __construct()
    {
        $this->initializeObject();
    }

    /**
     * Whether people can register: the link is released, the event has not started yet, it is neither cancelled nor
     * postponed, and its ticket sales, if it names them, run
     *
     * @param DateTimeImmutable|null $now Time, or NULL for now as the context says
     *
     * @return boolean
     */
    public function getIsRegistrationOpen(?DateTimeImmutable $now = null): bool
    {
        $now ??= LocalTime::now();

        return $this->getShowTicketLink()
            && !\in_array($this->status, [self::STATUS_CANCELLED, self::STATUS_POSTPONED], true)
            && ($this->getPhase($now) === self::PHASE_UPCOMING)
            && ($this->salesPhase($now) === 'running');
    }

    /**
     * Start of the ticket sales, from the named points in time
     *
     * @return DateTimeImmutable|null Start in the time zone of the event, or NULL if the event names none
     */
    public function getTicketSalesStart(): ?DateTimeImmutable
    {
        return $this->localTimestamp($this->salesStartAt);
    }

    /**
     * End of the ticket sales, from the named points in time
     *
     * @return DateTimeImmutable|null End in the time zone of the event, or NULL if the event names none
     */
    public function getTicketSalesEnd(): ?DateTimeImmutable
    {
        return $this->localTimestamp($this->salesEndAt);
    }

    /**
     * Initialise the relations, also for objects the persistence creates without constructor
     *
     * @return void
     */
    public function initializeObject(): void
    {
        $this->organizers = new ObjectStorage();
        $this->participations = new ObjectStorage();
        $this->sessions = new ObjectStorage();
        $this->coverage = new ObjectStorage();
        $this->downloads = new ObjectStorage();
    }

    /**
     * Title
     *
     * @return string
     */
    public function getTitle(): string
    {
        return $this->title;
    }

    /**
     * Slug
     *
     * @return string
     */
    public function getSlug(): string
    {
        return $this->slug;
    }

    /**
     * Series
     *
     * @return Series|null Series, or NULL without one
     */
    public function getSeries(): ?Series
    {
        return $this->series;
    }

    /**
     * Start as local time of the event
     *
     * @return DateTime|null Start as local time of the event, or NULL without one
     */
    public function getStart(): ?DateTime
    {
        return $this->start;
    }

    /**
     * End as local time of the event
     *
     * @return DateTime|null End as local time of the event, or NULL without one
     */
    public function getEnd(): ?DateTime
    {
        return $this->end;
    }

    /**
     * Time zone
     *
     * @return string
     */
    public function getTimezone(): string
    {
        return $this->timezone;
    }

    /**
     * Main language, the language most sessions are held in
     *
     * @return string Language tag of BCP 47, such as "en", or an empty string for the language of the site
     */
    public function getMainLanguage(): string
    {
        return $this->mainLanguage;
    }

    /**
     * Status: scheduled, rescheduled, postponed, moved_online or cancelled
     *
     * @return string
     */
    public function getStatus(): string
    {
        return $this->status;
    }

    /**
     * Attendance: offline, online or mixed
     *
     * @return string
     */
    public function getAttendanceMode(): string
    {
        return $this->attendanceMode;
    }

    /**
     * Summary as plain text
     *
     * @return string
     */
    public function getSummary(): string
    {
        return $this->summary;
    }

    /**
     * Description
     *
     * @return string
     */
    public function getDescription(): string
    {
        return $this->description;
    }

    /**
     * Venue
     *
     * @return Organization|null Venue, or NULL without one
     */
    public function getLocation(): ?Organization
    {
        return $this->location;
    }

    /**
     * Directions to the venue
     *
     * @return string
     */
    public function getLocationDescription(): string
    {
        return $this->locationDescription;
    }

    /**
     * People who organise the event
     *
     * @return ObjectStorage<Person>
     */
    public function getOrganizers(): ObjectStorage
    {
        return $this->organizers;
    }

    /**
     * Organisations taking part
     *
     * @return ObjectStorage<Participation>
     */
    public function getParticipations(): ObjectStorage
    {
        return $this->participations;
    }

    /**
     * Programme
     *
     * @return ObjectStorage<Session>
     */
    public function getSessions(): ObjectStorage
    {
        return $this->sessions;
    }

    /**
     * Coverage
     *
     * @return ObjectStorage<Coverage>
     */
    public function getCoverage(): ObjectStorage
    {
        return $this->coverage;
    }

    /**
     * Uid of the page of the event
     *
     * @return integer
     */
    public function getPage(): int
    {
        return $this->page;
    }

    /**
     * Website, only an address in the web
     *
     * @return string Address, or an empty string without one
     */
    public function getWebsite(): string
    {
        return (1 === preg_match('#^https?://\S+$#i', $this->website)) ? $this->website : '';
    }

    /**
     * Hashtag
     *
     * @return string
     */
    public function getHashtag(): string
    {
        return $this->hashtag;
    }

    /**
     * Address of the tickets
     *
     * @return string
     */
    public function getTicketUrl(): string
    {
        return $this->ticketUrl;
    }

    /**
     * Whether the link to register shows: the ticket information shows with an address of the tickets, the link
     * only once an editor releases it
     *
     * @return boolean
     */
    public function getShowTicketLink(): bool
    {
        return $this->showTicketLink && ($this->ticketUrl !== '');
    }

    /**
     * Description of the tickets
     *
     * @return string
     */
    public function getTicketDescription(): string
    {
        return $this->ticketDescription;
    }

    /**
     * Address of the livestream
     *
     * @return string
     */
    public function getLivestreamUrl(): string
    {
        return $this->livestreamUrl;
    }

    /**
     * Downloads
     *
     * @return ObjectStorage<FileReference>
     */
    public function getDownloads(): ObjectStorage
    {
        return $this->downloads;
    }

    /**
     * Start in the time zone of the event
     *
     * @return DateTimeImmutable|null Start, or NULL without one
     */
    public function getStartDate(): ?DateTimeImmutable
    {
        return LocalTime::of($this->start, $this->timezone);
    }

    /**
     * End in the time zone of the event
     *
     * @return DateTimeImmutable|null End, or NULL without one
     */
    public function getEndDate(): ?DateTimeImmutable
    {
        return LocalTime::of($this->end, $this->timezone);
    }

    /**
     * Whether the event lasts more than one day
     *
     * @return boolean
     */
    public function getIsMultiDay(): bool
    {
        $start = $this->getStartDate();
        $end = $this->getEndDate();

        if (!$start instanceof DateTimeImmutable || !$end instanceof DateTimeImmutable) {
            return false;
        }

        return $start->format('Y-m-d') !== $end->format('Y-m-d');
    }

    /**
     * When the event is over: at its end, or without one at the midnight after its start, in its time zone
     *
     * @return DateTimeImmutable|null Time, or NULL without start and end
     */
    public function getOverDate(): ?DateTimeImmutable
    {
        return EventTimes::over($this->getStartDate(), $this->getEndDate());
    }

    /**
     * Whether the event is over
     *
     * @return boolean
     */
    public function getIsPast(): bool
    {
        return $this->getPhase() === self::PHASE_PAST;
    }

    /**
     * Phase of the event at a time: "upcoming" before it starts, "running" while it lasts and "past" after it ends
     *
     * An event without a start is upcoming, an event without an end lasts until the midnight after its start.
     *
     * @param DateTimeImmutable|null $now Time, or NULL for now as the context says
     *
     * @return string Phase
     */
    public function getPhase(?DateTimeImmutable $now = null): string
    {
        $now ??= LocalTime::now();
        $start = $this->getStartDate();
        $end = $this->getOverDate();
        if (($end instanceof DateTimeImmutable) && ($end < $now)) {
            return self::PHASE_PAST;
        }

        return (($start instanceof DateTimeImmutable) && ($start <= $now)) ? self::PHASE_RUNNING : self::PHASE_UPCOMING;
    }

    /**
     * Next time that the page of the event changes: when it enters its next phase, or its ticket sales start or end
     *
     * @param DateTimeImmutable|null $now Time, or NULL for now as the context says
     *
     * @return DateTimeImmutable|null Time, or NULL if nothing changes any more
     */
    public function getNextChange(?DateTimeImmutable $now = null): ?DateTimeImmutable
    {
        $now ??= LocalTime::now();
        $changes = array_filter(
            [$this->getNextPhaseChange($now), $this->getTicketSalesStart(), $this->getTicketSalesEnd()],
            static fn(?DateTimeImmutable $change): bool => $change instanceof DateTimeImmutable && $change >= $now,
        );

        return $changes === [] ? null : min($changes);
    }

    /**
     * Time the event enters its next phase
     *
     * @param DateTimeImmutable|null $now Time, or NULL for now as the context says
     *
     * @return DateTimeImmutable|null Time, or NULL if the event is over or has no start
     */
    public function getNextPhaseChange(?DateTimeImmutable $now = null): ?DateTimeImmutable
    {
        $now ??= LocalTime::now();
        foreach ([$this->getStartDate(), $this->getOverDate()] as $change) {
            if (($change instanceof DateTimeImmutable) && ($change >= $now)) {
                return $change;
            }
        }

        return null;
    }

    /**
     * Status that visitors need to know, as it changes the date or the place: every one but "scheduled"
     *
     * @return string Status, or an empty string if the event takes place as planned
     */
    public function getNotedStatus(): string
    {
        $noted = [self::STATUS_RESCHEDULED, self::STATUS_POSTPONED, self::STATUS_MOVED_ONLINE, self::STATUS_CANCELLED];

        return \in_array($this->status, $noted, true) ? $this->status : '';
    }

    /**
     * Venue where the event takes place, unless it moved online
     *
     * @return Organization|null Venue, or NULL without one
     */
    public function getVenue(): ?Organization
    {
        return ($this->status === self::STATUS_MOVED_ONLINE) ? null : $this->location;
    }

    /**
     * Why the released link to register does not show
     *
     * @param DateTimeImmutable|null $now Time, or NULL for now as the context says
     *
     * @return string "postponed" until the event has a new date, "started" once it has started, "ended" once its ticket
     *                sales have ended, "upcoming" until they start, or an empty string if the link shows or an editor
     *                holds it back
     */
    public function getRegistrationClosedReason(?DateTimeImmutable $now = null): string
    {
        $now ??= LocalTime::now();
        if (!$this->getShowTicketLink() || $this->getIsRegistrationOpen($now)) {
            return '';
        }

        if ($this->status === self::STATUS_POSTPONED) {
            return 'postponed';
        }

        return ($this->getPhase($now) === self::PHASE_UPCOMING) ? $this->salesPhase($now) : 'started';
    }

    /**
     * Whether the event is cancelled
     *
     * @return boolean
     */
    public function getIsCancelled(): bool
    {
        return $this->status === self::STATUS_CANCELLED;
    }

    /**
     * Sessions in the order of the programme: by start, and by title if they start at the same time
     *
     * Titles compare as the legacy website compared them, in natural order and regardless of case. Sessions without a
     * start come last.
     *
     * @return list<Session>
     */
    public function getProgramme(): array
    {
        $sessions = $this->sessions->toArray();
        usort($sessions, static function (Session $first, Session $second): int {
            $firstStart = $first->getStart()?->getTimestamp() ?? PHP_INT_MAX;
            $secondStart = $second->getStart()?->getTimestamp() ?? PHP_INT_MAX;

            $order = $firstStart <=> $secondStart;

            return ($order !== 0) ? $order : strnatcasecmp($first->getTitle(), $second->getTitle());
        });

        return $sessions;
    }

    /**
     * Whether the sessions fall on more than one day, so that the programme shows them by day
     *
     * @return boolean
     */
    public function getIsProgrammeMultiDay(): bool
    {
        $days = array_map(static fn(Session $session): string => $session->getDay(), $this->getProgramme());

        return \count(array_unique(array_filter($days, static fn(string $day): bool => $day !== ''))) > 1;
    }

    /**
     * Speakers of all sessions, in the order their sessions were created, as on the legacy website
     *
     * @return list<Person>
     */
    public function getSpeakers(): array
    {
        $sessions = $this->sessions->toArray();
        usort($sessions, static fn(Session $first, Session $second): int => $first->getUid() <=> $second->getUid());
        $speakers = [];
        foreach ($sessions as $session) {
            foreach ($session->getSpeakers() as $speaker) {
                $speakers[spl_object_id($speaker)] = $speaker;
            }
        }

        return array_values($speakers);
    }

    /**
     * Organisations taking part, by role: initiators, sponsors and supporters
     *
     * @return array<string, list<Participation>>
     */
    public function getParticipationsByRole(): array
    {
        $roles = ['initiator' => [], 'sponsor' => [], 'supporter' => []];
        foreach ($this->participations as $participation) {
            if (($participation->getOrganization() === null) || !isset($roles[$participation->getRole()])) {
                continue;
            }

            $roles[$participation->getRole()][] = $participation;
        }

        return array_filter($roles, static fn(array $participations): bool => $participations !== []);
    }

    /**
     * Status as a value of schema.org
     *
     * @return string
     */
    public function getSchemaStatus(): string
    {
        return 'https://schema.org/' . match ($this->status) {
            'rescheduled' => 'EventRescheduled',
            'postponed' => 'EventPostponed',
            'moved_online' => 'EventMovedOnline',
            'cancelled' => 'EventCancelled',
            default => 'EventScheduled',
        };
    }

    /**
     * Attendance mode as a value of schema.org
     *
     * @return string
     */
    public function getSchemaAttendanceMode(): string
    {
        return 'https://schema.org/' . match ($this->attendanceMode) {
            'online' => 'OnlineEventAttendanceMode',
            'mixed' => 'MixedEventAttendanceMode',
            default => 'OfflineEventAttendanceMode',
        };
    }

    /**
     * Whether the ticket sales are ahead, run or have ended; without them, they run until the event starts
     *
     * @param DateTimeImmutable $now Time
     *
     * @return string "upcoming", "running" or "ended"
     */
    private function salesPhase(DateTimeImmutable $now): string
    {
        $start = $this->getTicketSalesStart();
        if ($start instanceof DateTimeImmutable && $start > $now) {
            return 'upcoming';
        }

        $end = $this->getTicketSalesEnd();

        return ($end instanceof DateTimeImmutable && $end <= $now) ? 'ended' : 'running';
    }

    /**
     * A stored timestamp in the time zone of the event
     *
     * @param integer $timestamp Timestamp, or 0 without one
     *
     * @return DateTimeImmutable|null Time, or NULL without one
     */
    private function localTimestamp(int $timestamp): ?DateTimeImmutable
    {
        if ($timestamp === EventTimes::NOT_SET) {
            return null;
        }

        return new DateTimeImmutable()->setTimestamp($timestamp)->setTimezone(LocalTime::zone($this->timezone));
    }
}
