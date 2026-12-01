<?php

/**
 * The backend module lists the proposals in a folder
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
use Dom\Element;
use Dom\HTMLDocument;
use InvalidArgumentException;
use Override;
use Psr\Container\ContainerExceptionInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use RuntimeException;
use SodiumException;
use Tollwerk\TwEvents\Call\Call;
use Tollwerk\TwEvents\Call\Calls;
use Tollwerk\TwEvents\Call\Jury;
use Tollwerk\TwEvents\Call\JuryMeeting;
use Tollwerk\TwEvents\Call\Proposal;
use Tollwerk\TwEvents\Call\ProposalData;
use Tollwerk\TwEvents\Call\Proposals;
use Tollwerk\TwEvents\Call\ProposalStatus;
use Tollwerk\TwEvents\Call\Rating;
use Tollwerk\TwEvents\Call\Selection;
use Tollwerk\TwEvents\Call\Takeover;
use Tollwerk\TwEvents\Controller\ProposalModuleController;
use TYPO3\CMS\Backend\Module\ModuleProvider;
use TYPO3\CMS\Backend\Routing\Exception\RouteNotFoundException;
use TYPO3\CMS\Backend\Routing\Router;
use TYPO3\CMS\Core\Core\SystemEnvironmentBuilder;
use TYPO3\CMS\Core\Crypto\Cipher\CipherException;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Exception;
use TYPO3\CMS\Core\Http\NormalizedParams;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * The backend module lists the proposals in a folder
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwEvents
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-events
 */
