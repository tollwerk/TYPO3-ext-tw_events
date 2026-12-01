<?php

/**
 * The people of an anonymous call are revealed once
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
use Override;
use Psr\Container\ContainerExceptionInterface;
use RuntimeException;
use SodiumException;
use Symfony\Component\Console\Tester\CommandTester;
use Tollwerk\TwEvents\Backend\ProposalRows;
use Tollwerk\TwEvents\Call\Call;
use Tollwerk\TwEvents\Call\Calls;
use Tollwerk\TwEvents\Call\ProposalData;
use Tollwerk\TwEvents\Call\Proposals;
use Tollwerk\TwEvents\Command\RevealCommand;
use TYPO3\CMS\Core\Crypto\Cipher\CipherException;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * The people of an anonymous call are revealed once
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwEvents
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-events
 */
final class RevealTest extends FunctionalTestCase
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
     * Import the calls and the people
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
     * The command refuses an open call; afterwards it stores the people in the clear, the backend names them, people
     * who join later are stored in the clear, and a second run refuses
     *
     * @return void
     *
     * @throws CipherException If a person cannot be encrypted
     * @throws ContainerExceptionInterface If a service is missing
     * @throws DBALException If the proposals cannot be read or written
     * @throws SodiumException If a key cannot be derived
     * @throws RuntimeException If the output of the command cannot be read
     */
    public function testTheCommandRevealsAClosedAnonymousCall(): void
    {
        $calls = $this->get(Calls::class);
        $proposals = $this->get(Proposals::class);
        $call = $calls->find(1);
        self::assertInstanceOf(Call::class, $call);
        self::assertTrue($call->conceals());
        $now = new DateTimeImmutable('2026-12-01 12:00:00');
        $uid = $proposals->submit($call, 42, new ProposalData('Forms for everyone', '', ''), $now);
        $proposals->join($call, $uid, 44, $now);
        self::assertSame([0, 0], $this->people($uid));

        $command = new CommandTester($this->get(RevealCommand::class));
        self::assertSame(1, $command->execute(['call' => '1']));
        self::assertStringContainsString('still open', $command->getDisplay());
        self::assertSame(1, $command->execute(['call' => '2']));
        self::assertStringContainsString('not anonymous', $command->getDisplay());

        $this->get(ConnectionPool::class)->getConnectionForTable('tx_twevents_call')
            ->update('tx_twevents_call', ['end' => '2026-11-30 23:59:00'], ['uid' => 1]);
        self::assertSame(0, $command->execute(['call' => '1']));
        self::assertStringContainsString('Revealed 2 people', $command->getDisplay());
        self::assertSame([42, 44], $this->people($uid));
        self::assertNotNull($proposals->find($uid, 42), 'The person who submitted still finds the proposal');
        self::assertNotNull($proposals->find($uid, 44), 'A further speaker still finds it');

        $revealed = $calls->find(1);
        self::assertInstanceOf(Call::class, $revealed);
        self::assertFalse($revealed->conceals());
        self::assertTrue($revealed->isAnonymous());
        $proposals->join($revealed, $uid, 45, $now);
        self::assertSame([42, 44, 45], $this->people($uid));
        $row = $this->get(ProposalRows::class)->onPage(2)[0]['proposals'][0] ?? [];
        self::assertSame('Ada Lovelace', $row['name'] ?? null);
        self::assertSame(['Alan Turing', 'Katherine Johnson'], array_column($row['speakers'] ?? [], 'name'));

        self::assertSame(1, $command->execute(['call' => '1']));
        self::assertStringContainsString('revealed already', $command->getDisplay());
    }

    /**
     * Uids of the people of a proposal as stored, the person who submitted it first
     *
     * @param integer $proposal Uid of the proposal
     *
     * @return list<integer> 0 for an encrypted person
     *
     * @throws ContainerExceptionInterface If the database is not available
     * @throws DBALException If they cannot be read
     */
    private function people(int $proposal): array
    {
        $people = $this->get(ConnectionPool::class)->getConnectionForTable('tx_twevents_proposal_person')
            ->select(['person'], 'tx_twevents_proposal_person', ['proposal' => $proposal], [], ['uid' => 'ASC'])
            ->fetchFirstColumn();

        return array_map(static fn(mixed $person): int => is_numeric($person) ? (int) $person : -1, $people);
    }
}
