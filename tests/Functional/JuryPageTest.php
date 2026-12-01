<?php

/**
 * The page of the jury, as members and the lead use it without JavaScript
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
use Dom\HTMLDocument;
use InvalidArgumentException;
use Override;
use Psr\Container\ContainerExceptionInterface;
use Psr\Http\Message\ResponseInterface;
use RuntimeException;
use SodiumException;
use Tollwerk\TwEvents\Call\Call;
use Tollwerk\TwEvents\Call\Calls;
use Tollwerk\TwEvents\Call\Jury;
use Tollwerk\TwEvents\Call\JuryPhase;
use Tollwerk\TwEvents\Call\ProposalData;
use Tollwerk\TwEvents\Call\Proposals;
use Tollwerk\TwEvents\Upgrades\EventTimesUpgradeWizard;
use TYPO3\CMS\Core\Crypto\Cipher\CipherException;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Http\StreamFactory;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequest;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequestContext;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * The page of the jury, as members and the lead use it without JavaScript
 *
 * Alan is the only member of the jury of the anonymous call for presentations at the summit, Grace leads its meeting
 * and Ada submitted the proposals.
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwEvents
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-events
 */
final class JuryPageTest extends FunctionalTestCase
{
    /**
     * Path of the call on the page of the jury
     *
     * @var string
     */
    private const string CALL = '/jury?tx_twevents_jury%5Bcall%5D=1';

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
     * Set up a site with the page of the jury, and an anonymous call with a jury and a lead
     *
     * @return void
     *
     * @throws ContainerExceptionInterface If a service is missing
     * @throws DBALException If the records cannot be written
     * @throws RuntimeException If the folder of the site cannot be created
     */
    #[Override]
    protected function setUp(): void
    {
        $this->configurationToUseInTestInstance = ['FE' => ['cacheHash' => ['enforceValidation' => false]]];
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/Fixtures/Calls.csv');
        $this->importCSVDataSet(__DIR__ . '/Fixtures/Jury.csv');
        $this->get(EventTimesUpgradeWizard::class)->executeUpdate();
        $database = $this->get(ConnectionPool::class);
        $database->getConnectionForTable('fe_users')->update('fe_users', ['usergroup' => '1'], ['uid' => 3]);
        $database->getConnectionForTable('fe_users')->update('fe_users', ['usergroup' => '2'], ['uid' => 2]);
        $database->getConnectionForTable('tx_twevents_call')
            ->update('tx_twevents_call', ['jury' => 1, 'lead' => 2], ['uid' => 1]);
        $database->getConnectionForTable('tx_twevents_call_template')->update(
            'tx_twevents_call_template',
            ['axis_x_from' => 'Tech', 'axis_x_to' => 'Non-Tech', 'axis_y_from' => 'Web', 'axis_y_to' => 'Non-Web'],
            ['uid' => 1],
        );
        $sites = $this->instancePath . '/typo3conf/sites/events';
        GeneralUtility::mkdir_deep($sites);
        file_put_contents($sites . '/config.yaml', <<<'YAML'
            rootPageId: 1
            base: 'http://localhost/'
            dependencies:
              - typo3/fluid-styled-content
              - tollwerk/tw-accounts
              - tollwerk/tw-events
            languages:
              - title: English
                languageId: 0
                base: /
                locale: en_US.UTF-8
            YAML);
        file_put_contents($sites . '/settings.yaml', <<<'YAML'
            twAccounts:
              pages:
                signIn: 4
            twEvents:
              pages:
                jury: 6
            YAML);
        file_put_contents($sites . '/setup.typoscript', <<<'TYPOSCRIPT'
            page = PAGE
            page.10 = FLUIDTEMPLATE
            page.10.file = EXT:tw_events/tests/Functional/Fixtures/Page/Page.html
            lib.content < styles.content.get
            TYPOSCRIPT);
    }

    /**
     * Visitors are asked to sign in, people without a jury learn so, and members find the calls of their jury until
     * the event is over
     *
     * @return void
     *
     * @throws InvalidArgumentException If the request is invalid
     * @throws ContainerExceptionInterface If a service is missing
     * @throws DBALException If the event cannot be changed
     */
    public function testThePageListsTheCallsOfTheJury(): void
    {
        $visitor = $this->text($this->page('/jury'));
        self::assertStringContainsString('Please sign in to see the calls of your jury.', $visitor);
        self::assertStringContainsString('You are not part of a jury.', $this->text($this->page('/jury', 1)));
        $page = $this->page('/jury', 3);
        $link = $page->querySelector('.Jury__call a');
        self::assertSame('Call for Presentations: Summit 2099', trim((string) $link?->textContent));
        self::assertStringContainsString('tx_twevents_jury%5Bcall%5D=1', (string) $link?->getAttribute('href'));
        self::assertStringContainsString('(still open)', $this->text($page));
        self::assertStringContainsString('You are not part of a jury.', $this->text($this->page(self::CALL, 1)));

        // Once the event is over, the jury is closed to its members and the call no longer links it
        $this->get(ConnectionPool::class)->getConnectionForTable('tx_twevents_event')
            ->update('tx_twevents_event', ['over_at' => time() - 60], ['uid' => 1]);
        self::assertNull($this->page('/jury', 3)->querySelector('.Jury__call a'));
        self::assertNull($this->page(self::CALL, 3)->querySelector('form'));
        self::assertNull($this->page('/event/summit/call-for-presentations', 3)->querySelector('.Proposals__jury'));
    }

