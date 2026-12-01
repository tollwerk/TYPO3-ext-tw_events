<?php

/**
 * The editors select, pass over and turn down proposals, the people answer, and the editors close the selection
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
use Override;
use Psr\Container\ContainerExceptionInterface;
use RuntimeException;
use SodiumException;
use Tollwerk\TwEvents\Call\Call;
use Tollwerk\TwEvents\Call\Calls;
use Tollwerk\TwEvents\Call\Proposal;
use Tollwerk\TwEvents\Call\ProposalData;
use Tollwerk\TwEvents\Call\Proposals;
use Tollwerk\TwEvents\Call\ProposalStatus;
use Tollwerk\TwEvents\Call\Selection;
use Tollwerk\TwEvents\Call\Takeover;
use Tollwerk\TwEvents\Upgrades\EventTimesUpgradeWizard;
use TYPO3\CMS\Core\Crypto\Cipher\CipherException;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * The editors select, pass over and turn down proposals, the people answer, and the editors close the selection
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwEvents
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-events
 */
final class SelectionTest extends FunctionalTestCase
{
    /**
     * Extensions of the core to load
     *
     * @var array<non-empty-string>
     */
    #[Override]
    protected array $coreExtensionsToLoad = ['filemetadata', 'felogin', 'fluid_styled_content', 'rte_ckeditor'];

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
     * Set up the site with the calls; mails go to a file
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
        $this->mbox = sys_get_temp_dir() . '/tw-events-selection-' . getmypid() . '.mbox';
        if (is_file($this->mbox)) {
            unlink($this->mbox);
        }

