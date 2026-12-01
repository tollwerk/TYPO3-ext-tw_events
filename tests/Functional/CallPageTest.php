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
use Dom\Element;
use Dom\HTMLDocument;
use InvalidArgumentException;
use LogicException;
use Override;
use Psr\Container\ContainerExceptionInterface;
use Psr\Http\Message\ResponseInterface;
use RuntimeException;
use SodiumException;
use Tollwerk\TwAccounts\Invitation\Invitations;
use Tollwerk\TwAccounts\Person\Accounts;
use Tollwerk\TwEvents\Call\Call;
use Tollwerk\TwEvents\Call\Calls;
use Tollwerk\TwEvents\Call\Proposal;
use Tollwerk\TwEvents\Call\Proposals;
use Tollwerk\TwEvents\Call\ProposalStatus;
use Tollwerk\TwEvents\Call\Selection;
use Tollwerk\TwEvents\Upgrades\EventTimesUpgradeWizard;
use TYPO3\CMS\Core\Cache\Backend\Typo3DatabaseBackend;
use TYPO3\CMS\Core\Crypto\Cipher\CipherException;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\DataHandling\DataHandler;
use TYPO3\CMS\Core\Exception\SiteNotFoundException;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Http\StreamFactory;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequest;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequestContext;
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
     * File the mails go to
     *
     * @var string
     */
    private string $mbox = '';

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
        // Cached pages stay in the database, to see their lifetime; addresses need no cHash; mails go to a file
        $this->mbox = sys_get_temp_dir() . '/tw-events-calls-' . getmypid() . '.mbox';
        if (is_file($this->mbox)) {
            unlink($this->mbox);
        }

        $this->configurationToUseInTestInstance = [
            'SYS' => ['caching' => ['cacheConfigurations' => ['pages' => ['backend' => Typo3DatabaseBackend::class]]]],
            'FE' => ['cacheHash' => ['enforceValidation' => false]],
            'MAIL' => [
                'transport' => 'mbox',
                'transport_mbox_file' => $this->mbox,
                'defaultMailFromAddress' => 'hello@example.org',
            ],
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
              - tollwerk/tw-accounts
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
        // Profiles need no photo here; the sign-in and the account have pages of their own
        file_put_contents($sites . '/settings.yaml', <<<'YAML'
            twAccounts:
              profile:
                required: [first_name, last_name, tx_twaccounts_pronouns, tx_twaccounts_biography]
              pages:
                signIn: 4
                account: 5
            twEvents:
              calls:
                editors: editors@example.org
            YAML);
        file_put_contents($sites . '/setup.typoscript', <<<'TYPOSCRIPT'
            page = PAGE
            page.10 = FLUIDTEMPLATE
            page.10.file = EXT:tw_events/tests/Functional/Fixtures/Page/Page.html
            lib.content < styles.content.get
            TYPOSCRIPT);
    }

    /**
     * Remove the mails
     *
     * @return void
     */
    #[Override]
    protected function tearDown(): void
    {
        if (is_file($this->mbox)) {
            unlink($this->mbox);
        }

        parent::tearDown();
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
     * Without an account, the page of an open call asks to sign in and comes back after it; a closed call has no form
     *
     * @return void
     *
     * @throws InvalidArgumentException If the request is invalid
     */
    public function testCallsAskToSignIn(): void
    {
        $page = $this->page('/event/meetup/call-for-presentations');
        self::assertStringContainsString('Sign in to submit a proposal.', $this->text($page));
        self::assertSame(
            '/sign-in?redirect=%2Fevent%2Fmeetup%2Fcall-for-presentations',
            $page->querySelector('.Proposals__sign-in a')?->getAttribute('href'),
        );
        self::assertNull($page->querySelector('form'));

        $closed = $this->page('/event/quiet/call-for-presentations', 1);
        self::assertNull($closed->querySelector('form'));
        self::assertNull($closed->querySelector('.Proposals__sign-in'));
    }

    /**
     * A person whose profile lacks a detail completes it on the account page first; workshops need a tagline
     *
     * @return void
     *
     * @throws InvalidArgumentException If the request is invalid
     */
    public function testIncompleteProfilesLinkTheAccount(): void
    {
        $page = $this->page('/event/meetup/call-for-presentations', 2);
        self::assertNull($page->querySelector('form'));
        self::assertSame(
            '/account#account-profile-field-tx_twaccounts_biography',
            $page->querySelector('#proposals-missing a')?->getAttribute('href'),
        );

        self::assertNotNull($this->page('/event/meetup/call-for-presentations', 3)->querySelector('form'));
        $workshops = $this->page('/event/workshop-day/call-for-workshops', 3);
        self::assertNull($workshops->querySelector('form'));
        self::assertStringEndsWith(
            '#account-profile-field-tx_twaccounts_tagline',
            (string) $workshops->querySelector('#proposals-missing a')?->getAttribute('href'),
        );
    }

    /**
     * A person submits a proposal: the server checks every value, keeps them on errors, and loads the page again
     * after the proposal is stored, which then lists it
     *
     * @return void
     *
     * @throws ContainerExceptionInterface If a service is missing
     * @throws DBALException If the proposals cannot be read
     * @throws InvalidArgumentException If the request is invalid
     */
    public function testPeopleSubmitProposals(): void
    {
        $page = $this->page('/event/meetup/call-for-presentations', 1);
        $durations = [];
        foreach ($page->querySelectorAll('input[name="tx_twevents_proposals[duration]"]') as $input) {
            $durations[] = $input->getAttribute('value');
        }

        self::assertSame(['20', '30', '45', '60'], $durations);
        self::assertNull($page->querySelector('input[name="tx_twevents_proposals[attendance]"]'));
        self::assertNull($page->querySelector('input[name="tx_twevents_proposals[revenue]"]'));

        $values = [
            'title' => 'Forms for everyone',
            'summary' => 'Labels, errors and hints.',
            'description' => "Why forms fail.\n\nAnd how *not* to.",
            'duration' => '30',
            'note' => 'First time speaking.',
            'consent' => '1',
        ];
        $wrong = [...$values, 'title' => '', 'duration' => '25'];
        $invalid = $this->send('/event/meetup/call-for-presentations', $wrong, 1);
        self::assertSame(200, $invalid->getStatusCode());
        $page = HTMLDocument::createFromString((string) $invalid->getBody(), LIBXML_NOERROR);
        self::assertCount(2, $page->querySelectorAll('#proposal-summary li'));
        self::assertSame('Labels, errors and hints.', $page->querySelector('#proposal-field-summary')?->textContent);
        self::assertSame(0, $this->proposals());

        $response = $this->send('/event/meetup/call-for-presentations', $values, 1);
        self::assertSame(303, $response->getStatusCode());
        self::assertSame(
            'http://localhost/event/meetup/call-for-presentations#proposals-status',
            $response->getHeaderLine('Location'),
        );
        self::assertSame(1, $this->proposals());
        self::assertSame('Forms for everyone', $this->latest('title'));
        self::assertSame(30, $this->latest('duration'));
        self::assertSame(3, $this->latest('call_uid'));
        self::assertSame("<p>Why forms fail.</p>\n<p>And how <em>not</em> to.</p>", $this->latest('description'));
        $mails = $this->mails();
        self::assertCount(2, $mails);
        self::assertStringContainsString('To: Ada Lovelace <ada@example.org>', $mails[0]);
        self::assertStringContainsString('Subject: Your proposal: Forms for everyone', $mails[0]);
        self::assertStringContainsString('Hello Ada Lovelace,', $mails[0]);
        self::assertStringContainsString('http://localhost/event/meetup/call-for-presentations', $mails[0]);
        self::assertStringContainsString('To: editors@example.org', $mails[1]);
        self::assertStringContainsString('Ada Lovelace submitted a new proposal', $mails[1]);
        self::assertStringContainsString('First time speaking.', $mails[1]);
        self::assertStringNotContainsString('First time speaking.', $mails[0]);

        $own = $this->page('/event/meetup/call-for-presentations', 1);
        $list = (string) $own->querySelector('.Proposals__own')?->textContent;
        self::assertStringContainsString('Forms for everyone', $list);
        self::assertNull($this->page('/event/meetup/call-for-presentations', 3)->querySelector('.Proposals__own'));
    }

    /**
     * A person changes their proposal in the form they submitted it with, and withdraws it after a confirmation,
     * which the mails confirm; nobody else sees or changes it
     *
     * @return void
     *
     * @throws ContainerExceptionInterface If a service is missing
     * @throws DBALException If the proposals cannot be read
     * @throws InvalidArgumentException If the request is invalid
     */
    public function testPeopleChangeAndWithdrawTheirProposals(): void
    {
        $path = '/event/meetup/call-for-presentations';
        $values = [
            'title' => 'Forms for everyone',
            'summary' => 'Labels, errors and hints.',
            'description' => "Why forms fail.\n\nAnd how *not* to.",
            'duration' => '30',
            'consent' => '1',
        ];
        $this->send($path, $values, 1);
        $uid = $this->latest('uid');
        self::assertIsInt($uid);
        $uid = (string) $uid;
        self::assertNotNull($this->page($path, 1)->querySelector('.Proposal__actions button[value="' . $uid . '"]'));

        $edit = $this->sent($path, ['edit' => $uid], 1);
        self::assertSame('Edit your proposal', $edit->querySelector('#proposals-title')?->textContent);
        self::assertSame('Forms for everyone', $edit->querySelector('#proposal-field-title')?->getAttribute('value'));
        $description = $edit->querySelector('#proposal-field-description')?->textContent;
        self::assertSame("Why forms fail.\n\nAnd how *not* to.", $description);
        $duration = $edit->querySelector('input[name="tx_twevents_proposals[duration]"][checked]');
        self::assertSame('30', $duration?->getAttribute('value'));
        self::assertNull($edit->querySelector('input[name="tx_twevents_proposals[consent]"]'));

        $changed = [
            'proposal' => $uid,
            'title' => 'Forms for all',
            'summary' => 'Labels.',
            'description' => 'Why.',
            'duration' => '45',
        ];
        $other = $this->sent($path, $changed, 3);
        self::assertNull($other->querySelector('#proposal-field-title[value="Forms for everyone"]'));
        self::assertSame(200, $this->send($path, [...$changed, 'title' => ''], 1)->getStatusCode());
        self::assertSame('Forms for everyone', $this->latest('title'));

        $response = $this->send($path, $changed, 1);
        self::assertSame(303, $response->getStatusCode());
        self::assertStringEndsWith('#proposals-status', $response->getHeaderLine('Location'));
        self::assertSame('Forms for all', $this->latest('title'));
        self::assertSame(45, $this->latest('duration'));

        $this->send($path, ['withdraw' => $uid], 3);
        $question = $this->sent($path, ['withdraw' => $uid], 1);
        $text = (string) $question->querySelector('.Proposals')?->textContent;
        self::assertStringContainsString('“Forms for all”', $text);
        self::assertSame('submitted', $this->latest('status'));

        self::assertSame(303, $this->send($path, ['withdraw' => $uid, 'confirm' => '1'], 1)->getStatusCode());
        self::assertSame('withdrawn', $this->latest('status'));
        $mails = $this->mails();
        self::assertCount(4, $mails);
        self::assertStringContainsString('Subject: Withdrawn: Forms for all', $mails[2]);
        self::assertStringContainsString('You withdrew your proposal to the Call for Presentations', $mails[2]);
        self::assertStringContainsString('Ada Lovelace withdrew a proposal', $mails[3]);
        $own = $this->page($path, 1);
        self::assertNull($own->querySelector('.Proposal__actions'));
        self::assertStringContainsString('withdrawn', (string) $own->querySelector('.Proposal__status')?->textContent);
        $late = $this->sent($path, ['edit' => $uid], 1);
        self::assertNull($late->querySelector('input[name="tx_twevents_proposals[proposal]"]'));
    }

    /**
     * The person who submitted a selected proposal confirms it on the page of the call, or declines it after a
     * question; nobody else answers for it
     *
     * @return void
     *
     * @throws ContainerExceptionInterface If a service is missing
     * @throws DBALException If the proposals cannot be read or written
     * @throws InvalidArgumentException If the request is invalid
     */
    public function testPeopleConfirmOrDeclineTheirSelection(): void
    {
        $path = '/event/meetup/call-for-presentations';
        $values = ['summary' => 'Labels.', 'description' => 'Why.', 'duration' => '30', 'consent' => '1'];
        $this->send($path, ['title' => 'Forms', ...$values], 1);
        $forms = $this->latest('uid');
        $this->send($path, ['title' => 'Captions', ...$values], 1);
        $captions = $this->latest('uid');
        self::assertIsInt($forms);
        self::assertIsInt($captions);
        $call = $this->get(Calls::class)->find(3);
        self::assertInstanceOf(Call::class, $call);
        $selection = $this->get(Selection::class);
        $proposals = $this->get(Proposals::class);
        foreach ([$forms, $captions] as $uid) {
            $proposal = $proposals->get($uid);
            self::assertInstanceOf(Proposal::class, $proposal);
            self::assertTrue($selection->select($call, $proposal, new DateTimeImmutable()));
        }

        $page = $this->page($path, 1);
        self::assertStringContainsString('Please confirm or decline until ', $this->text($page));
        $accept = 'button[name="tx_twevents_proposals[accept]"]';
        self::assertNotNull($page->querySelector($accept . '[value="' . $forms . '"]'));
        $this->send($path, ['accept' => (string) $forms], 3);
        self::assertSame(ProposalStatus::Selected, $this->proposalStatus($forms), 'Only the person answers');

        $response = $this->send($path, ['accept' => (string) $forms], 1);
        self::assertSame(303, $response->getStatusCode());
        self::assertSame(ProposalStatus::Confirmed, $this->proposalStatus($forms));
        $question = $this->sent($path, ['decline' => (string) $captions], 1);
        self::assertSame('Decline proposal', $question->querySelector('#proposals-title')?->textContent);
        self::assertStringContainsString('“Captions”', (string) $question->querySelector('.Proposals')?->textContent);
        self::assertSame(ProposalStatus::Selected, $this->proposalStatus($captions));
        $declined = $this->send($path, ['decline' => (string) $captions, 'confirm' => '1'], 1);
        self::assertSame(303, $declined->getStatusCode());
        self::assertSame(ProposalStatus::Declined, $this->proposalStatus($captions));
        $page = $this->page($path, 1);
        self::assertNull($page->querySelector($accept));
        self::assertStringContainsString('confirmed', $this->text($page));
        self::assertStringContainsString('declined', $this->text($page));
    }

    /**
     * The account lists the own proposals with their call and status; the person who submitted a selected proposal
     * confirms or declines it there. Once the event is over, neither the account nor the page of the call shows the
     * proposals.
     *
     * @return void
     *
     * @throws ContainerExceptionInterface If a service is missing
     * @throws DBALException If the proposals cannot be read or written
     * @throws InvalidArgumentException If the request is invalid
     */
    public function testTheAccountListsOwnProposals(): void
    {
        $path = '/event/meetup/call-for-presentations';
        $values = ['summary' => 'Labels.', 'description' => 'Why.', 'duration' => '30', 'consent' => '1'];
        $this->send($path, ['title' => 'Forms', ...$values], 1);
        $forms = $this->latest('uid');
        self::assertIsInt($forms);
        $call = $this->get(Calls::class)->find(3);
        self::assertInstanceOf(Call::class, $call);
        $proposal = $this->get(Proposals::class)->get($forms);
        self::assertInstanceOf(Proposal::class, $proposal);
        self::assertTrue($this->get(Selection::class)->select($call, $proposal, new DateTimeImmutable()));
        $this->get(ConnectionPool::class)->getConnectionForTable('tt_content')->insert('tt_content', [
            'pid' => 5,
            'CType' => 'twaccounts_account',
            'colPos' => 0,
        ]);

        $part = $this->page('/account', 1)->querySelector('section#account-proposals');
        self::assertInstanceOf(Element::class, $part);
        self::assertSame('Your proposals', trim((string) $part->querySelector('h2')?->textContent));
        $link = $part->querySelector('.AccountProposal__call a');
        self::assertInstanceOf(Element::class, $link);
        self::assertSame('Call for Presentations of Meetup 2099', $link->textContent);
        self::assertSame('http://localhost' . $path, $link->getAttribute('href'));
        self::assertStringContainsString('Please confirm or decline until ', (string) $part->textContent);
        self::assertNull($this->page('/account', 3)->querySelector('section#account-proposals'));

        $question = $this->account(['decline' => (string) $forms], 1);
        self::assertSame(200, $question->getStatusCode());
        self::assertStringContainsString('“Forms”', (string) $question->getBody());
        self::assertSame(ProposalStatus::Selected, $this->proposalStatus($forms));
        $declined = $this->account(['decline' => (string) $forms, 'confirm' => '1'], 1);
        self::assertSame(303, $declined->getStatusCode());
        self::assertStringEndsWith('/account#account-proposals', $declined->getHeaderLine('Location'));
        self::assertSame(ProposalStatus::Declined, $this->proposalStatus($forms));
        $part = $this->page('/account', 1)->querySelector('section#account-proposals');
        self::assertSame('declined', trim((string) $part?->querySelector('.AccountProposal__status')?->textContent));
        self::assertNull($part?->querySelector('form'));

        $this->get(ConnectionPool::class)->getConnectionForTable('tx_twevents_event')
            ->update('tx_twevents_event', ['over_at' => time() - 60], ['uid' => 2]);
        self::assertNull($this->page('/account', 1)->querySelector('section#account-proposals'));
        self::assertNull($this->page($path, 1)->querySelector('.Proposals__own'));
    }

    /**
     * A person invites further speakers with the proposal, but not themselves, withdraws an invitation and removes a
     * speaker who accepted; a further speaker sees the proposal, changes nothing and steps back; withdrawing the
     * proposal closes its open invitations
     *
     * @return void
     *
     * @throws ContainerExceptionInterface If a service is missing
     * @throws DBALException If the proposals or the invitations cannot be read or written
     * @throws InvalidArgumentException If the request is invalid
     * @throws SiteNotFoundException If the site is missing
     * @throws CipherException If a secret invitation cannot be encrypted again
     * @throws LogicException If a hash cannot be made
     * @throws SodiumException If the key of the invitations cannot be derived
     */
    public function testPeopleInviteFurtherSpeakers(): void
    {
        $path = '/event/meetup/call-for-presentations';
        $values = [
            'title' => 'Forms for everyone',
            'summary' => 'Labels.',
            'description' => 'Why.',
            'duration' => '30',
            'speaker1' => 'Alan@example.org',
            'speaker2' => 'ada@example.org',
            'consent' => '1',
        ];
        $form = $this->sent($path, $values, 1);
        self::assertCount(2, $form->querySelectorAll('input[type="email"][name^="tx_twevents_proposals[speaker"]'));
        $summary = (string) $form->querySelector('#proposal-summary')?->textContent;
        self::assertStringContainsString('not your own', $summary);
        self::assertSame(0, $this->proposals());

        self::assertSame(303, $this->send($path, [...$values, 'speaker2' => 'grace@example.org'], 1)->getStatusCode());
        $uid = $this->latest('uid');
        self::assertIsInt($uid);
        self::assertSame(['alan@example.org', 'grace@example.org'], array_column($this->invitations(), 'email'));
        self::assertCount(4, $this->mails());

        $list = $this->page($path, 1)->querySelector('.Proposal__speakers');
        self::assertStringContainsString('grace@example.org (invited)', (string) $list?->textContent);
        $revoked = $this->send($path, ['speakersOf' => (string) $uid, 'revoke' => (string) $this->invitation(1)], 1);
        self::assertSame(303, $revoked->getStatusCode());
        self::assertSame(['open', 'withdrawn'], array_column($this->invitations(), 'status'));

        // Alan accepts in the account and finds the proposal on the page of the call
        $request = new ServerRequest('http://localhost' . $path)
            ->withAttribute('site', $this->get(SiteFinder::class)->getSiteByIdentifier('events'));
        $alan = $this->get(Accounts::class)->person(3);
        $invitations = $this->get(Invitations::class);
        $invitations->open($request, $alan);
        self::assertSame('', $invitations->answer($request, $alan, $this->invitation(0), true));
        $speaking = $this->page($path, 3);
        self::assertNotNull($speaking->querySelector('button[name="tx_twevents_proposals[stepBack]"]'));
        self::assertNull($speaking->querySelector('button[name="tx_twevents_proposals[edit]"]'));
        $own = (string) $this->page($path, 1)->querySelector('.Proposal__speakers')?->textContent;
        self::assertStringContainsString('Alan Turing (speaks along)', $own);

        // Without room for more, a change offers one field for the one place left
        $edit = $this->sent($path, ['edit' => (string) $uid], 1);
        self::assertCount(1, $edit->querySelectorAll('input[type="email"][name^="tx_twevents_proposals[speaker"]'));

        self::assertSame(303, $this->send($path, ['speakersOf' => (string) $uid, 'remove' => '3'], 1)->getStatusCode());
        $own = (string) $this->page($path, 1)->querySelector('.Proposals__own')?->textContent;
        self::assertStringNotContainsString('Alan', $own);
        self::assertNull($this->page($path, 3)->querySelector('.Proposals__own'));

        // A change invites Alan and Grace again; Alan accepts and steps back
        $changed = [
            ...$values,
            'proposal' => (string) $uid,
            'speaker1' => 'alan@example.org',
            'speaker2' => 'grace@example.org',
        ];
        unset($changed['consent']);
        self::assertSame(303, $this->send($path, $changed, 1)->getStatusCode());
        self::assertSame(['open', 'open'], array_column(\array_slice($this->invitations(), 2), 'status'));
        $invitations->open($request, $alan);
        self::assertSame('', $invitations->answer($request, $alan, $this->invitation(2), true));
        self::assertSame(303, $this->send($path, ['stepBack' => (string) $uid], 3)->getStatusCode());
        self::assertNull($this->page($path, 3)->querySelector('.Proposals__own'));

        // Withdrawing the proposal closes the invitation that is still open
        self::assertSame(303, $this->send($path, ['withdraw' => (string) $uid, 'confirm' => '1'], 1)->getStatusCode());
        self::assertSame('withdrawn', $this->invitations()[3]['status'] ?? null);
    }

    /**
     * A workshop asks whether people can also take part remotely, if the call allows it, and who wants its ticket
     * revenue must be able to invoice it; an anonymous call asks people not to name themselves
     *
     * @return void
     *
     * @throws ContainerExceptionInterface If a service is missing
     * @throws DBALException If the proposals cannot be read
     * @throws InvalidArgumentException If the request is invalid
     */
    public function testWorkshopsAskForRemoteParticipationAndInvoices(): void
    {
        $page = $this->page('/event/workshop-day/call-for-workshops', 1);
        self::assertCount(2, $page->querySelectorAll('input[name="tx_twevents_proposals[attendance]"]'));
        self::assertNotNull($page->querySelector('input[name="tx_twevents_proposals[revenue]"]'));
        self::assertNull($page->querySelector('.Proposals__anonymous'));

        $values = [
            'title' => 'Testing with screen readers',
            'summary' => 'Hands on.',
            'description' => 'Bring a laptop.',
            'duration' => '360',
            'attendance' => 'mixed',
            'revenue' => '1',
            'consent' => '1',
        ];
        $invalid = $this->send('/event/workshop-day/call-for-workshops', $values, 1);
        self::assertSame(200, $invalid->getStatusCode());
        self::assertSame(0, $this->proposals());

        $valid = $this->send('/event/workshop-day/call-for-workshops', [...$values, 'invoice' => '1'], 1);
        self::assertSame(303, $valid->getStatusCode());
        self::assertSame('workshop', $this->latest('kind'));
        self::assertSame('mixed', $this->latest('attendance_mode'));
        self::assertSame(1, $this->latest('revenue'));
        self::assertSame(1, $this->latest('invoice'));

        $anonymous = $this->page('/event/summit/call-for-presentations', 1);
        self::assertNotNull($anonymous->querySelector('.Proposals__anonymous'));
        $talk = ['title' => 'Captions', 'summary' => 'Why.', 'description' => 'How.', 'consent' => '1'];
        self::assertSame(303, $this->send('/event/summit/call-for-presentations', $talk, 1)->getStatusCode());
        $mails = $this->mails();
        $editors = (string) array_last($mails);
        self::assertStringContainsString('To: editors@example.org', $editors);
        self::assertStringContainsString('Captions', $editors);
        self::assertStringNotContainsString('Ada', $editors);
        self::assertStringNotContainsString('Lovelace', $editors);
        $confirmation = $mails[\count($mails) - 2] ?? '';
        self::assertStringContainsString('the jury reads all proposals without names', $confirmation);
    }

    /**
     * The invitations to speak along, the oldest first
     *
     * @return list<array<string, mixed>>
     *
     * @throws ContainerExceptionInterface If a service is missing
     * @throws DBALException If they cannot be read
     */
    private function invitations(): array
    {
        return $this->get(ConnectionPool::class)->getConnectionForTable('tx_twaccounts_invitation')
            ->select(['uid', 'email', 'status'], 'tx_twaccounts_invitation', [], [], ['uid' => 'ASC'])
            ->fetchAllAssociative();
    }

    /**
     * Uid of an invitation to speak along
     *
     * @param integer $index Position among the invitations, the oldest first
     *
     * @return integer Uid, or 0 if there is none at that position
     *
     * @throws ContainerExceptionInterface If a service is missing
     * @throws DBALException If they cannot be read
     */
    private function invitation(int $index): int
    {
        $uid = $this->invitations()[$index]['uid'] ?? null;

        return is_numeric($uid) ? (int) $uid : 0;
    }

    /**
     * The mails sent, each decoded, in their order; the file holds them one after the other, each from its recipient
     *
     * @return list<string>
     */
    private function mails(): array
    {
        $mbox = is_file($this->mbox) ? (string) file_get_contents($this->mbox) : '';
        $parts = preg_split('/^(?=To: )/m', $mbox);
        $mails = [];
        foreach (\is_array($parts) ? $parts : [] as $part) {
            if (trim($part) === '') {
                continue;
            }

            $mails[] = quoted_printable_decode($part);
        }

        return $mails;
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
     * Number of stored proposals
     *
     * @return integer
     *
     * @throws ContainerExceptionInterface If a service is missing
     * @throws DBALException If they cannot be counted
     */
    private function proposals(): int
    {
        return $this->get(ConnectionPool::class)->getConnectionForTable('tx_twevents_proposal')
            ->count('*', 'tx_twevents_proposal', []);
    }

    /**
     * A column of the proposal stored last
     *
     * @param string $column Column
     *
     * @return mixed Value of the column
     *
     * @throws ContainerExceptionInterface If a service is missing
     * @throws DBALException If it cannot be read
     */
    private function latest(string $column): mixed
    {
        return $this->get(ConnectionPool::class)->getConnectionForTable('tx_twevents_proposal')
            ->select([$column], 'tx_twevents_proposal', [], [], ['uid' => 'DESC'], 1)->fetchOne();
    }

    /**
     * Send the form of a call as a person
     *
     * @param string                $path   Path of the call
     * @param array<string, string> $values Values of the fields
     * @param integer               $person Uid of the person
     *
     * @return ResponseInterface
     *
     * @throws InvalidArgumentException If the request is invalid
     */
    private function send(string $path, array $values, int $person): ResponseInterface
    {
        $body = ['tx_twevents_proposals' => $values];
        $request = new InternalRequest('http://localhost' . $path)
            ->withMethod('POST')
            ->withBody(new StreamFactory()->createStream(http_build_query($body)))
            ->withParsedBody($body);

        return $this->executeFrontendSubRequest($request, new InternalRequestContext()->withFrontendUserId($person));
    }

    /**
     * Send a form of the own proposals on the account page as a person
     *
     * @param array<string, string> $values Values of the fields
     * @param integer               $person Uid of the person
     *
     * @return ResponseInterface
     *
     * @throws InvalidArgumentException If the request is invalid
     */
    private function account(array $values, int $person): ResponseInterface
    {
        $body = ['tx_twevents_account' => $values];
        $request = new InternalRequest('http://localhost/account')
            ->withMethod('POST')
            ->withBody(new StreamFactory()->createStream(http_build_query($body)))
            ->withParsedBody($body);

        return $this->executeFrontendSubRequest($request, new InternalRequestContext()->withFrontendUserId($person));
    }

    /**
     * The page after sending the form of a call as a person
     *
     * @param string                $path   Path of the call
     * @param array<string, string> $values Values of the fields
     * @param integer               $person Uid of the person
     *
     * @return HTMLDocument
     *
     * @throws InvalidArgumentException If the request is invalid
     */
    private function sent(string $path, array $values, int $person): HTMLDocument
    {
        return HTMLDocument::createFromString((string) $this->send($path, $values, $person)->getBody(), LIBXML_NOERROR);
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
     * Status of a proposal as it is stored now
     *
     * @param integer $uid Uid of the proposal
     *
     * @return ProposalStatus|null Status, or NULL if the proposal does not exist
     *
     * @throws ContainerExceptionInterface If a service is missing
     * @throws DBALException If it cannot be read
     */
    private function proposalStatus(int $uid): ?ProposalStatus
    {
        return $this->get(Proposals::class)->get($uid)?->status;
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
     * @param string  $path   Path
     * @param integer $person Uid of the person who is signed in, or 0
     *
     * @return ResponseInterface
     *
     * @throws InvalidArgumentException If the request is invalid
     */
    private function request(string $path, int $person = 0): ResponseInterface
    {
        $context = new InternalRequestContext();

        return $this->executeFrontendSubRequest(
            new InternalRequest('http://localhost' . $path),
            $person > 0 ? $context->withFrontendUserId($person) : $context,
        );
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
        $response = $this->request($path, $person);
        self::assertSame(200, $response->getStatusCode(), $path . ': ' . substr((string) $response->getBody(), 0, 800));

        return HTMLDocument::createFromString((string) $response->getBody(), LIBXML_NOERROR);
    }
}
