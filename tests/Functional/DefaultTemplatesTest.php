<?php

/**
 * Default templates of tw-events, which sites without templates of their own use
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
use Dom\Element;
use Dom\HTMLDocument;
use InvalidArgumentException;
use Override;
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Container\ContainerExceptionInterface;
use Psr\Http\Message\ServerRequestInterface;
use Tollwerk\TwBase\StructuredData\StructuredDataGraph;
use Tollwerk\TwEvents\Domain\Model\Event;
use Tollwerk\TwEvents\Domain\Model\Person;
use Tollwerk\TwEvents\Domain\Repository\EventRepository;
use Tollwerk\TwEvents\Domain\Repository\OrganizationRepository;
use Tollwerk\TwEvents\Domain\Repository\PersonRepository;
use Tollwerk\TwEvents\Domain\Repository\SessionRepository;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Context\DateTimeAspect;
use TYPO3\CMS\Core\Core\SystemEnvironmentBuilder;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Http\Uri;
use TYPO3\CMS\Core\Site\Entity\SiteLanguage;
use TYPO3\CMS\Extbase\Mvc\ExtbaseRequestParameters;
use TYPO3\CMS\Extbase\Mvc\Request;
use TYPO3\CMS\Extbase\Persistence\Exception\InvalidQueryException;
use TYPO3\CMS\Fluid\Core\Rendering\RenderingContextFactory;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;
use TYPO3Fluid\Fluid\View\TemplateView;

/**
 * Default templates of tw-events, which sites without templates of their own use
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwEvents
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-events
 */
final class DefaultTemplatesTest extends FunctionalTestCase
{
    /**
     * Templates of tw-events
     *
     * @var string
     */
    private const string TEMPLATES = __DIR__ . '/../../Resources/Private/';

    /**
     * System extensions tw_base needs
     *
     * @var non-empty-string[]
     */
    #[Override]
    protected array $coreExtensionsToLoad = ['filemetadata', 'felogin', 'rte_ckeditor'];

