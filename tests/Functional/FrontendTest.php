<?php

/**
 * Tests of the pages that the plugins of tw-events render with their default templates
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

use Doctrine\DBAL\Exception as DBALException;
use Dom\Element;
use Dom\HTMLDocument;
use GdImage;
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
use TYPO3\CMS\Core\Resource\File;
use TYPO3\CMS\Core\Resource\ResourceFactory;
use TYPO3\CMS\Core\Resource\StorageRepository;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequest;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * The plugins render events, sessions, people and organisations in a site without templates of its own
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwEvents
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-events
 */
final class FrontendTest extends FunctionalTestCase
{
    /**
     * Extensions of the core to load
     *
     * @var array<non-empty-string>
     */
    #[Override]
    protected array $coreExtensionsToLoad = ['filemetadata', 'felogin', 'rte_ckeditor', 'fluid_styled_content'];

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
     * Set up the records and a site that renders the content of its pages with the sets of tw-events
     *
     * @return void
     *
     * @throws RuntimeException If the folder of the site configuration cannot be created
     * @throws ContainerExceptionInterface If the wizard is not available
     * @throws DBALException If the events cannot be read or written
     */
    #[Override]
    protected function setUp(): void
    {
        // Cached pages stay in the database, to see their tags and lifetime; addresses need no cHash
        $this->configurationToUseInTestInstance = [
            'SYS' => [
                'caching' => ['cacheConfigurations' => ['pages' => ['backend' => Typo3DatabaseBackend::class]]],
                'features' => ['frontend.cache.autoTagging' => true],
            ],
            'FE' => ['cacheHash' => ['enforceValidation' => false]],
            // Images are processed with ImageMagick, as in production and in the pipeline
            'GFX' => ['processor' => 'ImageMagick', 'processor_path' => '/usr/bin/'],
        ];
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/Fixtures/Frontend.csv');
        // Events written past DataHandler need their points in time, as after the upgrade wizard
        $this->get(EventTimesUpgradeWizard::class)->executeUpdate();
        $sites = $this->instancePath . '/typo3conf/sites/events';
        GeneralUtility::mkdir_deep($sites);
        file_put_contents($sites . '/config.yaml', <<<'YAML'
            rootPageId: 1
            base: 'http://localhost/'
            dependencies:
              - typo3/fluid-styled-content
              - tollwerk/tw-events
            languages:
              - title: English
                languageId: 0
                base: /
                locale: en_US.UTF-8
              - title: German
                languageId: 1
                base: /de/
                locale: de_DE.UTF-8
                fallbackType: fallback
                fallbacks: '0'
            YAML);
        // Plugins render as content elements, whose TypoScript fluid_styled_content brings, in a small layout
        file_put_contents($sites . '/setup.typoscript', <<<'TYPOSCRIPT'
            page = PAGE
            page.10 = FLUIDTEMPLATE
            page.10.file = EXT:tw_events/tests/Functional/Fixtures/Page/Page.html
            lib.content < styles.content.get
            TYPOSCRIPT);
    }

    /**
     * The list shows every event, and the event shows its programme, hosts and sponsors
     *
     * @return void
     *
     * @throws InvalidArgumentException If the request is invalid
     */
    public function testEvents(): void
    {
        $list = $this->page('/event');
        self::assertStringContainsString('Meetup #8', $list->body->textContent ?? '');
        self::assertStringContainsString('Summit 2099', $list->body->textContent ?? '');

        $event = $this->page('/event/meetup-8');
        $text = $event->body->textContent ?? '';
        foreach (['Accessible forms', 'Ada Lovelace', 'tollwerk', 'Recap'] as $expected) {
            self::assertStringContainsString($expected, $text);
        }

        self::assertSame('Meetup #8', $this->itemName($event));
        self::assertNotNull($event->querySelector('script[type="application/ld+json"]'));
    }