    /**
     * The page of the call links the page of the jury for its members and its lead, and for nobody else
     *
     * @return void
     *
     * @throws InvalidArgumentException If the request is invalid
     */
    public function testTheCallLinksThePageOfTheJury(): void
    {
        $path = '/event/summit/call-for-presentations';
        foreach ([3 => true, 2 => true, 1 => false] as $person => $linked) {
            $link = $this->page($path, $person)->querySelector('.Proposals__jury a');
            self::assertSame($linked, $link instanceof \Dom\Element, 'Person ' . $person);
            if (!($link instanceof \Dom\Element)) {
                continue;
            }

            self::assertStringStartsWith('/jury?tx_twevents_jury%5Bcall%5D=1', (string) $link->getAttribute('href'));
        }
    }

    /**
     * A member rates a proposal with the scales, sees only the own ratings, is told about invalid choices, and
     * finishes after confirming it, which begins the meeting as the only member
     *
     * @return void
     *
     * @throws CipherException If a person cannot be encrypted
     * @throws ContainerExceptionInterface If a service is missing
     * @throws DBALException If the jury cannot be read
     * @throws InvalidArgumentException If the request is invalid
     * @throws RuntimeException If the database cannot search the lists of groups
     * @throws SodiumException If a key cannot be derived
     */
    public function testAMemberRatesAndFinishes(): void
    {
        [$forms, $captions] = $this->submitted();
        $page = $this->page(self::CALL, 3);
        self::assertSame(['Forms', 'Captions'], $this->titles($page));
        self::assertStringContainsString('You rated 0 of 2 proposals.', $this->text($page));

        $proposal = self::CALL . '&tx_twevents_jury%5Bproposal%5D=' . $forms;
        $page = $this->page($proposal, 3);
        self::assertSame('Forms', trim((string) $page->querySelector('#jury-proposal-title')?->textContent));
        self::assertCount(10, $page->querySelectorAll('input[name="tx_twevents_jury[x]"]'));
        self::assertStringContainsString('Placement between Tech (1) and Non-Tech (10)', $this->text($page));
        $values = ['proposal' => (string) $forms, 'rating' => '11', 'x' => '2', 'y' => '3', 'rate' => 'next'];
        $invalid = $this->document($this->send($proposal, $values, 3));
        self::assertStringContainsString('Please choose a number from 1 to 10.', $this->text($invalid));

        $response = $this->send($proposal, ['rating' => '8', 'note' => 'Strong'] + $values, 3);
        self::assertSame(303, $response->getStatusCode());
        self::assertStringContainsString('proposal%5D=' . $captions, $response->getHeaderLine('Location'));
        self::assertSame(8, $this->get(Jury::class)->rating($forms, 3)?->rating);
        $page = $this->page(self::CALL, 3);
        self::assertStringContainsString('You rated 1 of 2 proposals.', $this->text($page));
        self::assertNull($page->querySelector('.JuryMap'), 'The map waits until the member finishes');

        $asking = $this->document($this->send(self::CALL, ['ask' => 'finish'], 3));
        self::assertStringContainsString('Do you really want to finish rating?', $this->text($asking));
        self::assertSame(303, $this->send(self::CALL, ['finish' => '1'], 3)->getStatusCode());
        self::assertSame(JuryPhase::Meeting, $this->call()->juryPhase(new DateTimeImmutable()));
        $page = $this->page(self::CALL, 3);
        self::assertNotNull($page->querySelector('.JuryMap'));
        self::assertNull($page->querySelector('button[name="tx_twevents_jury[up]"]'), 'Only the lead orders');
    }

