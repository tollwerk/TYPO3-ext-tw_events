<?php

/**
 * Tests of copies of events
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

use Doctrine\DBAL\Exception as DBALException;
use Override;
use Psr\Container\ContainerExceptionInterface;
use RuntimeException;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\DataHandling\DataHandler;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * A copy of an event, such as the next edition, leaves the page of its own to the original
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwEvents
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-events
 */
final class EventCopyTest extends FunctionalTestCase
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
     * Set up an editor and Summit 2099 on a page of its own
     *
     * @return void
     *
     * @throws RuntimeException If the editor cannot be set up
     * @throws ContainerExceptionInterface If the language service is not available
     */
    #[Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/Fixtures/Copy.csv');
        $user = $this->setUpBackendUser(1);
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($user);
    }

    /**
     * Forget the editor, whom tests that run after it in the same process would take as theirs
     *
     * @return void
     */
    #[Override]
    protected function tearDown(): void
    {
        unset($GLOBALS['BE_USER'], $GLOBALS['LANG']);
        parent::tearDown();
    }

    /**
     * The copy has no page of its own, the original keeps it
     *
     * @return void
     *
     * @throws ContainerExceptionInterface If a service is missing
     * @throws DBALException If the events cannot be read
     */
    public function testCopyLeavesThePageToTheOriginal(): void
    {
        $dataHandler = $this->get(DataHandler::class);
        $dataHandler->start([], ['tx_twevents_event' => [1 => ['copy' => 1]]]);
        $dataHandler->process_cmdmap();
        $rows = $this->get(ConnectionPool::class)->getConnectionForTable('tx_twevents_event')
            ->select(['uid', 'page'], 'tx_twevents_event', [], [], ['uid' => 'ASC'])->fetchAllAssociative();
        $pages = array_map(
            static fn(array $row): string => implode(':', array_map(strval(...), array_filter($row, is_numeric(...)))),
            $rows,
        );

        self::assertSame(['1:2', '2:0'], $pages);
    }
}