    /**
     * A session shows its speakers, notes and coverage; a session of another event is not found
     *
     * @return void
     *
     * @throws InvalidArgumentException If the request is invalid
     */
    public function testSession(): void
    {
        $session = $this->page('/event/meetup-8/accessible-forms');
        self::assertSame('Accessible forms', $this->itemName($session));
        $text = $session->body->textContent ?? '';
        foreach (['Meetup #8', 'Grace Hopper', 'Use labels.', 'Slides'] as $expected) {
            self::assertStringContainsString($expected, $text);
        }

        // A note is no quotation, and its author stands outside its text
        self::assertCount(0, $session->querySelectorAll('.Session__notes blockquote'));
        self::assertSame('Use labels.', trim((string) $session->querySelector('.Note__content')?->textContent));
        self::assertStringStartsWith('By ', (string) $session->querySelector('.Note > .Note__author')?->textContent);

        self::assertSame(404, $this->request('/event/summit/accessible-forms')->getStatusCode());
    }

    /**
     * The list shows the public people, and a profile shows the events and sessions of the person
     *
     * @return void
     *
     * @throws InvalidArgumentException If the request is invalid
     */
    public function testPeople(): void
    {
        $text = $this->page('/people')->body->textContent ?? '';
        self::assertStringContainsString('Ada Lovelace', $text);
        self::assertStringContainsString('Grace Hopper', $text);

        self::assertStringContainsString('Meetup #8', $this->page('/people/ada-lovelace')->body->textContent ?? '');
        $grace = $this->page('/people/grace-hopper')->body->textContent ?? '';
        self::assertStringContainsString('Accessible forms', $grace);
    }

    /**
     * Without events or sessions, a person with a private profile has no page
     *
     * @return void
     *
     * @throws InvalidArgumentException If the request is invalid
     * @throws DBALException If a record cannot be changed
     */
    public function testPrivateProfile(): void
    {
        $this->getConnectionPool()->getConnectionForTable('fe_users')
            ->update('fe_users', ['tx_twaccounts_public' => 0], ['uid' => 1]);
        $this->getConnectionPool()->getConnectionForTable('tx_twevents_event')
            ->update('tx_twevents_event', ['hidden' => 1], ['uid' => 1]);

        self::assertSame(404, $this->request('/people/ada-lovelace')->getStatusCode());
        self::assertStringNotContainsString('Ada Lovelace', $this->page('/people')->body->textContent ?? '');
    }

    /**
     * The list shows the organisations, and a profile shows the events the organisation took part in
     *
     * @return void
     *
     * @throws InvalidArgumentException If the request is invalid
     */
    public function testOrganizations(): void
    {
        self::assertStringContainsString('tollwerk', $this->page('/organizations')->body->textContent ?? '');
        $text = $this->page('/organizations/tollwerk')->body->textContent ?? '';
        self::assertStringContainsString('Meetup #8', $text);
    }

    /**
     * Chosen people and organisations appear in their order, beside a list of cancelled events
     *
     * @return void
     *
     * @throws InvalidArgumentException If the request is invalid
     */
    public function testChosenRecords(): void
    {
        $text = $this->page('/initiative')->body->textContent ?? '';
        self::assertLessThan(strpos($text, 'Ada Lovelace'), strpos($text, 'Grace Hopper'));
        self::assertStringContainsString('tollwerk', $text);
        self::assertStringContainsString('Summit 2099', $text);
    }

    /**
     * An event on a page of its own shows the parts the plugin chooses
     *
     * @return void
     *
     * @throws InvalidArgumentException If the request is invalid
     */
    public function testEventOnAPageOfItsOwn(): void
    {
        $event = $this->page('/event/summit-2099');
        self::assertSame('Summit 2099', $this->itemName($event));
        self::assertStringContainsString('Opening', $event->body->textContent ?? '');
    }

    /**
     * A page that links the page of an event stays in the cache only while that page stays as it is
     *
     * @return void
     *
     * @throws InvalidArgumentException If the request is invalid
     * @throws ContainerExceptionInterface If a service is missing
     * @throws DBALException If the page or the cache cannot be read
     */
    public function testLinksToThePageOfAnEventTagThePage(): void
    {
        $end = time() + 3600;
        $pages = $this->get(ConnectionPool::class)->getConnectionForTable('pages');
        $pages->update('pages', ['endtime' => $end], ['uid' => 5]);

        self::assertStringContainsString('/event/summit-2099', $this->request('/initiative')->getBody()->__toString());
        self::assertContains('pages_5', $this->cacheTags());
        // Without the end of the page, the page would stay for a year
        self::assertLessThan($end + 3600, $this->cacheExpiry());
    }

