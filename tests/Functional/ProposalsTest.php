<?php

/**
 * Tests of proposals for sessions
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
use SodiumException;
use Tollwerk\TwEvents\Backend\ProposalRows;
use Tollwerk\TwEvents\Call\Call;
use Tollwerk\TwEvents\Call\Calls;
use Tollwerk\TwEvents\Call\Proposal;
use Tollwerk\TwEvents\Call\ProposalData;
use Tollwerk\TwEvents\Call\ProposalRole;
use Tollwerk\TwEvents\Call\Proposals;
use Tollwerk\TwEvents\Call\ProposalStatus;
use Tollwerk\TwEvents\Domain\CallKind;
use TYPO3\CMS\Core\Crypto\Cipher\CipherException;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * Every call stores its proposals alike; an anonymous call hides their people
 *
 * The Summit 2099 has an anonymous Call for Presentations and an open Call for Workshops with remote participation,
 * both until 2099; the Meetup has an open Call for Presentations without a period.
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwEvents
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-events
 */
final class ProposalsTest extends FunctionalTestCase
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
     * Set up the events and their calls
     *
     * @return void
     */
    #[Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/Fixtures/Proposals.csv');
    }

    /**
     * Calls take their settings from their templates and are found under their event by their segment
     *
     * @return void
     *
     * @throws ContainerExceptionInterface If the calls are not available
     * @throws DBALException If the calls cannot be read
     */
    public function testCallsTakeTheirSettingsFromTheirTemplates(): void
    {
        $calls = $this->get(Calls::class);
        $workshops = $calls->bySlug(1, 'call-for-workshops');
        self::assertInstanceOf(Call::class, $workshops);
        self::assertSame(CallKind::Workshop, $workshops->kind);
        self::assertSame([180, 360], $workshops->durations);
        self::assertTrue($workshops->asksForRemote());
        self::assertSame(2, $workshops->pid);

        $presentations = $calls->bySlug(1, 'call-for-presentations');
        self::assertInstanceOf(Call::class, $presentations);
        self::assertTrue($presentations->isAnonymous());
        self::assertSame([], $presentations->durations);
        self::assertSame(1, $presentations->jury);

        $meetup = $calls->bySlug(2, 'call-for-presentations');
        self::assertInstanceOf(Call::class, $meetup);
        self::assertSame(3, $meetup->uid);
        self::assertFalse($meetup->asksForRemote());
        self::assertNotInstanceOf(DateTimeImmutable::class, $meetup->start);
        self::assertNull($calls->bySlug(2, 'call-for-workshops'));
    }

    /**
     * A call is open while it is active, during its period if it has one, and before its event starts
     *
     * @return void
     *
     * @throws ContainerExceptionInterface If the calls are not available
     * @throws DBALException If the calls cannot be read or written
     */
    public function testCallsAreOpenWhileActiveAndBeforeTheirEvent(): void
    {
        $calls = $this->get(Calls::class);
        $now = new DateTimeImmutable('2026-12-01 12:00:00');
        $meetup = $calls->find(3);
        self::assertInstanceOf(Call::class, $meetup);
        self::assertTrue($meetup->isOpen($now));
        self::assertFalse($meetup->isOpen(new DateTimeImmutable('2099-03-17 17:30:00 UTC')));
        self::assertTrue($meetup->isOpen(new DateTimeImmutable('2099-03-17 17:29:00 UTC')));

        $presentations = $calls->find(1);
        self::assertInstanceOf(Call::class, $presentations);
        self::assertFalse($presentations->isOpen(new DateTimeImmutable('2019-12-31 12:00:00')));
        self::assertTrue($presentations->isOpen($now));
        self::assertFalse($presentations->isOpen(new DateTimeImmutable('2099-01-02 12:00:00')));

        $this->get(ConnectionPool::class)->getConnectionForTable('tx_twevents_call')
            ->update('tx_twevents_call', ['active' => 0], ['uid' => 3]);
        self::assertFalse($calls->find(3)?->isOpen($now) ?? true);
    }

    /**
     * An anonymous call stores the person of a proposal encrypted, an open call in the clear
     *
     * @return void
     *
     * @throws CipherException If the person cannot be encrypted
     * @throws ContainerExceptionInterface If the services are not available
     * @throws DBALException If the proposals cannot be written
     * @throws SodiumException If the person cannot be encrypted
     */
    public function testAnonymousCallsHideThePeopleOfTheirProposals(): void
    {
        $calls = $this->get(Calls::class);
        $proposals = $this->get(Proposals::class);
        $now = new DateTimeImmutable('2026-12-01 12:00:00');
        $presentations = $calls->find(1);
        $workshops = $calls->find(2);
        self::assertInstanceOf(Call::class, $presentations);
        self::assertInstanceOf(Call::class, $workshops);

        $talk = $proposals->submit($presentations, 42, new ProposalData('Talk', 'Short', '<p>Long</p>'), $now);
        $workshop = $proposals->submit(
            $workshops,
            42,
            new ProposalData('Workshop', 'Short', '<p>Long</p>', 360, ProposalData::MIXED, 'Note', true, true),
            $now,
        );

        self::assertSame(0, $this->person($talk)['person']);
        self::assertNotSame('', $this->person($talk)['identity']);
        self::assertStringNotContainsString('42', $this->person($talk)['identity']);
        self::assertSame(42, $this->person($workshop)['person']);
        self::assertSame('', $this->person($workshop)['identity']);

        self::assertSame(2, $this->column($workshop, 'pid'));
        self::assertSame(1, $this->column($workshop, 'event'));
        self::assertSame('workshop', $this->column($workshop, 'kind'));
        self::assertSame('mixed', $this->column($workshop, 'attendance_mode'));
        self::assertSame(360, $this->column($workshop, 'duration'));
        self::assertSame($now->getTimestamp(), $this->column($workshop, 'consented_at'));
    }

    /**
     * People find their own proposals in every call, others do not, and a copied identity does not count
     *
     * @return void
     *
     * @throws CipherException If the person cannot be encrypted
     * @throws ContainerExceptionInterface If the services are not available
     * @throws DBALException If the proposals cannot be read or written
     * @throws SodiumException If the person cannot be encrypted
     */
    public function testPeopleFindTheirOwnProposals(): void
    {
        $calls = $this->get(Calls::class);
        $proposals = $this->get(Proposals::class);
        $now = new DateTimeImmutable('2026-12-01 12:00:00');
        $presentations = $calls->find(1);
        $meetup = $calls->find(3);
        self::assertInstanceOf(Call::class, $presentations);
        self::assertInstanceOf(Call::class, $meetup);

        $first = $proposals->submit($presentations, 42, new ProposalData('First', '', ''), $now);
        $second = $proposals->submit($meetup, 42, new ProposalData('Second', '', '', 30), $now->modify('+1 minute'));
        $other = $proposals->submit($presentations, 43, new ProposalData('Other', '', ''), $now);

        $ofPerson = static fn(?int $call = null): array => array_map(
            static fn(Proposal $proposal): int => $proposal->uid,
            $proposals->ofPerson(42, $call),
        );
        self::assertSame([$second, $first], $ofPerson());
        self::assertSame([$first], $ofPerson(1));
        self::assertNull($proposals->find($other, 42));
        self::assertSame(30, $proposals->find($second, 42)?->data->duration);

        // Someone who copies the identity of a proposal to their own does not take it over
        $people = $this->get(ConnectionPool::class)->getConnectionForTable('tx_twevents_proposal_person');
        $copy = $this->person($first);
        $people->update(
            'tx_twevents_proposal_person',
            ['identity' => $copy['identity'], 'lookup' => $copy['lookup']],
            ['proposal' => $other],
        );
        self::assertNull($proposals->find($other, 42));
    }

    /**
     * People change and withdraw their proposals until the editors decide; anonymous ones only while the call is open
     *
     * @return void
     *
     * @throws CipherException If the person cannot be encrypted
     * @throws ContainerExceptionInterface If the services are not available
     * @throws DBALException If the proposals cannot be read or written
     * @throws SodiumException If the person cannot be encrypted
     */
    public function testPeopleChangeAndWithdrawTheirProposals(): void
    {
        $calls = $this->get(Calls::class);
        $proposals = $this->get(Proposals::class);
        $now = new DateTimeImmutable('2026-12-01 12:00:00');
        $presentations = $calls->find(1);
        $meetup = $calls->find(3);
        self::assertInstanceOf(Call::class, $presentations);
        self::assertInstanceOf(Call::class, $meetup);

        $uid = $proposals->submit($presentations, 42, new ProposalData('Talk', '', ''), $now);
        $proposal = $proposals->find($uid, 42);
        self::assertNotNull($proposal);
        self::assertTrue($proposal->isEditable($presentations, $now));
        self::assertFalse($proposal->isEditable($presentations, new DateTimeImmutable('2099-01-02 12:00:00')));

        $proposals->change($presentations, $proposal, new ProposalData('Better talk', 'Short', '<p>Long</p>'), $now);
        $proposal = $proposals->find($uid, 42);
        self::assertSame('Better talk', $proposal?->data->title);

        $proposals->withdraw($presentations, $proposal, $now);
        $proposal = $proposals->find($uid, 42);
        self::assertSame(ProposalStatus::Withdrawn, $proposal?->status);
        self::assertFalse($proposal->isEditable($presentations, $now));
        self::assertFalse($proposal->isWithdrawable());

        // A withdrawn proposal does not change any more
        $proposals->change($presentations, $proposal, new ProposalData('Changed', '', ''), $now);
        self::assertSame('Better talk', $proposals->find($uid, 42)?->data->title);

        // In an open call, the person changes a proposal after the call until the editors decide
        $uid = $proposals->submit($meetup, 42, new ProposalData('Meetup talk', '', '', 20), $now);
        $open = $proposals->find($uid, 42);
        self::assertNotNull($open);
        self::assertTrue($open->isEditable($meetup, new DateTimeImmutable('2099-12-01 12:00:00')));
    }

    /**
     * Further speakers join a proposal, hidden in an anonymous call, find it among their own, change nothing and may
     * step back
     *
     * @return void
     *
     * @throws CipherException If the person cannot be encrypted
     * @throws ContainerExceptionInterface If the services are not available
     * @throws DBALException If the proposals cannot be read or written
     * @throws SodiumException If the person cannot be encrypted
     */
    public function testFurtherSpeakersJoinProposals(): void
    {
        $calls = $this->get(Calls::class);
        $proposals = $this->get(Proposals::class);
        $now = new DateTimeImmutable('2026-12-01 12:00:00');
        $presentations = $calls->find(1);
        self::assertInstanceOf(Call::class, $presentations);
        $uid = $proposals->submit($presentations, 42, new ProposalData('Talk', '', ''), $now);
        $proposals->join($presentations, $uid, 43, $now);

        self::assertSame([43], $proposals->speakers($uid));
        $stored = $this->getConnectionPool()->getConnectionForTable('tx_twevents_proposal_person')
            ->select(['person', 'role'], 'tx_twevents_proposal_person', ['proposal' => $uid, 'role' => 'speaker'])
            ->fetchAssociative();
        self::assertSame(0, $stored['person'] ?? null);

        $joined = $proposals->find($uid, 43);
        self::assertSame(ProposalRole::Speaker, $joined?->role);
        self::assertFalse($joined->isEditable($presentations, $now));
        self::assertFalse($joined->isWithdrawable());
        self::assertTrue($joined->canStepBack());
        self::assertSame(ProposalRole::Submitter, $proposals->find($uid, 42)?->role);
        self::assertNull($proposals->get($uid)?->role);

        self::assertFalse($proposals->leave($uid, 42));
        self::assertTrue($proposals->leave($uid, 43));
        self::assertSame([], $proposals->speakers($uid));
        self::assertNull($proposals->find($uid, 43));
        self::assertNotNull($proposals->find($uid, 42));
    }

    /**
     * An anonymous call stores only the day of its proposals and their people, so that no time links them to a
     * person; an open call stores the time
     *
     * @return void
     *
     * @throws CipherException If the person cannot be encrypted
     * @throws ContainerExceptionInterface If a service is missing
     * @throws DBALException If the proposals cannot be read or written
     * @throws SodiumException If the person cannot be encrypted
     */
    public function testAnonymousCallsStoreOnlyTheDay(): void
    {
        $calls = $this->get(Calls::class);
        $proposals = $this->get(Proposals::class);
        $presentations = $calls->find(1);
        $meetup = $calls->find(3);
        self::assertInstanceOf(Call::class, $presentations);
        self::assertInstanceOf(Call::class, $meetup);
        $now = new DateTimeImmutable('2026-12-01 09:41:17', new DateTimeZone('UTC'));
        $noon = new DateTimeImmutable('2026-12-01 12:00:00', new DateTimeZone('UTC'))->getTimestamp();
        $anonymous = $proposals->submit($presentations, 42, new ProposalData('Talk', '', ''), $now);
        $proposals->join($presentations, $anonymous, 43, $now);
        $open = $proposals->submit($meetup, 42, new ProposalData('Meetup talk', '', '', 20), $now);
        foreach (['crdate', 'tstamp', 'consented_at'] as $column) {
            self::assertSame($noon, $this->int($this->column($anonymous, $column)), $column);
            self::assertSame($now->getTimestamp(), $this->int($this->column($open, $column)), $column);
        }

        $people = $this->get(ConnectionPool::class)->getConnectionForTable('tx_twevents_proposal_person')
            ->select(['crdate'], 'tx_twevents_proposal_person', ['proposal' => $anonymous])
            ->fetchFirstColumn();
        self::assertSame([$noon, $noon], array_map($this->int(...), $people));

        $later = new DateTimeImmutable('2026-12-02 18:05:00', new DateTimeZone('UTC'));
        $proposal = $proposals->find($anonymous, 42);
        self::assertNotNull($proposal);
        $proposals->change($presentations, $proposal, new ProposalData('Better talk', '', ''), $later);
        self::assertSame($noon + 86400, $this->int($this->column($anonymous, 'tstamp')));
    }

    /**
     * The backend lists the proposals in a folder by call, the newest event first, and names people only in open
     * calls, at the time of the event
     *
     * @return void
     *
     * @throws CipherException If the person cannot be encrypted
     * @throws ContainerExceptionInterface If the services are not available
     * @throws DBALException If the proposals cannot be read or written
     * @throws SodiumException If the person cannot be encrypted
     */
    public function testTheBackendListsProposalsByCall(): void
    {
        $calls = $this->get(Calls::class);
        $proposals = $this->get(Proposals::class);
        $now = new DateTimeImmutable('2026-12-01 12:00:00', new DateTimeZone('UTC'));
        $presentations = $calls->find(1);
        $workshops = $calls->find(2);
        $meetup = $calls->find(3);
        self::assertInstanceOf(Call::class, $presentations);
        self::assertInstanceOf(Call::class, $workshops);
        self::assertInstanceOf(Call::class, $meetup);
        $proposals->submit($meetup, 43, new ProposalData('Meetup talk', '', '', 20), $now);
        $talkUid = $proposals->submit($presentations, 42, new ProposalData('Talk', '', ''), $now);
        $workshopUid = $proposals->submit($workshops, 42, new ProposalData('Workshop', '', '', 360), $now);
        $proposals->join($presentations, $talkUid, 45, $now);
        $proposals->join($workshops, $workshopUid, 44, $now);
        $proposals->join($workshops, $workshopUid, 46, $now);

        $rows = $this->get(ProposalRows::class)->onPage(2);
        self::assertSame([1, 2, 3], array_column($rows, 'call'));
        self::assertSame(['Summit', 'Summit', 'Meetup'], array_column($rows, 'event'));
        $summit = $rows[0] ?? null;
        $workshop = $rows[1]['proposals'][0] ?? null;
        self::assertSame([], $rows[0]['proposals'][0]['speakers'] ?? null);
        self::assertSame(['Alan Turing', 'Edsger Dijkstra'], array_column($workshop['speakers'] ?? [], 'name'));
        $meetup = $rows[2] ?? null;
        self::assertTrue($summit['anonymous'] ?? null);
        self::assertSame(0, $summit['proposals'][0]['person'] ?? null);
        self::assertSame('', $summit['proposals'][0]['name'] ?? null);
        self::assertSame('Ada Lovelace', $workshop['name'] ?? null);
        self::assertSame(360, $workshop['duration'] ?? null);
        self::assertSame('Grace Hopper', $meetup['proposals'][0]['name'] ?? null);
        self::assertSame('Call for Presentations (Meetup)', $meetup['template'] ?? null);
        $submitted = $meetup['proposals'][0]['submitted'] ?? null;
        self::assertSame('2026-12-01 13:00', $submitted?->format('Y-m-d H:i'));
        self::assertSame([], $this->get(ProposalRows::class)->onPage(1));
    }

    /**
     * The person of a proposal as stored
     *
     * @param integer $proposal Uid of the proposal
     *
     * @return array{person: integer, identity: string, lookup: string}
     *
     * @throws ContainerExceptionInterface If the database is not available
     * @throws DBALException If it cannot be read
     */
    private function person(int $proposal): array
    {
        $row = $this->get(ConnectionPool::class)->getConnectionForTable('tx_twevents_proposal_person')
            ->select(['person', 'identity', 'lookup'], 'tx_twevents_proposal_person', ['proposal' => $proposal])
            ->fetchAssociative();
        self::assertIsArray($row);
        self::assertIsNumeric($row['person'] ?? null);
        self::assertIsString($row['identity'] ?? null);
        self::assertIsString($row['lookup'] ?? null);

        return ['person' => (int) $row['person'], 'identity' => $row['identity'], 'lookup' => $row['lookup']];
    }

    /**
     * A column of a proposal as stored
     *
     * @param integer $proposal Uid of the proposal
     * @param string  $column   Column
     *
     * @return mixed Value of the column
     *
     * @throws ContainerExceptionInterface If the database is not available
     * @throws DBALException If it cannot be read
     */
    private function column(int $proposal, string $column): mixed
    {
        return $this->get(ConnectionPool::class)->getConnectionForTable('tx_twevents_proposal')
            ->select([$column], 'tx_twevents_proposal', ['uid' => $proposal])
            ->fetchOne();
    }

    /**
     * A stored number
     *
     * @param mixed $value Value
     *
     * @return integer
     */
    private function int(mixed $value): int
    {
        return is_numeric($value) ? (int) $value : -1;
    }
}