        $this->configurationToUseInTestInstance = [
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
        file_put_contents($sites . '/settings.yaml', <<<'YAML'
            twEvents:
              calls:
                editors: editors@example.org
            YAML);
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
     * In an open call, the editors select and turn down at any time; the person who submitted a selected proposal
     * confirms until the end of the day of the deadline, in the language of the submission, and a proposal without
     * an answer expires
     *
     * @return void
     *
     * @throws CipherException If a person cannot be encrypted
     * @throws ContainerExceptionInterface If a service is missing
     * @throws DBALException If the proposals cannot be read or written
     * @throws SodiumException If a key cannot be derived
     */
    public function testEditorsSelectAndPeopleAnswer(): void
    {
        $selection = $this->get(Selection::class);
        $now = new DateTimeImmutable('2098-03-01 12:00:00');
        $call = $this->call(2);
        $forms = $this->submit($call, 1, 'Forms', 1);
        $captions = $this->submit($call, 2, 'Captions');
        $contrast = $this->submit($call, 3, 'Contrast');
        self::assertTrue($selection->isDeciding($call, $now));
        self::assertFalse($selection->skip($call, $forms, $now), 'Only anonymous calls pass over');

        self::assertTrue($selection->select($call, $forms, $now));
        self::assertFalse($selection->select($call, $forms, $now), 'Nothing is decided twice');
        $selected = $this->stored($forms);
        self::assertSame(ProposalStatus::Selected, $selected->status);
        $until = $selected->respondUntil?->setTimezone(new DateTimeZone('Europe/Berlin'));
        self::assertSame('23:59:59', $until?->format('H:i:s'));
        self::assertGreaterThan($now, $until);
        $mails = $this->mails();
        self::assertCount(1, $mails);
        self::assertStringContainsString('To: Ada Lovelace <ada@example.org>', $mails[0]);
        self::assertStringContainsString('>Ausgewählt: Forms<', $mails[0]);
        self::assertStringContainsString('http://localhost/de/event/summit/call-for-workshops', $mails[0]);

        self::assertTrue($selection->reject($call, $captions, $now));
        self::assertSame(ProposalStatus::Rejected, $this->stored($captions)->status);
        self::assertStringContainsString('Unfortunately, we cannot accept it.', $this->mails()[1] ?? '');

        $grace = $this->own(2, $call);
        self::assertFalse($selection->answer($call, $grace, true, $now), 'Only a selected proposal is answered');
        self::assertFalse($selection->canClose($call, $now), 'A deadline runs');
        self::assertTrue($selection->answer($call, $this->own(1, $call), true, $now));
        self::assertSame(ProposalStatus::Confirmed, $this->stored($forms)->status);
        $mails = $this->mails();
        self::assertCount(4, $mails);
        self::assertStringContainsString('>Zugesagt: Forms<', $mails[2]);
        self::assertStringContainsString('To: editors@example.org', $mails[3]);
        self::assertStringContainsString('Ada Lovelace hat einen Beitragsvorschlag', $mails[3]);

        self::assertTrue($selection->select($call, $contrast, $now));
        self::assertSame(0, $selection->expire($now), 'The deadline runs');
        $later = $now->modify('+31 days');
        self::assertFalse($selection->answer($call, $this->own(3, $call), true, $later), 'Too late to answer');
        self::assertSame(1, $selection->expire($later));
        self::assertSame(ProposalStatus::Expired, $this->stored($contrast)->status);
        $mails = $this->mails();
        self::assertCount(7, $mails);
        self::assertStringContainsString('Subject: Too late: Contrast', $mails[5]);
        self::assertStringContainsString('Subject: Deadline passed: Contrast', $mails[6]);
    }

    /**
     * A confirmed proposal becomes a hidden session of its event with all its people as speakers, the person who
     * submitted it first; it is taken over only once
     *
     * @return void
     *
     * @throws CipherException If a person cannot be encrypted
     * @throws ContainerExceptionInterface If a service is missing
     * @throws DBALException If the proposals or the session cannot be read or written
     * @throws SodiumException If a key cannot be derived
     */
    public function testConfirmedProposalsBecomeHiddenSessions(): void
    {
        $selection = $this->get(Selection::class);
        $now = new DateTimeImmutable('2098-03-01 12:00:00');
        $call = $this->call(2);
        $forms = $this->submit($call, 1, 'Forms for everyone');
        $this->get(Proposals::class)->join($call, $forms->uid, 3, $now);
        $declined = $this->submit($call, 2, 'Captions');
        self::assertTrue($selection->select($call, $forms, $now));
        self::assertTrue($selection->select($call, $declined, $now));
        self::assertTrue($selection->answer($call, $this->own(2, $call), false, $now));
        self::assertTrue($selection->answer($call, $this->own(1, $call), true, $now));

        $takeover = $this->get(Takeover::class);
        $uid = $takeover->existing($forms->uid);
        self::assertGreaterThan(0, $uid);
        self::assertSame(0, $takeover->existing($declined->uid), 'Only a confirmed proposal is taken over');
        self::assertSame($uid, $takeover->session($call, $this->stored($forms), $now), 'Nothing is taken over twice');
        $pool = $this->get(ConnectionPool::class);
        $query = $pool->getQueryBuilderForTable('tx_twevents_session');
        $query->getRestrictions()->removeAll();
        $session = $query->select('*')->from('tx_twevents_session')
            ->where($query->expr()->eq('uid', $query->createNamedParameter($uid, Connection::PARAM_INT)))
            ->executeQuery()
            ->fetchAssociative();
        self::assertIsArray($session);
        $expected = [1, 1, 'Forms for everyone', 'forms-for-everyone', 'workshop', 180, 'offline', 2];
        $columns = ['event', 'hidden', 'title', 'slug', 'type', 'duration', 'attendance_mode', 'speakers'];
        $actual = array_map(static fn(string $column): mixed => $session[$column] ?? null, $columns);
        $actual = array_map(static fn(mixed $value): mixed => is_numeric($value) ? (int) $value : $value, $actual);
        self::assertSame($expected, $actual);
        self::assertNull($session['start'] ?? null);
        $speakers = $pool->getConnectionForTable('tx_twevents_session_speaker_mm')
            ->select(['uid_foreign'], 'tx_twevents_session_speaker_mm', ['uid_local' => $uid], [], ['sorting' => 'ASC'])
            ->fetchFirstColumn();
        $speakers = array_map(static fn(mixed $speaker): int => is_numeric($speaker) ? (int) $speaker : 0, $speakers);
        self::assertSame([1, 3], $speakers);
    }

    /**
     * The selection closes once the call is closed and no deadline runs; then every proposal that is still submitted
     * is not selected, and nothing is decided anymore
     *
     * @return void
     *
     * @throws CipherException If a person cannot be encrypted
     * @throws ContainerExceptionInterface If a service is missing
     * @throws DBALException If the proposals cannot be read or written
     * @throws SodiumException If a key cannot be derived
     */
    public function testClosingTheSelectionTellsAllOthers(): void
    {
        $selection = $this->get(Selection::class);
        $now = new DateTimeImmutable('2098-03-01 12:00:00');
        $call = $this->call(2);
        $forms = $this->submit($call, 1, 'Forms');
        $captions = $this->submit($call, 2, 'Captions');
        $open = new DateTimeImmutable('2098-01-15 12:00:00');
        self::assertFalse($selection->canClose($call, $open), 'The call is open');
        self::assertTrue($selection->select($call, $forms, $now));
        self::assertNull($selection->close($call, $now), 'A deadline runs');
        self::assertTrue($selection->answer($call, $this->own(1, $call), false, $now));
        self::assertSame(ProposalStatus::Declined, $this->stored($forms)->status);

        self::assertSame(1, $selection->close($call, $now));
        self::assertSame(ProposalStatus::Unselected, $this->stored($captions)->status);
        $call = $this->call(2);
        self::assertFalse($selection->isDeciding($call, $now));
        self::assertNull($selection->close($call, $now));
        self::assertFalse($selection->select($call, $this->stored($captions), $now));
        $mails = $this->mails();
        self::assertStringContainsString('Subject: Declined: Forms', $mails[1] ?? '');
        self::assertStringContainsString('Subject: Your proposal: Captions', $mails[3] ?? '');
        self::assertStringContainsString('the selection for the Call for Workshops', $mails[3] ?? '');
    }

    /**
     * In an anonymous call, the editors decide once the jury is closed; they pass over proposals without a mail and
     * turn none down
     *
     * @return void
     *
     * @throws CipherException If a person cannot be encrypted
     * @throws ContainerExceptionInterface If a service is missing
     * @throws DBALException If the proposals cannot be read or written
     * @throws SodiumException If a key cannot be derived
     */
    public function testAnonymousCallsWaitForTheJury(): void
    {
        $selection = $this->get(Selection::class);
        $call = $this->call(1);
        $forms = $this->submit($call, 1, 'Forms');
        $now = new DateTimeImmutable('2099-02-01 12:00:00');
        self::assertFalse($selection->isDeciding($call, $now));
        self::assertFalse($selection->select($call, $forms, $now));

        $this->get(ConnectionPool::class)->getConnectionForTable('tx_twevents_call')
            ->update('tx_twevents_call', ['decided' => $now->getTimestamp()], ['uid' => 1]);
        $call = $this->call(1);
        self::assertTrue($selection->isDeciding($call, $now));
        self::assertFalse($selection->reject($call, $forms, $now), 'Anonymous calls pass over instead');
        self::assertTrue($selection->skip($call, $forms, $now));
        self::assertSame(ProposalStatus::Skipped, $this->stored($forms)->status);
        self::assertSame([], $this->mails());
        self::assertSame(0, $selection->close($call, $now), 'A proposal passed over is not told again');
    }

    /**
     * A call
     *
     * @param integer $uid Uid of the call
     *
     * @return Call
     *
     * @throws ContainerExceptionInterface If a service is missing
     * @throws DBALException If the call cannot be read
     */
    private function call(int $uid): Call
    {
        $call = $this->get(Calls::class)->find($uid);
        self::assertInstanceOf(Call::class, $call);

        return $call;
    }

    /**
     * Submit a proposal
     *
     * @param Call    $call     Call
     * @param integer $person   Uid of the person
     * @param string  $title    Title
     * @param integer $language Language of the site
     *
     * @return Proposal
     *
     * @throws CipherException If the person cannot be encrypted
     * @throws ContainerExceptionInterface If a service is missing
     * @throws DBALException If it cannot be written
     * @throws SodiumException If a key cannot be derived
     */
    private function submit(Call $call, int $person, string $title, int $language = 0): Proposal
    {
        $data = new ProposalData($title, '', '', 180);
        $uid = $this->get(Proposals::class)
            ->submit($call, $person, $data, new DateTimeImmutable('2020-06-01 12:00:00'), $language);

        return $this->stored($uid);
    }

    /**
     * A proposal as it is stored now
     *
     * @param Proposal|integer $proposal Proposal or its uid
     *
     * @return Proposal
     *
     * @throws ContainerExceptionInterface If a service is missing
     * @throws DBALException If it cannot be read
     */
    private function stored(Proposal|int $proposal): Proposal
    {
        $stored = $this->get(Proposals::class)->get($proposal instanceof Proposal ? $proposal->uid : $proposal);
        self::assertInstanceOf(Proposal::class, $stored);

        return $stored;
    }

    /**
     * The only own proposal of a person in a call, as the person sees it
     *
     * @param integer $person Uid of the person
     * @param Call    $call   Call
     *
     * @return Proposal
     *
     * @throws ContainerExceptionInterface If a service is missing
     * @throws DBALException If it cannot be read
     */
    private function own(int $person, Call $call): Proposal
    {
        $own = $this->get(Proposals::class)->ofPerson($person, $call->uid);
        self::assertCount(1, $own);

        return $own[0];
    }

    /**
     * The mails sent so far, decoded
     *
     * @return list<string>
     */
    private function mails(): array
    {
        $mbox = is_file($this->mbox) ? (string) file_get_contents($this->mbox) : '';
        $mails = [];
        foreach ((array) preg_split('/^(?=To: )/m', $mbox) as $part) {
            if (!\is_string($part) || trim($part) === '') {
                continue;
            }

            $mails[] = quoted_printable_decode($part);
        }

        return $mails;
    }
}