    /**
     * The list of people and the chosen records keep the page in the cache only until their records change
     *
     * @return void
     *
     * @throws InvalidArgumentException If the request is invalid
     * @throws ContainerExceptionInterface If a service is missing
     * @throws DBALException If the cache cannot be read
     */
    public function testListsTagTheirTables(): void
    {
        $this->page('/people');
        self::assertContains('tx_twevents_session', $this->cacheTags());
        self::assertContains('tx_twevents_event', $this->cacheTags());

        $this->get(ConnectionPool::class)->getConnectionForTable('cache_pages_tags')->truncate('cache_pages_tags');
        self::assertStringNotContainsString('Awaited sponsor', $this->page('/initiative')->body->textContent ?? '');
        self::assertContains('tx_twevents_organization_2', $this->cacheTags());
    }

    /**
     * An address with parameters for a record that is missing answers with the error page
     *
     * @return void
     *
     * @throws InvalidArgumentException If the request is invalid
     */
    public function testMissingRecordsAreNotFound(): void
    {
        $event = '/event?tx_twevents_event%5Baction%5D=show&tx_twevents_event%5Bcontroller%5D=Event'
            . '&tx_twevents_event%5Bevent%5D=99';
        $person = '/people?tx_twevents_person%5Baction%5D=show&tx_twevents_person%5Bcontroller%5D=Person'
            . '&tx_twevents_person%5Bperson%5D=99';

        self::assertSame(404, $this->request($event)->getStatusCode());
        self::assertSame(404, $this->request($person)->getStatusCode());
    }

    /**
     * Lists describe their records in the JSON-LD, and entries on profiles carry microformats
     *
     * @return void
     *
     * @throws InvalidArgumentException If the request is invalid
     */
    public function testListsAndProfilesDescribeTheirEvents(): void
    {
        self::assertStringContainsString('"ItemList"', $this->structuredData($this->page('/event')));
        self::assertStringContainsString('"ItemList"', $this->structuredData($this->page('/people')));
        self::assertStringContainsString('"ItemList"', $this->structuredData($this->page('/organizations')));

        $session = $this->page('/people/grace-hopper')->querySelector('.SessionList__item.h-event');
        self::assertSame('Accessible forms', $session?->querySelector('.p-name')?->textContent);
        self::assertSame('2019-05-15T19:00:00+02:00', $session->querySelector('.dt-start')?->getAttribute('datetime'));

        $participation = $this->page('/organizations/tollwerk')->querySelector('.ParticipationList__item.h-event');
        self::assertSame('Meetup #8', $participation?->querySelector('.p-name')?->textContent);
        $start = $participation->querySelector('.dt-start')?->getAttribute('value');
        self::assertSame('2019-05-15T18:30:00+02:00', $start);
    }

    /**
     * An event shows its website and names it in the JSON-LD; a cancelled event offers no tickets
     *
     * @return void
     *
     * @throws ContainerExceptionInterface If a service is missing
     * @throws InvalidArgumentException If the request is invalid
     * @throws DBALException If the events cannot be changed
     */
    public function testEventsNameTheirWebsiteAndNoEmptyOffer(): void
    {
        $events = $this->get(ConnectionPool::class)->getConnectionForTable('tx_twevents_event');
        $events->update('tx_twevents_event', ['website' => 'https://summit.example.org/'], ['uid' => 2]);
        $events->update('tx_twevents_event', ['website' => 'javascript:alert(1)'], ['uid' => 1]);

        $summit = $this->page('/event/summit-2099');
        $json = $this->structuredData($summit);
        $website = $summit->querySelector('.Event__website a.u-url')?->getAttribute('href');
        self::assertSame('https://summit.example.org/', $website);
        self::assertStringContainsString('"sameAs":"https://summit.example.org/"', $json);
        self::assertStringNotContainsString('"Offer"', $json);
        self::assertNull($this->page('/event/meetup-8')->querySelector('.Event__website'));
    }

