<?php

/**
 * Addresses of records on a site with several languages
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
use InvalidArgumentException;
use Override;
use Psr\Container\ContainerExceptionInterface;
use RuntimeException;
use Tollwerk\TwEvents\Domain\Model\Event;
use Tollwerk\TwEvents\Domain\Repository\EventRepository;
use Tollwerk\TwEvents\Page\RecordUris;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Exception\SiteNotFoundException;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Routing\InvalidRouteArgumentsException;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;
use UnexpectedValueException;

/**
 * Addresses of records on a site with several languages
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwEvents
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-events
 */
final class RecordUrisTest extends FunctionalTestCase
{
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
     * Set up the records, and a site in English and in German at "/de/" with the routes of tw-events
     *
     * @return void
     *
     * @throws RuntimeException If the folder of the site configuration cannot be created
     */
    #[Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/Fixtures/Frontend.csv');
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
              - title: German
                languageId: 1
                base: /de/
                locale: de_DE.UTF-8
                fallbackType: fallback
                fallbacks: '0'
              - title: French
                languageId: 2
                base: /fr/
                locale: fr_FR.UTF-8
                fallbackType: strict
            YAML);
    }

    /**
     * Records link the pages in the language of the request, or in the language the caller names
     *
     * @return void
     *
     * @throws ContainerExceptionInterface If a service is missing
     * @throws SiteNotFoundException If the site is missing
     * @throws DBALException If the query for a page fails
     * @throws InvalidRouteArgumentsException If an address cannot be built
     * @throws InvalidArgumentException If the request is invalid
     * @throws UnexpectedValueException If a page cannot be read
     */
    public function testAddressesAreInTheLanguageOfThePage(): void
    {
        $site = $this->get(SiteFinder::class)->getSiteByIdentifier('events');
        self::assertInstanceOf(Site::class, $site);
        $german = $site->getLanguageById(1);
        $request = new ServerRequest('http://localhost/de/event')
            ->withAttribute('site', $site)
            ->withAttribute('language', $german);
        $event = $this->get(EventRepository::class)->findByUid(1);
        self::assertInstanceOf(Event::class, $event);
        $uris = $this->get(RecordUris::class);

        self::assertSame('http://localhost/de/event/meetup-8', $uris->event($request, $event));
        self::assertSame('http://localhost/de/event/summit-2099', $uris->eventByUid($site, 2, 5, $german));
        self::assertSame('http://localhost/de/people/ada-lovelace', $uris->personByUid($site, 1, $german));
        self::assertSame('http://localhost/people/ada-lovelace', $uris->personByUid($site, 1));
    }

    /**
     * An event lives on the page of the events if visitors cannot open its own page, or if that page shows another
     *
     * @return void
     *
     * @throws ContainerExceptionInterface If a service is missing
     * @throws SiteNotFoundException If the site is missing
     * @throws DBALException If a query fails
     * @throws InvalidArgumentException If a language is missing
     * @throws InvalidRouteArgumentsException If an address cannot be built
     * @throws UnexpectedValueException If a page cannot be read
     */
    public function testOwnPagesThatVisitorsCannotOpenDoNotCount(): void
    {
        $site = $this->get(SiteFinder::class)->getSiteByIdentifier('events');
        self::assertInstanceOf(Site::class, $site);
        $uris = $this->get(RecordUris::class);
        // A copy of Summit 2099 that kept its page, which shows the later one
        $this->get(ConnectionPool::class)->getConnectionForTable('tx_twevents_event')->insert('tx_twevents_event', [
            'uid' => 3,
            'pid' => 6,
            'title' => 'Summit 2098',
            'slug' => 'summit-2098',
            'start' => '2098-06-01 09:00:00',
            'timezone' => 'Europe/Berlin',
            'page' => 5,
        ]);

        self::assertSame('http://localhost/event/summit-2099', $uris->eventByUid($site, 2, 5));
        self::assertSame('http://localhost/event/summit', $uris->eventByUid($site, 2, 6), 'Folder');
        self::assertSame('http://localhost/event/summit-2098', $uris->eventByUid($site, 3, 5), 'Page of another');
        // Without a translation, the route has no slug for the event either
        self::assertStringStartsWith(
            'http://localhost/fr/event?tx_twevents_event%5Baction%5D=show',
            $uris->eventByUid($site, 2, 5, $site->getLanguageById(2)),
            'Page without a translation',
        );
    }

    /**
     * A folder that carries "Contains plugin" is no page for the records
     *
     * @return void
     *
     * @throws ContainerExceptionInterface If a service is missing
     * @throws SiteNotFoundException If the site is missing
     * @throws DBALException If a query fails
     * @throws InvalidRouteArgumentsException If an address cannot be built
     * @throws UnexpectedValueException If a page cannot be read
     */
    public function testFoldersAreNoPagesOfPlugins(): void
    {
        $site = $this->get(SiteFinder::class)->getSiteByIdentifier('events');
        self::assertInstanceOf(Site::class, $site);
        $pages = $this->get(ConnectionPool::class)->getConnectionForTable('pages');
        $pages->update('pages', ['module' => ''], ['uid' => 2]);
        $pages->update('pages', ['module' => 'events'], ['uid' => 6]);
        $pages->update('pages', ['module' => 'events'], ['uid' => 7]);

        $uris = $this->get(RecordUris::class);

        self::assertSame('http://localhost/initiative/meetup-8', $uris->eventByUid($site, 1, 0));
    }
}
