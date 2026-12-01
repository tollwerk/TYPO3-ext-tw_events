<?php

/**
 * Reveal the people of an anonymous call on the command line
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwEvents
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-events
 */

declare(strict_types=1);

namespace Tollwerk\TwEvents\Command;

use Doctrine\DBAL\Exception as DBALException;
use Override;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Exception\InvalidArgumentException;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Tollwerk\TwEvents\Call\Call;
use Tollwerk\TwEvents\Call\Calls;
use Tollwerk\TwEvents\Call\Proposals;
use Tollwerk\TwEvents\Domain\LocalTime;

/**
 * Reveal the people of an anonymous call on the command line
 *
 * The jury reveals a call when it is done; this command is for an emergency, such as when the jury cannot finish.
 * It refuses a call that is open, because people could still submit, and a call that is not anonymous or revealed
 * already.
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwEvents
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-events
 */
#[AsCommand(name: 'twevents:call:reveal', description: 'Reveal who submitted the proposals of an anonymous call')]
final class RevealCommand extends Command
{
    /**
     * Constructor
     *
     * @param Calls     $calls     Calls
     * @param Proposals $proposals Proposals
     */
    public function __construct(private readonly Calls $calls, private readonly Proposals $proposals)
    {
        parent::__construct();
    }

    /**
     * Arguments of the command
     *
     * @return void
     *
     * @throws InvalidArgumentException If the argument is invalid
     */
    #[Override]
    protected function configure(): void
    {
        $this->addArgument('call', InputArgument::REQUIRED, 'Uid of the call');
    }

    /**
     * Reveal the call
     *
     * @param InputInterface  $input  Input
     * @param OutputInterface $output Output
     *
     * @return integer Exit code
     *
     * @throws DBALException If the call or its proposals cannot be read or written
     * @throws InvalidArgumentException If the argument is missing
     */
    #[Override]
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $uid = $input->getArgument('call');
        $call = is_numeric($uid) ? $this->calls->find((int) $uid) : null;
        $now = LocalTime::now();
        $refusal = match (true) {
            !$call instanceof Call => 'There is no such call.',
            !$call->isAnonymous() => 'The call is not anonymous.',
            !$call->conceals() => 'The call is revealed already.',
            $call->isOpen($now) => 'The call is still open.',
            default => '',
        };
        if ($refusal !== '' || !$call instanceof Call) {
            $io->error($refusal);

            return Command::FAILURE;
        }

        $result = $this->proposals->reveal($call, $now);
        if ($result['lost'] > 0) {
            $io->warning(\sprintf('%d people could not be decrypted, perhaps the key changed.', $result['lost']));
        }

        $io->success(\sprintf('Revealed %d people of the call %d.', $result['revealed'], $call->uid));

        return Command::SUCCESS;
    }
}
