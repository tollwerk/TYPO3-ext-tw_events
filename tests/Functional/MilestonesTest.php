<?php

/**
 * Tests of the named points in time of events and the content that shows relative to them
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
use Exception;
use InvalidArgumentException;
use Override;
use Psr\Container\ContainerExceptionInterface;
use RuntimeException;
use Tollwerk\TwEvents\Tca\CallConditions;
use Tollwerk\TwEvents\Tca\MilestoneItems;
use TYPO3\CMS\Backend\Form\FormDataCompiler;
use TYPO3\CMS\Backend\Form\FormDataGroup\TcaDatabaseRecord;
use TYPO3\CMS\Core\Cache\Backend\Typo3DatabaseBackend;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Context\VisibilityAspect;
use TYPO3\CMS\Core\Core\SystemEnvironmentBuilder;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequest;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * Content on the page of an event shows from one of its points in time until another
 *
 * The fixture has an event in 2099 on the page "Summit" whose ticket sales started in 2020, whose Call for Proposals
 * starts in 2098 and which has a party of its own in 2022. A second record of the same kind of point in time starts
 * later and counts as little as a second event on the same page. A meetup in 2020 has no end. The Summit 2100 on a
 * page of its own is announced in 2098. The Summit has a Call for Presentations from 2020 until 2099, which counts
 * instead of its record of this kind, and an inactive Call for Workshops, which does not count.
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwEvents
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-events
 */
final class MilestonesTest extends FunctionalTestCase
{
    /**
     * Headers on the page "Summit" that show now
     *
     * @var list<string>
     */
    private const array SHOWN = [
        'Always',
        'During ticket sales',
        'During the Call for Proposals',
        'Until the Call for Workshops ends',
        'From the party',
    ];