    /**
     * The JSON-LD names the photo of a person in the square that the pages show, not the whole photograph
     *
     * @return void
     *
     * @throws ContainerExceptionInterface If a service is missing
     * @throws InvalidArgumentException If the request is invalid
     * @throws RuntimeException If the folder of the files cannot be created
     * @throws JsonException If the crop cannot be encoded
     * @throws DBALException If the photo cannot be saved
     */
    public function testPhotoOfAPersonIsTheSquare(): void
    {
        $this->get(StorageRepository::class)->createLocalStorage('fileadmin', 'fileadmin/', 'relative', '', true);
        GeneralUtility::mkdir_deep($this->instancePath . '/fileadmin/');
        $image = imagecreatetruecolor(800, 400);
        self::assertInstanceOf(GdImage::class, $image);
        imagepng($image, $this->instancePath . '/fileadmin/ada.png');
        $file = $this->get(ResourceFactory::class)->getFileObjectFromCombinedIdentifier('1:/ada.png');
        self::assertInstanceOf(File::class, $file);
        $crop = ['square' => ['cropArea' => ['x' => 0.25, 'y' => 0, 'width' => 0.5, 'height' => 1]]];
        $connections = $this->get(ConnectionPool::class);
        $connections->getConnectionForTable('sys_file_reference')->insert('sys_file_reference', [
            'pid' => 6,
            'uid_local' => $file->getUid(),
            'uid_foreign' => 1,
            'tablenames' => 'fe_users',
            'fieldname' => 'image',
            'crop' => json_encode($crop, JSON_THROW_ON_ERROR),
        ]);
        $connections->getConnectionForTable('fe_users')->update('fe_users', ['image' => 1], ['uid' => 1]);

        $json = $this->structuredData($this->page('/people/ada-lovelace'));
        self::assertStringContainsString('_processed_', $json);
        self::assertStringNotContainsString('fileadmin/ada.png', $json);
    }

    /**
     * A former address of a public profile leads to the current one; a private profile does not tell its new name
     *
     * @return void
     *
     * @throws ContainerExceptionInterface If a service is missing
     * @throws InvalidArgumentException If the request is invalid
     * @throws DBALException If the people cannot be changed
     */
    public function testFormerAddressesOfProfilesRedirect(): void
    {
        $people = $this->get(ConnectionPool::class)->getConnectionForTable('fe_users');
        $people->update('fe_users', ['tx_twaccounts_former_slugs' => ['ada-byron']], ['uid' => 1]);
        $people->insert('fe_users', [
            'uid' => 3,
            'pid' => 6,
            'username' => 'person-0011223344556677',
            'first_name' => 'Alan',
            'last_name' => 'Turing',
            'tx_twaccounts_slug' => 'alan-turing',
            'tx_twaccounts_former_slugs' => ['alan-mathison'],
        ]);

        $response = $this->request('/people/ada-byron');
        self::assertSame(301, $response->getStatusCode());
        self::assertSame('http://localhost/people/ada-lovelace', $response->getHeaderLine('Location'));
        self::assertSame(404, $this->request('/people/alan-mathison')->getStatusCode());
        self::assertSame(404, $this->request('/organizations/ada-byron')->getStatusCode());
    }

    /**
     * A translated organisation keeps the events at its venue and the events it supported
     *
     * @return void
     *
     * @throws ContainerExceptionInterface If a service is missing
     * @throws InvalidArgumentException If the request is invalid
     * @throws DBALException If the translation cannot be saved
     */
    public function testTranslatedOrganizationsKeepTheirEvents(): void
    {
        // Without a translation of the page, the page falls back to the default language altogether
        $this->get(ConnectionPool::class)->getConnectionForTable('pages')->insert('pages', [
            'uid' => 40,
            'pid' => 1,
            'sys_language_uid' => 1,
            'l10n_parent' => 4,
            'title' => 'Organisationen',
            'slug' => '/organizations',
            'doktype' => 1,
            'module' => 'organizations',
        ]);
        $this->get(ConnectionPool::class)->getConnectionForTable('tx_twevents_organization')
            ->insert('tx_twevents_organization', [
                'uid' => 3,
                'pid' => 6,
                'sys_language_uid' => 1,
                'l10n_parent' => 1,
                'name' => 'tollwerk',
                'slug' => 'tollwerk',
                'description' => '<p>Agentur für Barrierefreiheit</p>',
            ]);

        $organization = $this->page('/de/organizations/tollwerk');
        self::assertNotNull($organization->querySelector('.Organization__participations'));
        self::assertNotNull($organization->querySelector('.Organization__events'));
    }

