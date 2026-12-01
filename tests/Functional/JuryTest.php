<?php

/**
 * The jury of an anonymous call rates, meets and decides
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
use RuntimeException;
use SodiumException;
use Tollwerk\TwEvents\Call\Call;
use Tollwerk\TwEvents\Call\Calls;
use Tollwerk\TwEvents\Call\Jury;
use Tollwerk\TwEvents\Call\JuryMeeting;
use Tollwerk\TwEvents\Call\JuryPhase;
use Tollwerk\TwEvents\Call\Proposal;
use Tollwerk\TwEvents\Call\ProposalData;
use Tollwerk\TwEvents\Call\Proposals;
use Tollwerk\TwEvents\Call\Rating;
use TYPO3\CMS\Core\Crypto\Cipher\CipherException;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * The jury of an anonymous call rates, meets and decides
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwEvents
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-events
 */
final class JuryTest extends FunctionalTestCase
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
     * Time of the test
     *
     * @var DateTimeImmutable
     */
    private DateTimeImmutable $now;

    /**
     * Import the calls and the people
     *
     * @return void
     */
    #[Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/Fixtures/Proposals.csv');
        $this->now = new DateTimeImmutable('2026-12-01 12:00:00');
    }

    /**
     * The jury rates only once the call is closed, and each member sees only their own ratings until they finish;
     * then the ratings and notes of all
     *
     * @return void
     *
     * @throws CipherException If a person cannot be encrypted
     * @throws ContainerExceptionInterface If a service is missing
     * @throws DBALException If the jury cannot be read or written
     * @throws InvalidArgumentException If the group of the jury cannot be searched for
     * @throws RuntimeException If the database cannot search the lists of groups
     * @throws SodiumException If a key cannot be derived
     */
    public function testMembersRateOnTheirOwnUntilTheyFinish(): void
    {
        $jury = $this->get(Jury::class);
        $proposals = $this->get(Proposals::class);
        $call = $this->call();
        self::assertSame(JuryPhase::Waiting, $call->juryPhase($this->now));
        $early = $proposals->submit($call, 42, new ProposalData('Early', '', ''), $this->now);
        self::assertFalse($this->rate($call, $early, 44, new Rating(8, 2, 3)), 'The jury waits for the end');

        [$call, $forms] = $this->rated();
        self::assertSame([44, 45, 46], $jury->members($call));
        self::assertTrue($jury->isMember($call, [1]));
        self::assertTrue($jury->isLead($call, [1, 2]));
        self::assertFalse($jury->isLead($call, [1]));
        self::assertFalse($this->rate($call, $forms, 44, new Rating(11, 2, 3)));
        self::assertSame(8, $jury->rating($forms, 44)?->rating);
        $own = $jury->ranking($call, 45, false, $this->now);
        self::assertSame(['Contrast', 'Captions', 'Forms', 'Early'], $this->titles($own));
        self::assertSame(1, $own[0]['count'] ?? null);

        $meeting = $this->get(JuryMeeting::class);
        self::assertFalse($meeting->finish($call, 42, $this->now), 'Only members finish');
        self::assertTrue($meeting->finish($call, 44, $this->now));
        self::assertFalse($this->rate($call, $forms, 44, new Rating(1, 1, 1)), 'A member who finished rates no more');
        $all = $jury->ranking($call, 44, true, $this->now);
        self::assertSame(['Contrast', 'Forms', 'Captions', 'Early'], $this->titles($all));
        $forms = $all[1] ?? null;
        self::assertIsArray($forms);
        $values = [$forms['mean'], $forms['x'], $forms['y'], $forms['highest'], $forms['lowest'], $forms['count']];
        self::assertSame([7.0, 3.0, 4.0, 8, 6, 2], $values);
        self::assertSame([['name' => 'Alan Turing', 'note' => 'Strong']], $jury->notes($forms['proposal']));
    }

    /**
     * The meeting begins when the last member finishes, in the order of the means; the lead moves proposals and
     * decides, which fixes the order and reveals the people
     *
     * @return void
     *
     * @throws CipherException If a person cannot be encrypted
     * @throws ContainerExceptionInterface If a service is missing
     * @throws DBALException If the jury cannot be read or written
     * @throws InvalidArgumentException If the group of the jury cannot be searched for
     * @throws RuntimeException If the database cannot search the lists of groups
     * @throws SodiumException If a key cannot be derived
     */
    public function testTheMeetingOrdersAndDecides(): void
    {
        $jury = $this->get(Jury::class);
        $meeting = $this->get(JuryMeeting::class);
        [$call, , $captions, $contrast] = $this->rated();
        self::assertTrue($meeting->finish($call, 44, $this->now));
        self::assertTrue($meeting->finish($call, 45, $this->now));
        self::assertSame(JuryPhase::Rating, $this->call()->juryPhase($this->now));
        self::assertFalse($meeting->move($call, $captions, true, $this->now), 'Nothing moves before the meeting');
        self::assertTrue($meeting->finish($call, 46, $this->now));
        $call = $this->call();
        self::assertSame(JuryPhase::Meeting, $call->juryPhase($this->now));
        self::assertSame(['Contrast', 'Forms', 'Captions'], $this->titles($jury->ranking($call, 0, true, $this->now)));

        self::assertTrue($meeting->move($call, $captions, true, $this->now));
        self::assertFalse($meeting->move($call, $contrast, true, $this->now), 'The first place has nothing above');
        self::assertSame(['Contrast', 'Captions', 'Forms'], $this->titles($jury->ranking($call, 0, true, $this->now)));
        self::assertTrue($meeting->move($call, $contrast, false, $this->now));
        self::assertSame(['Captions', 'Contrast', 'Forms'], $this->titles($jury->ranking($call, 0, true, $this->now)));

        self::assertTrue($meeting->decide($call, $this->now));
        $call = $this->call();
        self::assertSame(JuryPhase::Decided, $call->juryPhase($this->now));
        self::assertFalse($call->conceals(), 'Deciding reveals the people');
        self::assertFalse($meeting->move($call, $captions, true, $this->now));
        self::assertSame(['Captions', 'Contrast', 'Forms'], $this->titles($jury->ranking($call, 0, true, $this->now)));
    }

    /**
     * Three proposals and a withdrawn one in the anonymous call, which is closed now, with ratings of Alan and
     * Katherine
     *
     * @return array{Call, integer, integer, integer} The call, and the uids of "Forms", "Captions" and "Contrast"
     *
     * @throws CipherException If a person cannot be encrypted
     * @throws ContainerExceptionInterface If a service is missing
     * @throws DBALException If the jury cannot be read or written
     * @throws InvalidArgumentException If the group of the jury cannot be searched for
     * @throws RuntimeException If the database cannot search the lists of groups
     * @throws SodiumException If a key cannot be derived
     */
    private function rated(): array
    {
        $proposals = $this->get(Proposals::class);
        $call = $this->call();
        $forms = $proposals->submit($call, 42, new ProposalData('Forms', '', ''), $this->now);
        $captions = $proposals->submit($call, 43, new ProposalData('Captions', '', ''), $this->now);
        $contrast = $proposals->submit($call, 44, new ProposalData('Contrast', '', ''), $this->now);
        $gone = $proposals->submit($call, 42, new ProposalData('Gone', '', ''), $this->now);
        $withdrawn = $proposals->get($gone);
        self::assertInstanceOf(Proposal::class, $withdrawn);
        $proposals->withdraw($call, $withdrawn, $this->now);

        $this->get(ConnectionPool::class)->getConnectionForTable('tx_twevents_call')
            ->update('tx_twevents_call', ['end' => '2026-11-30 23:59:00'], ['uid' => 1]);
        $call = $this->call();
        self::assertSame(JuryPhase::Rating, $call->juryPhase($this->now));
        self::assertTrue($this->rate($call, $forms, 44, new Rating(8, 2, 3, 'Strong')));
        self::assertTrue($this->rate($call, $captions, 44, new Rating(4, 6, 7)));
        self::assertTrue($this->rate($call, $forms, 45, new Rating(6, 4, 5)));
        self::assertTrue($this->rate($call, $captions, 45, new Rating(8, 8, 9)));
        self::assertTrue($this->rate($call, $contrast, 45, new Rating(10, 5, 5)));

        return [$call, $forms, $captions, $contrast];
    }

    /**
     * Rate a proposal as a member
     *
     * @param Call    $call     Call
     * @param integer $proposal Uid of the proposal
     * @param integer $person   Uid of the member
     * @param Rating  $rating   Rating
     *
     * @return boolean Whether the rating was stored
     *
     * @throws ContainerExceptionInterface If a service is missing
     * @throws DBALException If it cannot be read or written
     */
    private function rate(Call $call, int $proposal, int $person, Rating $rating): bool
    {
        $stored = $this->get(Proposals::class)->get($proposal);
        self::assertInstanceOf(Proposal::class, $stored);

        return $this->get(Jury::class)->rate($call, $stored, $person, $rating, $this->now);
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
     * Titles of a ranking
     *
     * @param list<array{proposal: Proposal}> $ranking Ranking
     *
     * @return list<string>
     */
    private function titles(array $ranking): array
    {
        return array_map(static fn(array $entry): string => $entry['proposal']->data->title, $ranking);
    }
}