    /**
     * Headers on the page "Summit" that do not show now
     *
     * @var list<string>
     */
    private const array HIDDEN = [
        'Until ticket sales start',
        'After the event',
        'From the Call for Workshops',
    ];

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
     * Set up the records and a site that renders the content of its pages
     *
     * @return void
     *
     * @throws RuntimeException If the folder of the site configuration cannot be created
     */
    #[Override]
    protected function setUp(): void
    {
        // Cached pages stay in the database, to see their lifetime
        $this->configurationToUseInTestInstance = [
            'SYS' => ['caching' => ['cacheConfigurations' => ['pages' => ['backend' => Typo3DatabaseBackend::class]]]],
        ];
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/Fixtures/Milestones.csv');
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
            YAML);
        file_put_contents($sites . '/setup.typoscript', <<<'TYPOSCRIPT'
            page = PAGE
            page.10 = FLUIDTEMPLATE
            page.10.file = EXT:tw_events/tests/Functional/Fixtures/Page/Page.html
            lib.content < styles.content.get
            TYPOSCRIPT);
    }

    /**
     * Restore the request of the tests that set one
     *
     * @return void
     */
    #[Override]
    protected function tearDown(): void
    {
        unset($GLOBALS['TYPO3_REQUEST']);
        parent::tearDown();
    }

    /**
     * Content shows from the point in time it names until the other, if the event of its page has them
     *
     * @return void
     *
     * @throws InvalidArgumentException If the request is invalid
     */
    public function testContentShowsBetweenItsPointsInTime(): void
    {
        $text = $this->page('/summit')->body->textContent ?? '';
        foreach (self::SHOWN as $header) {
            self::assertStringContainsString($header, $text);
        }

        foreach (self::HIDDEN as $header) {
            self::assertStringNotContainsString($header, $text);
        }
    }

    /**
     * A page without an event ignores the fields; an event without an end is over at the midnight after its start
     *
     * @return void
     *
     * @throws InvalidArgumentException If the request is invalid
     */
    public function testPagesWithoutEventOrEnd(): void
    {
        self::assertStringContainsString('Elsewhere', $this->page('/other')->body->textContent ?? '');
        self::assertStringContainsString('After the meetup', $this->page('/meetup')->body->textContent ?? '');
    }

    /**
     * Queries of the frontend cannot remove the restriction, as content areas of containers do; the backend sees all
     *
     * @return void
     *
     * @throws ContainerExceptionInterface If a service is missing
     * @throws DBALException If the content cannot be read
     * @throws InvalidArgumentException If the request is invalid
     */
    public function testRestrictionIsEnforcedInTheFrontendOnly(): void
    {
        $request = new ServerRequest('http://localhost/summit');
        $type = 'applicationType';
        $GLOBALS['TYPO3_REQUEST'] = $request->withAttribute($type, SystemEnvironmentBuilder::REQUESTTYPE_FE);
        self::assertSame(self::SHOWN, $this->headers());

        $GLOBALS['TYPO3_REQUEST'] = $request->withAttribute($type, SystemEnvironmentBuilder::REQUESTTYPE_BE);
        self::assertSame([...self::SHOWN, ...self::HIDDEN], $this->sortedLike($this->headers()));
    }

    /**
     * Before its announcement, an event and its page show nowhere in the frontend, but in a preview of hidden records
     *
     * @return void
     *
     * @throws ContainerExceptionInterface If a service is missing
     * @throws DBALException If the records cannot be read
     * @throws InvalidArgumentException If the request is invalid
     */
    public function testEventsAndTheirPagesShowFromTheirAnnouncement(): void
    {
        $response = $this->executeFrontendSubRequest(new InternalRequest('http://localhost/summit-2100'));
        self::assertSame(404, $response->getStatusCode());

        $request = new ServerRequest('http://localhost/');
        $type = 'applicationType';
        $GLOBALS['TYPO3_REQUEST'] = $request->withAttribute($type, SystemEnvironmentBuilder::REQUESTTYPE_FE);
        self::assertSame([1, 2, 3], $this->uids('tx_twevents_event'));
        self::assertSame([1, 2, 3, 4], $this->uids('pages'));
        // Extbase removes all restrictions and adds its own
        self::assertSame([1, 2, 3], $this->uids('tx_twevents_event', true));

        // The context of TYPO3, which the sub-request of the frontend replaced in the container of the test
        $context = GeneralUtility::makeInstance(Context::class);
        $context->setAspect('visibility', new VisibilityAspect(true, true));
        self::assertSame([1, 2, 3, 4], $this->uids('tx_twevents_event'));
        self::assertSame([1, 2, 3, 4, 5], $this->uids('pages'));
        $context->setAspect('visibility', new VisibilityAspect());

        $GLOBALS['TYPO3_REQUEST'] = $request->withAttribute($type, SystemEnvironmentBuilder::REQUESTTYPE_BE);
        self::assertSame([1, 2, 3, 4], $this->uids('tx_twevents_event'));
    }

    /**
     * The page stays in the cache until its event reaches the next point in time, up to the second after it
     *
     * @return void
     *
     * @throws ContainerExceptionInterface If a service is missing
     * @throws DBALException If the records or the cache cannot be read or written
     * @throws InvalidArgumentException If the request is invalid
     */
    public function testPageIsCachedUntilTheNextPointInTime(): void
    {
        // An hour from now, as the wall-clock time of the event
        $next = new DateTimeImmutable()->setTimestamp(time() + 3600)->setTimezone(new DateTimeZone('Europe/Berlin'));
        // The start of the Call for Presentations
        $this->get(ConnectionPool::class)->getConnectionForTable('tx_twevents_call')
            ->update('tx_twevents_call', ['start' => $next->format('Y-m-d H:i:s')], ['uid' => 1]);

        $this->page('/summit');
        $expires = $this->get(ConnectionPool::class)->getConnectionForTable('cache_pages')
            ->select(['expires'], 'cache_pages')->fetchOne();
        self::assertEqualsWithDelta($next->getTimestamp() + 1, is_numeric($expires) ? (int) $expires : 0, 2);
    }

    /**
     * The visibility fields offer the points in time of the event on the page, with their times
     *
     * @return void
     *
     * @throws ContainerExceptionInterface If a service is missing
     * @throws DBALException If the event cannot be read
     */
    public function testItemsNameThePointsInTimeOfTheEvent(): void
    {
        $items = $this->items(2);
        self::assertSame('Start (2020-01-01 10:00)', $items['tickets.start'] ?? null);
        self::assertSame('Start (not set at this event)', $items['announcement.start'] ?? null);
        self::assertSame('End (2099-06-02 18:00)', $items['event.end'] ?? null);
        self::assertArrayHasKey('custom-4.end', $items);
        self::assertArrayNotHasKey('announcement.end', $items);
        self::assertArrayNotHasKey('custom-5.start', $items);

        self::assertSame('Start', $this->items(3)['tickets.start'] ?? null);
        self::assertSame('Start (2020-01-01 10:00)', $items['call_for_proposals.start'] ?? null);
    }

    /**
     * A call asks for a jury if its template selects anonymously
     *
     * @return void
     *
     * @throws ContainerExceptionInterface If a service is missing
     * @throws DBALException If the template cannot be read
     */
    public function testCallsOfAnonymousTemplatesHaveAJury(): void
    {
        $conditions = $this->get(CallConditions::class);

        self::assertTrue($conditions->isAnonymous(['record' => ['template' => ['1']]]));
        self::assertFalse($conditions->isAnonymous(['record' => ['template' => 2]]));
        self::assertFalse($conditions->isAnonymous(['record' => []]));
    }

    /**
     * The form of a call asks for a jury only with an anonymous template, for remote participation only with workshops
     *
     * @return void
     *
     * @throws ContainerExceptionInterface If a service is missing
     * @throws Exception If the form cannot be compiled
     */
    public function testFormOfACallAsksForTheJuryOfAnAnonymousTemplate(): void
    {
        $user = $this->setUpBackendUser(1);
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($user);
        $request = new ServerRequest('http://localhost/typo3/')
            ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE);
        $fields = function (int $uid) use ($request): array {
            $form = $this->get(FormDataCompiler::class)->compile(
                ['request' => $request, 'tableName' => 'tx_twevents_call', 'vanillaUid' => $uid, 'command' => 'edit'],
                $this->get(TcaDatabaseRecord::class),
            );
            $tca = \is_array($form['processedTca'] ?? null) ? $form['processedTca'] : [];

            return \is_array($tca['columns'] ?? null) ? array_keys($tca['columns']) : [];
        };

        self::assertContains('jury', $fields(1));
        self::assertNotContains('remote', $fields(1));
        self::assertNotContains('jury', $fields(2));
        self::assertContains('remote', $fields(2));
        unset($GLOBALS['BE_USER'], $GLOBALS['LANG']);
    }

    /**
     * Items of the visibility fields on a page, by value
     *
     * @param integer $page Uid of the page
     *
     * @return array<string, string> Labels of the items except the groups
     *
     * @throws ContainerExceptionInterface If a service is missing
     * @throws DBALException If the event cannot be read
     */
    private function items(int $page): array
    {
        $params = ['items' => [], 'effectivePid' => $page];
        $this->get(MilestoneItems::class)->addItems($params);
        $items = [];
        foreach ($params['items'] as $item) {
            $value = $item['value'] ?? '';
            $label = $item['label'] ?? '';
            if (!\is_string($value) || !\is_string($label) || $value === '--div--') {
                continue;
            }

            $items[$value] = $label;
        }

        return $items;
    }

    /**
     * Headers of the content on the page "Summit", queried without the default restrictions
     *
     * @return list<string> Headers in their order
     *
     * @throws ContainerExceptionInterface If a service is missing
     * @throws DBALException If the content cannot be read
     */
    private function headers(): array
    {
        $query = $this->get(ConnectionPool::class)->getQueryBuilderForTable('tt_content');
        $query->getRestrictions()->removeAll();
        $headers = $query->select('header')->from('tt_content')
            ->where($query->expr()->eq('pid', 2))
            ->orderBy('sorting')
            ->executeQuery()
            ->fetchFirstColumn();

        return array_map(static fn(mixed $header): string => \is_string($header) ? $header : '', $headers);
    }

    /**
     * Uids of the records of a table, queried with the default restrictions or the enforced ones
     *
     * @param string  $table     Table
     * @param boolean $removeAll Whether to remove all restrictions that queries can remove
     *
     * @return list<integer> Uids in their order
     *
     * @throws ContainerExceptionInterface If a service is missing
     * @throws DBALException If the records cannot be read
     */
    private function uids(string $table, bool $removeAll = false): array
    {
        $query = $this->get(ConnectionPool::class)->getQueryBuilderForTable($table);
        if ($removeAll) {
            $query->getRestrictions()->removeAll();
        }

        $uids = $query->select('uid')->from($table)->orderBy('uid')->executeQuery()->fetchFirstColumn();

        return array_map(static fn(mixed $uid): int => is_numeric($uid) ? (int) $uid : 0, $uids);
    }

    /**
     * Headers ordered as the shown ones first and the hidden ones after
     *
     * @param list<string> $headers Headers
     *
     * @return list<string> Headers
     */
    private function sortedLike(array $headers): array
    {
        $order = array_flip([...self::SHOWN, ...self::HIDDEN]);
        usort($headers, static fn(string $one, string $other): int => ($order[$one] ?? 0) <=> ($order[$other] ?? 0));

        return $headers;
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
        $response = $this->executeFrontendSubRequest(new InternalRequest('http://localhost' . $path));
        self::assertSame(200, $response->getStatusCode(), $path . ': ' . substr((string) $response->getBody(), 0, 500));

        return HTMLDocument::createFromString((string) $response->getBody(), LIBXML_NOERROR);
    }
}
