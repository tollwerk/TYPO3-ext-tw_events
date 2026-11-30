<?php

/**
 * Records in the JSON-LD graph of a page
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
use Doctrine\DBAL\Exception as DBALException;
use InvalidArgumentException;
use Override;
use Psr\Container\ContainerExceptionInterface;
use Psr\Http\Message\ServerRequestInterface;
use RuntimeException;
use Tollwerk\TwBase\StructuredData\StructuredDataGraph;
use Tollwerk\TwEvents\Domain\Model\Event;
use Tollwerk\TwEvents\Domain\Model\Participation;
use Tollwerk\TwEvents\Domain\Model\Session;
use Tollwerk\TwEvents\Domain\Repository\PersonRepository;
use Tollwerk\TwEvents\StructuredData\SchemaBuilder;
use TYPO3\CMS\Core\Core\SystemEnvironmentBuilder;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Exception\SiteNotFoundException;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Routing\InvalidRouteArgumentsException;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Extbase\Mvc\ExtbaseRequestParameters;
use TYPO3\CMS\Extbase\Mvc\Request;
use TYPO3\CMS\Extbase\Persistence\Generic\PersistenceManager;
use TYPO3\CMS\Fluid\Core\Rendering\RenderingContextFactory;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;
use TYPO3Fluid\Fluid\View\TemplateView;
use UnexpectedValueException;

/**
 * Records in the JSON-LD graph of a page: lists of sessions and participations, and records beside the main entity
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwEvents
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-events
 */
final class StructuredDataTest extends FunctionalTestCase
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
     * A list of sessions names each by its title and address, a list of participations each by its event
     *
     * @return void
     *
     * @throws ContainerExceptionInterface If a service is missing
     * @throws SiteNotFoundException If the site is missing
     * @throws DBALException If a query fails
     * @throws InvalidRouteArgumentsException If an address cannot be built
     * @throws InvalidArgumentException If the request or an id is invalid
     * @throws UnexpectedValueException If a page cannot be read
     */
    public function testListsOfSessionsAndParticipations(): void
    {
        $persistence = $this->get(PersistenceManager::class);
        $session = $persistence->getObjectByIdentifier(1, Session::class);
        $participation = $persistence->getObjectByIdentifier(1, Participation::class);
        self::assertInstanceOf(Session::class, $session);
        self::assertInstanceOf(Participation::class, $participation);
        $graph = $this->get(StructuredDataGraph::class);
        $graph->reset();
        $schema = $this->get(SchemaBuilder::class);

        $sessions = $schema->itemList($this->request(), [$session]);
        $participations = $schema->itemList($this->request(), [$participation]);

        self::assertNotNull($sessions);
        self::assertNotNull($participations);
        self::assertSame(
            [[
                '@type' => 'ListItem',
                'position' => 1,
                'name' => 'Accessible forms',
                'url' => 'http://localhost/event/meetup-8/accessible-forms',
            ]],
            $graph->get($sessions)['itemListElement'] ?? null,
        );
        self::assertSame(
            [[
                '@type' => 'ListItem',
                'position' => 1,
                'name' => 'Meetup #8',
                'url' => 'http://localhost/event/meetup-8',
            ]],
            $graph->get($participations)['itemListElement'] ?? null,
        );
    }

    /**
     * The offer of an event names its ticket sales, and the address of the tickets only while they run
     *
     * @return void
     *
     * @throws ContainerExceptionInterface If a service is missing
     * @throws SiteNotFoundException If the site is missing
     * @throws DBALException If the event cannot be written
     * @throws InvalidArgumentException If the request is invalid
     * @throws InvalidRouteArgumentsException If an address cannot be built
     * @throws UnexpectedValueException If the event cannot be read
     */
    public function testOfferNamesTheTicketSales(): void
    {
        $start = new DateTimeImmutable('2098-01-01T10:00:00+01:00');
        $this->get(ConnectionPool::class)->getConnectionForTable('tx_twevents_event')->update(
            'tx_twevents_event',
            ['status' => 'scheduled', 'sales_start_at' => $start->getTimestamp()],
            ['uid' => 2],
        );
        $event = $this->get(PersistenceManager::class)->getObjectByIdentifier(2, Event::class);
        self::assertInstanceOf(Event::class, $event);
        $graph = $this->get(StructuredDataGraph::class);
        $graph->reset();

        $id = $this->get(SchemaBuilder::class)->event($this->request(), $event);

        self::assertSame(
            ['@type' => 'Offer', 'validFrom' => '2098-01-01T10:00:00+01:00'],
            $graph->get($id)['offers'] ?? null,
        );
    }

    /**
     * A record that only appears on a page, such as a person in its footer, is in the graph but not its main entity
     *
     * @return void
     *
     * @throws ContainerExceptionInterface If a service is missing
     * @throws SiteNotFoundException If the site is missing
     * @throws InvalidArgumentException If the request is invalid
     */
    public function testRecordBesideTheMainEntity(): void
    {
        $person = $this->get(PersonRepository::class)->findByUid(1);
        $graph = $this->get(StructuredDataGraph::class);
        $graph->reset();

        $this->render('<events:structuredData record="{person}" main="0" />', ['person' => $person]);

        self::assertSame('Ada Lovelace', $graph->get('http://localhost/people/ada-lovelace#person')['name'] ?? null);
        self::assertNull($graph->mainEntity());

        $this->render('<events:structuredData record="{person}" />', ['person' => $person]);
        self::assertSame('http://localhost/people/ada-lovelace#person', $graph->mainEntity());
    }

    /**
     * Request for a page of the site in English
     *
     * @return ServerRequestInterface
     *
     * @throws ContainerExceptionInterface If a service is missing
     * @throws SiteNotFoundException If the site is missing
     * @throws InvalidArgumentException If the request is invalid
     */
    private function request(): ServerRequestInterface
    {
        $site = $this->get(SiteFinder::class)->getSiteByIdentifier('events');
        self::assertInstanceOf(Site::class, $site);

        return new ServerRequest('http://localhost/event')
            ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_FE)
            ->withAttribute('site', $site)
            ->withAttribute('language', $site->getDefaultLanguage());
    }

    /**
     * Render the source of a template
     *
     * @param string               $source    Source
     * @param array<string, mixed> $variables Variables
     *
     * @return void
     *
     * @throws ContainerExceptionInterface If a service is missing
     * @throws SiteNotFoundException If the site is missing
     * @throws InvalidArgumentException If the request is invalid
     */
    private function render(string $source, array $variables): void
    {
        $parameters = new ExtbaseRequestParameters()->setControllerExtensionName('TwEvents');
        $request = new Request($this->request()->withAttribute('extbase', $parameters));
        $context = $this->get(RenderingContextFactory::class)->create([], $request);
        $context->setAttribute(ServerRequestInterface::class, $request);
        $context->getTemplatePaths()->setTemplateSource($source);
        $view = new TemplateView($context);
        $view->assignMultiple($variables);
        $view->render();
    }
}