    /**
     * Pages of every kind
     *
     * @return array<string, array{string, string}>
     */
    public static function pages(): array
    {
        return [
            'list of events' => ['/event', 'Events'],
            'event' => ['/event/meetup-8', 'Meetup #8'],
            'session' => ['/event/meetup-8/accessible-forms', 'Accessible forms'],
            'list of people' => ['/people', 'People'],
            'profile' => ['/people/grace-hopper', 'Grace Hopper'],
            'list of organisations' => ['/organizations', 'Organizations'],
            'organisation' => ['/organizations/tollwerk', 'tollwerk'],
        ];
    }

    /**
     * Every page has one main landmark, one heading of the first level that names its record, and no gaps between
     * the levels of its headings
     *
     * @param string $path    Path
     * @param string $heading Heading of the first level
     *
     * @return void
     *
     * @throws InvalidArgumentException If the request is invalid
     */
    #[DataProvider('pages')]
    public function testPagesHaveLandmarksAndAHierarchyOfHeadings(string $path, string $heading): void
    {
        $page = $this->page($path);

        self::assertCount(1, $page->querySelectorAll('main'));
        $first = array_map(
            static fn(Element $element): string => trim((string) $element->textContent),
            iterator_to_array($page->querySelectorAll('h1')),
        );
        self::assertSame([$heading], $first);
        $level = 1;
        foreach ($page->querySelectorAll('main h1, main h2, main h3, main h4, main h5, main h6') as $element) {
            $next = (int) substr($element->tagName, 1);
            $message = $path . ': ' . $element->tagName . ' ' . $element->textContent;
            self::assertLessThanOrEqual($level + 1, $next, $message);
            $level = $next;
        }
    }

    /**
     * JSON-LD of a page
     *
     * @param HTMLDocument $page Page
     *
     * @return string JSON
     */
    private function structuredData(HTMLDocument $page): string
    {
        return (string) $page->querySelector('script[type="application/ld+json"]')?->textContent;
    }

    /**
     * Tags of the cached pages
     *
     * @return list<string>
     *
     * @throws ContainerExceptionInterface If a service is missing
     * @throws DBALException If the cache cannot be read
     */
    private function cacheTags(): array
    {
        $tags = $this->get(ConnectionPool::class)->getConnectionForTable('cache_pages_tags')
            ->select(['tag'], 'cache_pages_tags')->fetchFirstColumn();

        return array_values(array_map(strval(...), array_filter($tags, \is_scalar(...))));
    }

    /**
     * Earliest time a cached page expires
     *
     * @return integer Timestamp
     *
     * @throws ContainerExceptionInterface If a service is missing
     * @throws DBALException If the cache cannot be read
     */
    private function cacheExpiry(): int
    {
        $expires = $this->get(ConnectionPool::class)->getConnectionForTable('cache_pages')
            ->select(['expires'], 'cache_pages')->fetchFirstColumn();

        $expires = array_map(intval(...), array_filter($expires, is_numeric(...)));

        return ($expires === []) ? PHP_INT_MAX : min($expires);
    }

    /**
     * Name of the event or session that a page shows, from its microformat
     *
     * @param HTMLDocument $page Page
     *
     * @return string|null Name, or null if the page shows none
     */
    private function itemName(HTMLDocument $page): ?string
    {
        return $page->querySelector('article > data.p-name')?->getAttribute('value');
    }

    /**
     * Response to a request
     *
     * @param string $path Path
     *
     * @return ResponseInterface
     *
     * @throws InvalidArgumentException If the request is invalid
     */
    private function request(string $path): ResponseInterface
    {
        return $this->executeFrontendSubRequest(new InternalRequest('http://localhost' . $path));
    }

    /**
     * A page, which must be found
     *
     * @param string $path Path
     *
     * @return HTMLDocument
     *
     * @throws InvalidArgumentException If the request is invalid
     */
    private function page(string $path): HTMLDocument
    {
        $response = $this->request($path);
        self::assertSame(200, $response->getStatusCode(), $path . ': ' . substr((string) $response->getBody(), 0, 500));

        return HTMLDocument::createFromString((string) $response->getBody(), LIBXML_NOERROR);
    }
}