    /**
     * Extensions of the project
     *
     * @var non-empty-string[]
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
     * Set up the events, and a session of the Summit 2099 by Grace Hopper that has no start yet
     *
     * @return void
     *
     * @throws DBALException If the session cannot be added
     */
    #[Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/Fixtures/Frontend.csv');
        $this->getConnectionPool()->getConnectionForTable('tx_twevents_session')->insert('tx_twevents_session', [
            'uid' => 10,
            'pid' => 6,
            'event' => 2,
            'title' => 'Closing',
            'slug' => 'closing',
            'type' => 'talk',
            'start' => null,
            'speakers' => 1,
        ]);
        $this->getConnectionPool()->getConnectionForTable('tx_twevents_session_speaker_mm')->insert(
            'tx_twevents_session_speaker_mm',
            ['uid_local' => 10, 'uid_foreign' => 2, 'sorting' => 1],
        );
        $this->getConnectionPool()->getConnectionForTable('tx_twevents_event')
            ->update('tx_twevents_event', ['sessions' => 2], ['uid' => 2]);
    }

    /**
     * A programme on one day lists sessions without a start under a heading of their own, even if the event lasts
     * longer
     *
     * @return void
     *
     * @throws ContainerExceptionInterface If a service is missing
     * @throws InvalidArgumentException If the request is invalid
     */
    public function testSessionsWithoutStartHaveAHeadingOfTheirOwn(): void
    {
        $event = $this->get(EventRepository::class)->findByUid(2);

        $page = $this->render('<twc:event.part.schedule event="{event}" />', ['event' => $event], true);

        self::assertSame(['Schedule', 'Not scheduled yet'], $this->texts($page, 'h1, h2, h3'));
        self::assertSame(
            ['schedule-2099-06-01', 'schedule-unscheduled'],
            array_map(
                static fn(Element $day): string => (string) $day->getAttribute('id'),
                iterator_to_array($page->querySelectorAll('.Schedule__day')),
            ),
        );
    }

    /**
     * A programme shows its days once the sessions fall on several, even if the event names no end
     *
     * @return void
     *
     * @throws ContainerExceptionInterface If a service is missing
     * @throws InvalidArgumentException If the request is invalid
     * @throws DBALException If the event cannot be changed
     */
    public function testSessionsOnSeveralDaysShowTheDays(): void
    {
        $this->getConnectionPool()->getConnectionForTable('tx_twevents_event')
            ->update('tx_twevents_event', ['end' => null, 'sessions' => 3], ['uid' => 2]);
        $this->getConnectionPool()->getConnectionForTable('tx_twevents_session')->insert('tx_twevents_session', [
            'uid' => 11,
            'pid' => 6,
            'event' => 2,
            'title' => 'Day two keynote',
            'slug' => 'day-two-keynote',
            'type' => 'talk',
            'start' => '2099-06-02 09:00:00',
            'duration' => 45,
        ]);
        $event = $this->get(EventRepository::class)->findByUid(2);

        $page = $this->render('<twc:event.part.schedule event="{event}" />', ['event' => $event], true);

        self::assertSame(
            ['Schedule', 'Monday, June 1', 'Tuesday, June 2', 'Not scheduled yet'],
            $this->texts($page, 'h1, h2, h3'),
        );
    }

    /**
     * Across the end of summer time, start and end each name the abbreviation of their time zone
     *
     * @return void
     *
     * @throws ContainerExceptionInterface If a service is missing
     * @throws InvalidArgumentException If the request is invalid
     * @throws DateInvalidTimeZoneException If the time zone is invalid
     * @throws DateMalformedStringException If a date is invalid
     */
    public function testRangeAcrossSummerTimeNamesBothZones(): void
    {
        $berlin = new DateTimeZone('Europe/Berlin');
        $variables = [
            'start' => new DateTimeImmutable('2099-10-24 10:00', $berlin),
            'end' => new DateTimeImmutable('2099-10-26 18:00', $berlin),
        ];

        $page = $this->render('<twc:event.dateRange start="{start}" end="{end}" />', $variables, true);
        self::assertSame(['CEST', 'CET'], $this->texts($page, 'abbr'));

        $variables['end'] = new DateTimeImmutable('2099-10-24 18:00', $berlin);
        $page = $this->render('<twc:event.dateRange start="{start}" end="{end}" />', $variables, true);
        self::assertSame(['CEST'], $this->texts($page, 'abbr'));
    }

    /**
     * Pages, and how they show a range in New York
     *
     * @return array<string, array{string, string, string}>
     */
    public static function localRanges(): array
    {
        return [
            'English' => ['en_US.UTF-8', 'May 15, 2019, 6:30 PM – 10:00 PM EDT', 'Wednesday, May 15'],
            'German' => ['de_DE.UTF-8', '15. Mai 2019, 18:30 – 22:00 EDT', 'Mittwoch, 15. Mai'],
        ];
    }

    /**
     * Dates and times are in the language of the page and the time zone of the event
     *
     * @param string $locale Locale of the page
     * @param string $range  Expected range
     * @param string $day    Expected day of a programme
     *
     * @return void
     *
     * @throws ContainerExceptionInterface If a service is missing
     * @throws InvalidArgumentException If the request is invalid
     * @throws DateInvalidTimeZoneException If the time zone is invalid
     * @throws DateMalformedStringException If a date is invalid
     */
    #[DataProvider('localRanges')]
    public function testDatesFollowTheLanguageOfThePage(string $locale, string $range, string $day): void
    {
        $newYork = new DateTimeZone('America/New_York');
        $variables = [
            'start' => new DateTimeImmutable('2019-05-15 18:30', $newYork),
            'end' => new DateTimeImmutable('2019-05-15 22:00', $newYork),
        ];

        $page = $this->render('<twc:event.dateRange start="{start}" end="{end}" />', $variables, true, $locale);
        self::assertSame([$range], $this->texts($page, 'body'));
        $page = $this->render(
            '{events:format.date(date: start, format: \'day\')}',
            $variables,
            true,
            $locale,
        );
        self::assertSame([$day], $this->texts($page, 'body'));
    }

    /**
     * An event without an end keeps its livestream until the midnight after its start
     *
     * @return void
     *
     * @throws ContainerExceptionInterface If a service is missing
     * @throws InvalidArgumentException If the request is invalid
     * @throws DBALException If the event cannot be changed
     * @throws DateInvalidTimeZoneException If the time zone is invalid
     * @throws DateMalformedStringException If a date is invalid
     */
    public function testLivestreamLastsUntilMidnightWithoutEnd(): void
    {
        $this->getConnectionPool()->getConnectionForTable('tx_twevents_event')->update(
            'tx_twevents_event',
            ['end' => null, 'livestream_url' => 'https://stream.example.org/meetup'],
            ['uid' => 1],
        );
        $berlin = new DateTimeZone('Europe/Berlin');

        $this->simulateTime(new DateTimeImmutable('2019-05-15 21:00', $berlin));
        $event = $this->get(EventRepository::class)->findByUid(1);
        $page = $this->render('<twc:event.part.livestream event="{event}" />', ['event' => $event], true);
        self::assertCount(1, $page->querySelectorAll('#livestream a[href="https://stream.example.org/meetup"]'));

        $this->simulateTime(new DateTimeImmutable('2019-05-16 00:30', $berlin));
        $page = $this->render('<twc:event.part.livestream event="{event}" />', ['event' => $event], true);
        self::assertCount(0, $page->querySelectorAll('#livestream'));
    }

    /**
     * The preview at a simulated time shows the event as it is then, with the link to register
     *
     * @return void
     *
     * @throws ContainerExceptionInterface If a service is missing
     * @throws InvalidArgumentException If the request is invalid
     * @throws DBALException If the event cannot be changed
     * @throws DateInvalidTimeZoneException If the time zone is invalid
     * @throws DateMalformedStringException If a date is invalid
     */
    public function testPhaseFollowsTheTimeOfTheContext(): void
    {
        $this->getConnectionPool()->getConnectionForTable('tx_twevents_event')->update(
            'tx_twevents_event',
            ['ticket_url' => 'https://tickets.example.org/meetup-8'],
            ['uid' => 1],
        );
        $this->simulateTime(new DateTimeImmutable('2019-05-01 12:00', new DateTimeZone('Europe/Berlin')));
        $event = $this->get(EventRepository::class)->findByUid(1);

        $page = $this->render('<twc:event.part.tickets event="{event}" />', ['event' => $event], true);

        $links = $page->querySelectorAll('.Event__ticket-link[href="https://tickets.example.org/meetup-8"]');
        self::assertCount(1, $links);
    }

    /**
     * Statuses, the note they show, and whether the event names its venue
     *
     * @return array<string, array{string, string|null, boolean}>
     */
    public static function statuses(): array
    {
        return [
            'scheduled' => ['scheduled', null, true],
            'rescheduled' => ['rescheduled', 'This event was rescheduled; the date shown is the new one.', true],
            'postponed' => ['postponed', 'This event was postponed; the new date will follow.', true],
            'moved online' => ['moved_online', 'This event was moved online.', false],
            'cancelled' => ['cancelled', 'This event was cancelled.', true],
        ];
    }

    /**
     * The basics, the teaser and the page of a session note every status but "scheduled", and an event moved online
     * names no venue
     *
     * @param string      $status Status
     * @param string|null $note   Note, or NULL for none
     * @param boolean     $venue  Whether the event names its venue
     *
     * @return void
     *
     * @throws ContainerExceptionInterface If a service is missing
     * @throws InvalidArgumentException If the request is invalid
     * @throws DBALException If the event cannot be changed
     */
    #[DataProvider('statuses')]
    public function testStatusesShowWhatTheyChange(string $status, ?string $note, bool $venue): void
    {
        $this->getConnectionPool()->getConnectionForTable('tx_twevents_event')
            ->update('tx_twevents_event', ['status' => $status], ['uid' => 1]);
        $event = $this->get(EventRepository::class)->findByUid(1);
        self::assertInstanceOf(Event::class, $event);
        // The break, which has no description that would need the TypoScript of the frontend
        $session = $this->get(SessionRepository::class)->findByUid(2);
        $notes = ($note === null) ? [] : [$note];
        $variables = ['event' => $event, 'session' => $session];

        $basics = $this->render('<twc:event.part.basics event="{event}" />', $variables, true);
        self::assertSame($notes, $this->texts($basics, '.Event__status'));
        self::assertCount($venue ? 1 : 0, $basics->querySelectorAll('.Event__where'));
        $teaser = $this->render('<twc:event.teaser event="{event}" />', $variables, true);
        self::assertSame($notes, $this->texts($teaser, '.EventTeaser__status'));
        self::assertCount($venue ? 1 : 0, $teaser->querySelectorAll('.EventTeaser__where'));
        $location = $this->render('<twc:event.part.location event="{event}" />', $variables, true);
        self::assertCount($venue ? 1 : 0, $location->querySelectorAll('#location'));
        $page = $this->render('<twc:event.session event="{event}" session="{session}" />', $variables, true);
        self::assertSame($notes, $this->texts($page, '.Session__status'));
    }

    /**
     * Times, statuses, and why the released link to register does not show then
     *
     * @return array<string, array{string, string, list<string>}>
     */
    public static function closedRegistrations(): array
    {
        return [
            'open' => ['2019-05-01 12:00', 'scheduled', []],
            'postponed' => ['2019-05-01 12:00', 'postponed', ['Registration will reopen once the new date is set.']],
            'started' => ['2019-05-15 19:00', 'scheduled', ['Registration has closed, as the event has started.']],
        ];
    }

    /**
     * The tickets say why the released link to register does not show
     *
     * @param string       $now     Time in Berlin
     * @param string       $status  Status
     * @param list<string> $reasons Expected reasons
     *
     * @return void
     *
     * @throws ContainerExceptionInterface If a service is missing
     * @throws InvalidArgumentException If the request is invalid
     * @throws DBALException If the event cannot be changed
     * @throws DateInvalidTimeZoneException If the time zone is invalid
     * @throws DateMalformedStringException If a date is invalid
     */
    #[DataProvider('closedRegistrations')]
    public function testTicketsSayWhyTheLinkIsMissing(string $now, string $status, array $reasons): void
    {
        $this->getConnectionPool()->getConnectionForTable('tx_twevents_event')->update(
            'tx_twevents_event',
            ['status' => $status, 'ticket_url' => 'https://tickets.example.org/meetup-8'],
            ['uid' => 1],
        );
        $this->simulateTime(new DateTimeImmutable($now, new DateTimeZone('Europe/Berlin')));
        $event = $this->get(EventRepository::class)->findByUid(1);

        $page = $this->render('<twc:event.part.tickets event="{event}" />', ['event' => $event], true);

        self::assertSame($reasons, $this->texts($page, '.Event__ticket-closed'));
        self::assertCount(($reasons === []) ? 1 : 0, $page->querySelectorAll('.Event__ticket-link'));
    }

    /**
     * The profile of a speaker gives no date for a session without a start
     *
     * @return void
     *
     * @throws ContainerExceptionInterface If a service is missing
     * @throws InvalidArgumentException If the request is invalid
     * @throws InvalidQueryException If a query is invalid
     */
    public function testProfileGivesNoDateWithoutStart(): void
    {
        $person = $this->get(PersonRepository::class)->findByUid(2);
        self::assertInstanceOf(Person::class, $person);
        $sessions = $this->get(SessionRepository::class)->findBySpeaker($person);

        $page = $this->render('Templates/Person/Show.html', [
            'person' => $person,
            'sessions' => $sessions,
            'organizedEvents' => [],
        ]);

        self::assertSame(
            ['Accessible forms, Meetup #8, May 15, 2019', 'Closing, Summit 2099'],
            $this->texts($page, '.SessionList__item'),
        );
        self::assertCount(0, $page->querySelectorAll('time[datetime=""]'));
    }

    /**
     * The basics link the location only if the page shows it
     *
     * @return void
     *
     * @throws ContainerExceptionInterface If a service is missing
     * @throws InvalidArgumentException If the request is invalid
     */
    public function testBasicsLinkTheLocationOnlyIfThePageShowsIt(): void
    {
        $event = $this->get(EventRepository::class)->findByUid(1);
        self::assertInstanceOf(Event::class, $event);
        $template = 'Templates/Event/Show.html';

        $without = $this->render($template, [
            'event' => $event,
            'parts' => ['basics'],
            'hasPart' => ['basics' => true],
        ]);
        $with = $this->render($template, [
            'event' => $event,
            'parts' => ['basics', 'location'],
            'hasPart' => ['basics' => true, 'location' => true],
        ]);

        self::assertSame(['At tollwerk, Nürnberg'], $this->texts($without, '.Event__where'));
        self::assertCount(0, $without->querySelectorAll('.Event__where a'));
        self::assertSame('#location', $with->querySelector('.Event__where a')?->getAttribute('href'));
        self::assertNotNull($with->querySelector('#location'));
    }

    /**
     * Cards show the details chosen for them, texts and addresses in their order
     *
     * @return void
     *
     * @throws ContainerExceptionInterface If a service is missing
     * @throws InvalidArgumentException If the request is invalid
     */
    public function testCardsShowTheChosenDetails(): void
    {
        $person = $this->render('<twc:event.person.card person="{person}" details="{details}" />', [
            'person' => $this->get(PersonRepository::class)->findByUid(1),
            'details' => ['photo' => false, 'texts' => ['summary'], 'contacts' => ['github', 'website']],
        ], true);
        $card = '<twc:event.organization.card organization="{organization}" details="{details}" />';
        $organization = $this->render($card, [
            'organization' => $this->get(OrganizationRepository::class)->findByUid(1),
            'details' => [
                'logo' => false,
                'address' => false,
                'contacts' => ['mastodon', 'website'],
                'description' => true,
            ],
        ], true);

        self::assertSame(['Writes the first programs.'], $this->texts($person, '.PersonCard__summary'));
        self::assertSame(['GitHub', 'Website'], $this->texts($person, '.Contacts a'));
        self::assertCount(0, $organization->querySelectorAll('.Address'));
        self::assertSame(['Mastodon', 'Website'], $this->texts($organization, '.Contacts a'));
    }

    /**
     * The hosts of an event show the details of the site settings, or those of the legacy website without settings
     *
     * @return void
     *
     * @throws ContainerExceptionInterface If a service is missing
     * @throws InvalidArgumentException If the request is invalid
     */
    public function testHostsShowTheDetailsOfTheSiteSettings(): void
    {
        $event = $this->get(EventRepository::class)->findByUid(1);

        $variables = ['event' => $event, 'parts' => ['organizers'], 'hasPart' => []];
        $page = $this->render('Templates/Event/Show.html', $variables);

        self::assertSame(['Writes the first programs.'], $this->texts($page, '.PersonCard__summary'));
        self::assertSame(['Website', 'GitHub'], $this->texts($page, '.Contacts a'));
    }

    /**
     * A record described inside a part with a main entity of its own leaves that part as it was, and stays the main
     * entity of the page after it
     *
     * @return void
     *
     * @throws ContainerExceptionInterface If a service is missing
     * @throws InvalidArgumentException If the request is invalid
     */
    public function testRecordBecomesTheMainEntityOfThePage(): void
    {
        $graph = $this->get(StructuredDataGraph::class);
        $graph->reset();
        $source = '<base:structuredData.entityContext.wrap id="https://example.org/#part">'
            . '<events:structuredData record="{event}" />'
            . '<span class="inside">{base:structuredData.entityContext.get()}</span>'
            . '</base:structuredData.entityContext.wrap>';
        $event = $this->get(EventRepository::class)->findByUid(2);

        $page = $this->render($source, ['event' => $event], true);

        self::assertSame(['https://example.org/#part'], $this->texts($page, '.inside'));
        // The request has no site, so the event has no address and gets an id on the page
        self::assertSame('http://localhost/event#event-2', $graph->mainEntity());
    }

    /**
     * Let the context say another time, as the preview of the backend does
     *
     * @param DateTimeImmutable $time Time
     *
     * @return void
     *
     * @throws ContainerExceptionInterface If the context is missing
     */
    private function simulateTime(DateTimeImmutable $time): void
    {
        $this->get(Context::class)->setAspect('date', new DateTimeAspect($time));
    }

    /**
     * Render a template of tw-events, or the source of one
     *
     * @param string               $template  Path below "Resources/Private", such as "Templates/Event/Show.html"
     * @param array<string, mixed> $variables Variables
     * @param boolean              $isSource  Whether the template is the source itself instead of a path
     * @param string               $locale    Locale of the page
     *
     * @return HTMLDocument
     *
     * @throws ContainerExceptionInterface If a service is missing
     * @throws InvalidArgumentException If the request is invalid
     */
    private function render(
        string $template,
        array $variables,
        bool $isSource = false,
        string $locale = 'en_US.UTF-8',
    ): HTMLDocument {
        $parameters = new ExtbaseRequestParameters()->setControllerExtensionName('TwEvents');
        $request = new Request(
            new ServerRequest('http://localhost/event')
                ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_FE)
                ->withAttribute('language', new SiteLanguage(0, $locale, new Uri('http://localhost/'), []))
                ->withAttribute('extbase', $parameters),
        );
        $context = $this->get(RenderingContextFactory::class)->create([], $request);
        $context->setAttribute(ServerRequestInterface::class, $request);
        $paths = $context->getTemplatePaths();
        if ($isSource) {
            $paths->setTemplateSource($template);
        } else {
            $paths->setTemplatePathAndFilename(self::TEMPLATES . $template);
        }

        $view = new TemplateView($context);
        $view->assignMultiple($variables);
        $output = $view->render();
        self::assertIsString($output);

        return HTMLDocument::createFromString('<!doctype html>' . $output, LIBXML_NOERROR);
    }

    /**
     * Texts of the elements that match a selector, without surrounding and repeated white space
     *
     * @param HTMLDocument $page     Page
     * @param string       $selector Selector
     *
     * @return list<string>
     */
    private function texts(HTMLDocument $page, string $selector): array
    {
        return array_values(array_map(
            static fn(Element $element): string => trim(
                (string) preg_replace('/\s+/', ' ', (string) $element->textContent),
            ),
            iterator_to_array($page->querySelectorAll($selector)),
        ));
    }
}
