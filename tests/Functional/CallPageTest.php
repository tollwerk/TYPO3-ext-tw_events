<?php

/**
 * Tests of the pages of calls and the calls of events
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
use Dom\HTMLDocument;
use InvalidArgumentException;
use Override;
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
 * A call stands under its event by the URL segment of its template; the event links its open calls
 *
 * The Summit 2099 has an open anonymous Call for Presentations until January 1, 2099, and a Call for Workshops that
 * opens in 2098. The Meetup 2099 has an open call without a period, the cancelled meetup one that is closed with its
 * event, and the quiet meetup one that is switched off.
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwEvents
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-events
 */
final class CallPageTest extends FunctionalTestCase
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
     * Set up the site with the page of the events and the calls
     *
     * @return void
     *
     * @throws ContainerExceptionInterface If the upgrade wizard is not available
     * @throws DBALException If the points in time of the events cannot be stored
     * @throws RuntimeException If the configuration of the site cannot be written
     */
    #[Override]
    protected function setUp(): void
    {
        // Cached pages stay in the database, to see their lifetime; addresses need no cHash
        $this->configurationToUseInTestInstance = [
            'SYS' => ['caching' => ['cacheConfigurations' => ['pages' => ['backend' => Typo3DatabaseBackend::class]]]],
            'FE' => ['cacheHash' => ['enforceValidation' => false]],
        ];
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/Fixtures/Calls.csv');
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
        file_put_contents($sites . '/setup.typoscript', <<<'TYPOSCRIPT'
            page = PAGE
            page.10 = FLUIDTEMPLATE
            page.10.file = EXT:tw_events/tests/Functional/Fixtures/Page/Page.html
            lib.content < styles.content.get
            TYPOSCRIPT);
    }

    /**
     * The page of a call names its event, whether it is open and until when, and the information of its template
     *
     * @return void
     *
     * @throws ContainerExceptionInterface If a service is missing
     * @throws DBALException If the cache cannot be read
     * @throws InvalidArgumentException If the request is invalid
     */
    public function testCallNamesItsEventAndItsPhase(): void
    {
        $page = $this->page('/event/summit/call-for-presentations');
        $heading = trim((string) $page->querySelector('h1')?->textContent);
        self::assertSame('Call for Presentations: Summit 2099', $heading);
        self::assertSame('Call for Presentations', trim((string) $page->querySelector('.Call__title')?->textContent));
        $text = $this->text($page);
        self::assertStringContainsString('for Summit 2099, ', $text);
        self::assertStringContainsString('The call is open until January 1, 2099, 11:59 PM.', $text);
        self::assertStringContainsString(
            'Propose a talk for Summit 2099 on June 1, 2099 until January 1, 2099, 11:59 PM.',
            $text,
        );
        $event = $page->querySelector('.Call__event a')?->getAttribute('href');
        self::assertSame('http://localhost/event/summit', $event);

        self::assertStringContainsString(
            'The call opens on January 1, 2098, 10:00 AM.',
            $this->text($this->page('/event/summit/call-for-workshops')),
        );
        // The page of the call stays in the cache until the call closes at most
        $closing = new DateTimeImmutable('2099-01-01 23:59:00', new DateTimeZone('Europe/Berlin'));
        self::assertLessThanOrEqual($closing->getTimestamp() + 1, $this->cacheExpiry());
        foreach (['/event/cancelled/call-for-presentations', '/event/quiet/call-for-presentations'] as $path) {
            self::assertStringContainsString('The call is closed.', $this->text($this->page($path)));
        }
    }

    /**
     * Templates of different events share a segment; each event finds its own call under it, and no other
     *
     * @return void
     *
     * @throws InvalidArgumentException If the request is invalid
     */
    public function testEventsFindTheirOwnCallUnderASharedSegment(): void
    {
        $text = $this->text($this->page('/event/meetup/call-for-presentations'));
        self::assertStringContainsString('The call is open.', $text);
        self::assertStringContainsString('Speak at Meetup 2099 & friends.', $text);

        self::assertSame(404, $this->request('/event/meetup/call-for-workshops')->getStatusCode());
        self::assertSame(404, $this->request('/event/meetup/call-for-nothing')->getStatusCode());
    }

    /**
     * The page of a call in another language shows the translation of its template, with dates in that language
     *
     * @return void
     *
     * @throws InvalidArgumentException If the request is invalid
     */
    public function testCallInAnotherLanguage(): void
    {
        $text = $this->text($this->page('/de/event/summit/call-for-presentations'));
        self::assertStringContainsString('Schlage bis 1. Januar 2099, 23:59 einen Vortrag für Summit 2099 vor.', $text);
        self::assertStringContainsString('Der Call ist bis 1. Januar 2099, 23:59 offen.', $text);
    }

    /**
     * An event links its open calls and stays in the cache until one of them opens or closes
     *
     * @return void
     *
     * @throws ContainerExceptionInterface If a service is missing
     * @throws DBALException If the cache cannot be read
     * @throws InvalidArgumentException If the request is invalid
     */
    public function testEventsLinkTheirOpenCalls(): void
    {
        $summit = $this->page('/event/summit');
        $links = $summit->querySelectorAll('#calls a');
        self::assertCount(1, $links);
        $link = $links->item(0)?->getAttribute('href');
        self::assertSame('http://localhost/event/summit/call-for-presentations', $link);
        self::assertStringContainsString('until January 1, 2099, 11:59 PM', $this->text($summit));
        $opening = new DateTimeImmutable('2098-01-01 10:00:00', new DateTimeZone('Europe/Berlin'));
        self::assertLessThanOrEqual($opening->getTimestamp() + 1, $this->cacheExpiry());

        self::assertNotNull($this->page('/event/meetup')->querySelector('#calls'));
        self::assertNull($this->page('/event/quiet')->querySelector('#calls'));
        self::assertNull($this->page('/event/cancelled')->querySelector('#calls'));
    }

    /**
     * An event leaves the cache once an editor switches off one of its calls, or deletes it
     *
     * @return void
     *
     * @throws ContainerExceptionInterface If a service is missing
     * @throws DBALException If the cache cannot be read
     * @throws InvalidArgumentException If the request is invalid
     * @throws RuntimeException If the editor cannot be set up
     */
    public function testEventsLeaveTheCacheWhenTheirCallsChange(): void
    {
        $user = $this->setUpBackendUser(1);
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($user);
        $this->page('/event/meetup');
        self::assertNotSame([], $this->cachedPages());

        $dataHandler = $this->get(DataHandler::class);
        $dataHandler->start(['tx_twevents_call' => [3 => ['active' => 0]]], []);
        $dataHandler->process_datamap();
        self::assertSame([], $this->cachedPages());
        self::assertNull($this->page('/event/meetup')->querySelector('#calls'));

        $dataHandler = $this->get(DataHandler::class);
        $dataHandler->start([], ['tx_twevents_call' => [3 => ['delete' => 1]]]);
        $dataHandler->process_cmdmap();
        self::assertSame([], $this->cachedPages());
        unset($GLOBALS['BE_USER'], $GLOBALS['LANG']);
    }

    /**
     * Identifiers of the cached pages
     *
     * @return list<mixed>
     *
     * @throws ContainerExceptionInterface If a service is missing
     * @throws DBALException If the cache cannot be read
     */
    private function cachedPages(): array
    {
        return $this->get(ConnectionPool::class)->getConnectionForTable('cache_pages')
            ->select(['identifier'], 'cache_pages')->fetchFirstColumn();
    }

    /**
     * Text of the body of a page, with its white space collapsed
     *
     * @param HTMLDocument $page Page
     *
     * @return string
     */
    private function text(HTMLDocument $page): string
    {
        return (string) preg_replace('/\s+/', ' ', $page->body->textContent ?? '');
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
     * Response to a request of the frontend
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
        self::assertSame(200, $response->getStatusCode(), $path . ': ' . substr((string) $response->getBody(), 0, 800));

        return HTMLDocument::createFromString((string) $response->getBody(), LIBXML_NOERROR);
    }
}