final class ProposalModuleTest extends FunctionalTestCase
{
    /**
     * Extensions of the core to load
     *
     * @var array<non-empty-string>
     */
    #[Override]
    protected array $coreExtensionsToLoad = ['filemetadata', 'felogin', 'rte_ckeditor'];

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
     * Import the calls, a proposal in each, and the backend users
     *
     * @return void
     *
     * @throws CipherException If the person cannot be encrypted
     * @throws ContainerExceptionInterface If the services are not available
     * @throws DBALException If the proposals cannot be written
     * @throws SodiumException If the person cannot be encrypted
     */
    #[Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/Fixtures/Proposals.csv');
        $this->importCSVDataSet(__DIR__ . '/Fixtures/BackendUsers.csv');
        $now = new DateTimeImmutable('2026-12-01 12:00:00');
        $proposals = $this->get(Proposals::class);
        foreach ([1 => 'Anonymous talk', 2 => 'Workshop', 3 => 'Meetup talk'] as $uid => $title) {
            $call = $this->get(Calls::class)->find($uid);
            self::assertInstanceOf(Call::class, $call);
            $proposal = $proposals->submit($call, 42, new ProposalData($title, '', '', $uid === 3 ? 20 : 0), $now);
            $proposals->join($call, $proposal, 44, $now);
        }
    }

    /**
     * Forget the request of the backend, which later tests in the same process would otherwise take for theirs
     *
     * @return void
     */
    #[Override]
    protected function tearDown(): void
    {
        unset($GLOBALS['TYPO3_REQUEST'], $GLOBALS['LANG']);
        parent::tearDown();
    }

    /**
     * The module lists the proposals of the chosen folder by call, links each record, and names people only in open
     * calls
     *
     * @return void
     *
     * @throws ContainerExceptionInterface If a service is missing
     * @throws DBALException If the proposals cannot be read
     * @throws InvalidArgumentException If the user is missing
     * @throws RouteNotFoundException If the form of a record has no route
     */
    public function testTheModuleListsProposalsByCall(): void
    {
        $page = $this->page(1, 2);
        $headings = [];
        foreach ($page->querySelectorAll('h2') as $heading) {
            $headings[] = trim((string) $heading->textContent);
        }

        self::assertSame([
            'Summit: Call for Presentations (Summit)',
            'Summit: Call for Workshops (Summit)',
            'Meetup: Call for Presentations (Meetup)',
        ], $headings);
        $anonymous = (string) $page->querySelector('#call-1')?->parentElement?->textContent;
        self::assertStringContainsString('Anonymous talk', $anonymous);
        self::assertStringContainsString('anonymous', $anonymous);
        self::assertStringNotContainsString('Ada', $anonymous);
        self::assertStringNotContainsString('Alan', $anonymous);
        $time = $page->querySelector('#call-1')?->parentElement?->querySelector('time');
        self::assertSame('2026-12-01', $time?->getAttribute('datetime'), 'An anonymous call shows only the day');
        $workshop = $page->querySelector('#call-2')?->parentElement;
        $people = [];
        foreach ($workshop?->querySelectorAll('td li a') ?? [] as $person) {
            $people[] = trim((string) $person->textContent);
        }

        self::assertSame(['Ada Lovelace', 'Alan Turing'], $people);
        $link = (string) $workshop?->querySelector('th a')?->getAttribute('href');
        self::assertStringContainsString('tx_twevents_proposal', $link);
        $meetup = (string) $page->querySelector('#call-3')?->parentElement?->textContent;
        self::assertStringContainsString('20 min', $meetup);
    }

    /**
     * Once the jury of an anonymous call is closed, the module lists its proposals in the order of the jury with the
     * means of their ratings; before, it shows nothing of the ratings
     *
     * @return void
     *
     * @throws CipherException If a person cannot be encrypted
     * @throws ContainerExceptionInterface If a service is missing
     * @throws DBALException If the jury cannot be read or written
     * @throws InvalidArgumentException If the user is missing
     * @throws RouteNotFoundException If the form of a record has no route
     * @throws RuntimeException If the database cannot search the lists of groups
     * @throws SodiumException If a key cannot be derived
     */
    public function testAClosedJuryOrdersTheList(): void
    {
        $now = new DateTimeImmutable('2026-12-01 12:00:00');
        $proposals = $this->get(Proposals::class);
        $call = $this->get(Calls::class)->find(1);
        self::assertInstanceOf(Call::class, $call);
        $second = $proposals->submit($call, 43, new ProposalData('Second talk', '', ''), $now);
        $this->get(ConnectionPool::class)->getConnectionForTable('tx_twevents_call')
            ->update('tx_twevents_call', ['end' => '2026-11-30 23:59:00'], ['uid' => 1]);
        $call = $this->get(Calls::class)->find(1);
        self::assertInstanceOf(Call::class, $call);
        $jury = $this->get(Jury::class);
        foreach ($jury->proposals($call) as $proposal) {
            foreach ([44 => 6, 45 => 8, 46 => 7] as $member => $rating) {
                $value = $proposal->uid === $second ? $rating + 2 : $rating;
                self::assertTrue($jury->rate($call, $proposal, $member, new Rating($value, 5, 5), $now));
            }
        }

        self::assertStringNotContainsString('Mean rating', (string) $this->page(1, 2)->body?->textContent);
        $meeting = $this->get(JuryMeeting::class);
        self::assertTrue($meeting->start($call, $now));
        $call = $this->get(Calls::class)->find(1);
        self::assertInstanceOf(Call::class, $call);
        self::assertTrue($meeting->decide($call, $now));

        $section = $this->page(1, 2)->querySelector('#call-1')?->parentElement;
        $rows = [];
        foreach ($section?->querySelectorAll('tbody tr') ?? [] as $row) {
            $cells = $row->querySelectorAll('td');
            $rows[] = [
                trim((string) $cells->item(0)?->textContent),
                trim((string) $row->querySelector('th')?->textContent),
                trim((string) $cells->item(5)?->textContent),
            ];
        }

        self::assertSame([['1', 'Second talk', '9.0'], ['2', 'Anonymous talk', '7.0']], $rows);
        $buttons = $section?->querySelectorAll('tbody tr:first-child button') ?? [];
        self::assertSame(['select', 'skip'], array_map(
            static fn(Element $button): ?string => $button->getAttribute('value'),
            iterator_to_array($buttons),
        ), 'Once the jury is closed, the editors select or pass over');
    }

    /**
     * Editors select and turn down the proposals of open calls in the module, and wait for the jury of an anonymous
     * call; users who may not change the proposals decide nothing
     *
     * @return void
     *
     * @throws ContainerExceptionInterface If a service is missing
     * @throws DBALException If the proposals cannot be read or written
     * @throws InvalidArgumentException If the user is missing
     * @throws RouteNotFoundException If the form of a record has no route
     * @throws Exception If a message cannot be queued
     */
    public function testEditorsDecideInTheModule(): void
    {
        $page = $this->page(1, 2);
        self::assertNull($page->querySelector('#call-1')?->parentElement?->querySelector('button'), 'The jury decides');
        $workshop = $page->querySelector('#call-2')?->parentElement;
        $buttons = [];
        foreach ($workshop?->querySelectorAll('tbody button') ?? [] as $button) {
            $buttons[] = $button->getAttribute('value');
        }

        self::assertSame(['select', 'reject'], $buttons);
        self::assertStringContainsString('once the call is closed', (string) $workshop?->textContent);
        $uid = (int) $workshop?->querySelector('input[name="proposal"]')?->getAttribute('value');

        $denied = $this->decide(2, ['call' => '2', 'proposal' => (string) $uid, 'decision' => 'select']);
        self::assertSame(303, $denied->getStatusCode());
        $proposals = $this->get(Proposals::class);
        self::assertSame(ProposalStatus::Submitted, $proposals->get($uid)?->status);
        $this->decide(1, ['call' => '2', 'proposal' => (string) $uid, 'decision' => 'select']);
        $selected = $proposals->get($uid);
        self::assertInstanceOf(Proposal::class, $selected);
        self::assertSame(ProposalStatus::Selected, $selected->status);
        $workshop = $this->page(1, 2)->querySelector('#call-2')?->parentElement;
        self::assertStringContainsString('Selected', (string) $workshop?->textContent);
        self::assertStringContainsString('until ', (string) $workshop?->textContent);
        self::assertNull($workshop?->querySelector('tbody button'), 'Nothing is decided twice');

        $call = $this->get(Calls::class)->find(2);
        self::assertInstanceOf(Call::class, $call);
        $own = $proposals->ofPerson(42, 2);
        self::assertCount(1, $own);
        self::assertTrue($this->get(Selection::class)->answer($call, $own[0], true, new DateTimeImmutable()));
        $workshop = $this->page(1, 2)->querySelector('#call-2')?->parentElement;
        $link = $workshop?->querySelector('a[href*="tx_twevents_session"]');
        self::assertStringContainsString('Hidden session', (string) $link?->textContent);

        // Should the takeover have failed, the editors create the session
        $this->get(ConnectionPool::class)->getConnectionForTable('tx_twevents_proposal')
            ->update('tx_twevents_proposal', ['session' => 0], ['uid' => $uid]);
        $this->decide(1, ['call' => '2', 'proposal' => (string) $uid, 'decision' => 'takeover']);
        self::assertGreaterThan(0, $this->get(Takeover::class)->existing($uid));
    }

    /**
     * Without a folder, the module asks for one; without access to it, it lists nothing
     *
     * @return void
     *
     * @throws ContainerExceptionInterface If a service is missing
     * @throws DBALException If the proposals cannot be read
     * @throws InvalidArgumentException If the user is missing
     * @throws RouteNotFoundException If the form of a record has no route
     */
    public function testTheModuleNeedsAFolderAndAccess(): void
    {
        self::assertStringContainsString('Choose the folder', (string) $this->page(1, 0)->body?->textContent);
        self::assertTrue($this->get(ModuleProvider::class)->accessGranted(
            ProposalModuleController::MODULE,
            $this->setUpBackendUser(2),
        ));
        $denied = $this->page(2, 2);
        self::assertStringContainsString('You may not see', (string) $denied->body?->textContent);
        self::assertStringNotContainsString('Workshop', (string) $denied->body?->textContent);
    }

    /**
     * The module as a backend user sees it
     *
     * @param integer $user Uid of the user
     * @param integer $id   Uid of the chosen page
     *
     * @return HTMLDocument
     *
     * @throws ContainerExceptionInterface If a service is missing
     * @throws DBALException If the proposals cannot be read
     * @throws InvalidArgumentException If the user is missing
     * @throws RouteNotFoundException If the form of a record has no route
     */
    private function page(int $user, int $id): HTMLDocument
    {
        $html = (string) $this->get(ProposalModuleController::class)->index($this->request($user, $id))->getBody();

        return HTMLDocument::createFromString($html, LIBXML_NOERROR);
    }

    /**
     * Send a decision to the module as a backend user
     *
     * @param integer               $user Uid of the user
     * @param array<string, string> $body Decision
     *
     * @return ResponseInterface
     *
     * @throws ContainerExceptionInterface If a service is missing
     * @throws DBALException If the proposals cannot be read or written
     * @throws InvalidArgumentException If the user is missing
     * @throws RouteNotFoundException If the route of the module is missing
     * @throws Exception If the message cannot be queued
     */
    private function decide(int $user, array $body): ResponseInterface
    {
        $request = $this->request($user, 2)->withMethod('POST')->withParsedBody($body);

        return $this->get(ProposalModuleController::class)->decide($request);
    }

    /**
     * A request to the module for a backend user
     *
     * @param integer $user Uid of the user
     * @param integer $id   Uid of the chosen page
     *
     * @return ServerRequestInterface
     *
     * @throws ContainerExceptionInterface If a service is missing
     * @throws InvalidArgumentException If the user is missing
     */
    private function request(int $user, int $id): ServerRequestInterface
    {
        $backendUser = $this->setUpBackendUser($user);
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($backendUser);
        $module = ProposalModuleController::MODULE;
        $request = new ServerRequest('https://localhost/typo3/module/content/proposals?id=' . $id, 'GET')
            ->withQueryParams(['id' => (string) $id])
            ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE)
            ->withAttribute('route', $this->get(Router::class)->getRoute($module));
        $request = $request
            ->withAttribute('normalizedParams', NormalizedParams::createFromRequest($request))
            ->withAttribute('module', $this->get(ModuleProvider::class)->getModule($module, $backendUser));
        $GLOBALS['TYPO3_REQUEST'] = $request;

        return $request;
    }
}
