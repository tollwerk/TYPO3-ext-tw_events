<?php

/**
 * Let the selected proposals whose deadline passed expire, on the command line or in the scheduler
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
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Tollwerk\TwEvents\Call\Selection;
use Tollwerk\TwEvents\Domain\LocalTime;

/**
 * Let the selected proposals whose deadline passed expire, on the command line or in the scheduler
 *
 * The people of each such proposal hear that it is too late, and the editors that they can select the next one. The
 * scheduler runs the command often enough, such as every hour, so that nobody waits long for the next step.
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwEvents
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-events
 */
#[AsCommand(
    name: 'twevents:proposals:expire',
    description: 'Let the selected proposals whose deadline passed expire, and tell their people and the editors',
)]
final class ExpireCommand extends Command
{
    /**
     * Constructor
     *
     * @param Selection $selection Selection of the proposals
     */
    public function __construct(private readonly Selection $selection)
    {
        parent::__construct();
    }

    /**
     * Let the proposals expire
     *
     * @param InputInterface  $input  Input
     * @param OutputInterface $output Output
     *
     * @return integer Exit code
     *
     * @throws DBALException If the proposals cannot be read or written
     */
    #[Override]
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $expired = $this->selection->expire(LocalTime::now());
        new SymfonyStyle($input, $output)->success(\sprintf('%d proposals expired.', $expired));

        return Command::SUCCESS;
    }
}