    /**
     * The lead orders the proposals in the meeting and closes the jury, which leaves the order of the titles
     *
     * @return void
     *
     * @throws CipherException If a person cannot be encrypted
     * @throws ContainerExceptionInterface If a service is missing
     * @throws DBALException If the jury cannot be read
     * @throws InvalidArgumentException If the request is invalid
     * @throws SodiumException If a key cannot be derived
     */
    public function testTheLeadOrdersAndCloses(): void
    {
        [$forms, $captions] = $this->submitted();
        $page = $this->page(self::CALL, 2);
        self::assertStringContainsString('0 of 1 members finished rating.', $this->text($page));
        self::assertSame([], $this->titles($page), 'The lead sees no ratings before the meeting');
        $this->send(self::CALL, ['ask' => 'start'], 2);
        self::assertSame(303, $this->send(self::CALL, ['start' => '1'], 2)->getStatusCode());

        $page = $this->page(self::CALL, 2);
        self::assertSame(['Forms', 'Captions'], $this->titles($page));
        self::assertNull($page->querySelector('#jury-proposal-' . $forms . ' button[name="tx_twevents_jury[up]"]'));
        $response = $this->send(self::CALL, ['up' => (string) $captions], 2);
        self::assertStringEndsWith('#jury-proposal-' . $captions, $response->getHeaderLine('Location'));
        self::assertSame(['Captions', 'Forms'], $this->titles($this->page(self::CALL, 2)));
        self::assertSame(200, $this->send(self::CALL, ['decide' => '1'], 3)->getStatusCode(), 'Only the lead closes');
        self::assertSame(303, $this->send(self::CALL, ['decide' => '1'], 2)->getStatusCode());
        $order = $this->page(self::CALL, 3)->querySelectorAll('.Jury__decided li');
        self::assertSame(['Captions', 'Forms'], array_map(
            static fn(\Dom\Element $item): string => trim((string) $item->textContent),
            iterator_to_array($order),
        ));
        self::assertFalse($this->call()->conceals());
    }

    /**
     * Two proposals of Ada in the anonymous call, which is closed now
     *
     * @return array{integer, integer} Uids of "Forms" and "Captions"
     *
     * @throws CipherException If a person cannot be encrypted
     * @throws ContainerExceptionInterface If a service is missing
     * @throws DBALException If they cannot be written
     * @throws SodiumException If a key cannot be derived
     */
    private function submitted(): array
    {
        $proposals = $this->get(Proposals::class);
        $now = new DateTimeImmutable('2026-11-01 12:00:00');
        $forms = $proposals->submit($this->call(), 1, new ProposalData('Forms', 'About forms.', '<p>Forms.</p>'), $now);
        $captions = $proposals->submit($this->call(), 1, new ProposalData('Captions', 'About captions.', ''), $now);
        $this->get(ConnectionPool::class)->getConnectionForTable('tx_twevents_call')
            ->update('tx_twevents_call', ['end' => '2026-11-30 23:59:00'], ['uid' => 1]);

        return [$forms, $captions];
    }

    /**
     * The anonymous call as stored now
     *
     * @return Call
     *
     * @throws ContainerExceptionInterface If a service is missing
     * @throws DBALException If it cannot be read
     */
    private function call(): Call
    {
        $call = $this->get(Calls::class)->find(1);
        self::assertInstanceOf(Call::class, $call);

        return $call;
    }

    /**
     * Titles in the ranking of a page
     *
     * @param HTMLDocument $page Page
     *
     * @return list<string>
     */
    private function titles(HTMLDocument $page): array
    {
        $titles = [];
        foreach ($page->querySelectorAll('.Jury__table tbody th') as $cell) {
            $titles[] = trim((string) $cell->textContent);
        }

        return $titles;
    }

    /**
     * Send a form of the page of the jury as a person
     *
     * @param string                $path   Path
     * @param array<string, string> $values Values of the fields
     * @param integer               $person Uid of the person
     *
     * @return ResponseInterface
     *
     * @throws InvalidArgumentException If the request is invalid
     */
    private function send(string $path, array $values, int $person): ResponseInterface
    {
        $body = ['tx_twevents_jury' => $values];
        $request = new InternalRequest('http://localhost' . $path)
            ->withMethod('POST')
            ->withBody(new StreamFactory()->createStream(http_build_query($body)))
            ->withParsedBody($body);

        return $this->executeFrontendSubRequest($request, new InternalRequestContext()->withFrontendUserId($person));
    }

    /**
     * A page, which must be found
     *
     * @param string  $path   Path
     * @param integer $person Uid of the person who is signed in, or 0
     *
     * @return HTMLDocument
     *
     * @throws InvalidArgumentException If the request is invalid
     */
    private function page(string $path, int $person = 0): HTMLDocument
    {
        $context = new InternalRequestContext();
        $response = $this->executeFrontendSubRequest(
            new InternalRequest('http://localhost' . $path),
            $person > 0 ? $context->withFrontendUserId($person) : $context,
        );
        self::assertSame(200, $response->getStatusCode(), $path . ': ' . substr((string) $response->getBody(), 0, 800));

        return $this->document($response);
    }

    /**
     * The document of a response
     *
     * @param ResponseInterface $response Response
     *
     * @return HTMLDocument
     */
    private function document(ResponseInterface $response): HTMLDocument
    {
        return HTMLDocument::createFromString((string) $response->getBody(), LIBXML_NOERROR);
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
}
