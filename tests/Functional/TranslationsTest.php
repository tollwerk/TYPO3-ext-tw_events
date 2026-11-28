<?php

/**
 * Tests of translations of events and organisations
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
use Tollwerk\TwEvents\Upgrades\TranslationsFollowDefaultLanguageUpgradeWizard;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\DataHandling\DataHandler;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Schema\Exception\UndefinedSchemaException;
use TYPO3\CMS\Core\Schema\TcaSchemaFactory;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * Translations keep the values that do not depend on the language as in the default language
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwEvents
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-events
 */
final class TranslationsTest extends FunctionalTestCase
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
     * Set up an editor, a site in English and German, and events with a translation that kept old values
     *
     * @return void
     *
     * @throws RuntimeException If the editor or the site cannot be set up
     * @throws ContainerExceptionInterface If the language service is not available
     */
    #[Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/Fixtures/Translations.csv');
        $sites = $this->instancePath . '/typo3conf/sites/events';
        GeneralUtility::mkdir_deep($sites);
        file_put_contents($sites . '/config.yaml', <<<'YAML'
            rootPageId: 1
            base: 'http://localhost/'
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
     * A translation follows when the event moves, is cancelled or gets other organisers
     *
     * @return void
     *
     * @throws ContainerExceptionInterface If a service is missing
     * @throws DBALException If the events cannot be read
     */
    public function testTranslationsFollowTheDefaultLanguage(): void
    {
        $dataHandler = $this->get(DataHandler::class);
        $dataHandler->start([], ['tx_twevents_event' => [1 => ['localize' => 1]]]);
        $dataHandler->process_cmdmap();
        self::assertSame([], $dataHandler->errorLog);
        $translation = $this->get(ConnectionPool::class)->getConnectionForTable('tx_twevents_event')
            ->select(['uid'], 'tx_twevents_event', ['l10n_parent' => 1, 'sys_language_uid' => 1])->fetchOne();
        self::assertIsNumeric($translation);
        $translation = (int) $translation;

        $dataHandler = $this->get(DataHandler::class);
        $dataHandler->start(['tx_twevents_event' => [1 => [
            'start' => '2031-01-01T18:30:00',
            'status' => 'cancelled',
            'organizers' => '2',
        ]]], []);
        $dataHandler->process_datamap();

        self::assertSame($this->values(1), $this->values($translation));
        self::assertSame(['2'], $this->organizers($translation));
    }

    /**
     * The upgrade wizard gives translations saved before the values of the default language
     *
     * @return void
     *
     * @throws ContainerExceptionInterface If a service is missing
     * @throws DBALException If the records cannot be read or written
     */
    public function testWizardTakesOverTheDefaultLanguage(): void
    {
        $wizard = $this->get(TranslationsFollowDefaultLanguageUpgradeWizard::class);
        self::assertTrue($wizard->updateNecessary());

        self::assertTrue($wizard->executeUpdate());

        self::assertFalse($wizard->updateNecessary());
        self::assertSame($this->values(2), $this->values(3));
        self::assertSame(['1', '2'], $this->organizers(3));
        $locality = $this->get(ConnectionPool::class)->getConnectionForTable('tx_twevents_organization')
            ->select(['locality'], 'tx_twevents_organization', ['uid' => 2])->fetchOne();
        self::assertSame('Nürnberg', $locality);
        // The title depends on the language
        $title = $this->get(ConnectionPool::class)->getConnectionForTable('tx_twevents_event')
            ->select(['title'], 'tx_twevents_event', ['uid' => 3])->fetchOne();
        self::assertSame('Gipfel 2099', $title);
    }

    /**
     * Fields that choose a record offer the records of the default language only, not their translations
     *
     * @return void
     *
     * @throws ContainerExceptionInterface If a service is missing
     * @throws UndefinedSchemaException If a table has no schema
     */
    public function testChoicesOfferTheDefaultLanguage(): void
    {
        $schemas = $this->get(TcaSchemaFactory::class);
        $where = [];
        $fields = [
            ['tx_twevents_event', 'location'],
            ['tx_twevents_event', 'series'],
            ['tx_twevents_participation', 'organization'],
        ];
        foreach ($fields as [$table, $field]) {
            $where[] = $schemas->get($table)->getField($field)->getConfiguration()['foreign_table_where'] ?? '';
        }

        foreach (['OrganizationSelection', 'EventList'] as $flexForm) {
            $xml = (string) file_get_contents(__DIR__ . '/../../Configuration/FlexForms/' . $flexForm . '.xml');
            $where[] = preg_match('#<foreign_table_where>([^<]*)</foreign_table_where>#', $xml, $match) === 1
                ? $match[1]
                : '';
        }

        foreach ($where as $condition) {
            self::assertIsString($condition);
            self::assertStringContainsString('{#sys_language_uid} IN (-1, 0)', $condition);
        }
    }

    /**
     * Values of an event that do not depend on the language
     *
     * @param integer $uid Uid of the event
     *
     * @return array<string, mixed>
     *
     * @throws ContainerExceptionInterface If a service is missing
     * @throws DBALException If the event cannot be read
     */
    private function values(int $uid): array
    {
        $row = $this->get(ConnectionPool::class)->getConnectionForTable('tx_twevents_event')
            ->select(['start', 'end', 'timezone', 'status', 'location', 'organizers'], 'tx_twevents_event', [
                'uid' => $uid,
            ])->fetchAssociative();

        return \is_array($row) ? array_map(strval(...), array_filter($row, \is_scalar(...))) : [];
    }

    /**
     * Organisers of an event, in their order
     *
     * @param integer $uid Uid of the event
     *
     * @return list<string> Uids of the people
     *
     * @throws ContainerExceptionInterface If a service is missing
     * @throws DBALException If the organisers cannot be read
     */
    private function organizers(int $uid): array
    {
        $uids = $this->get(ConnectionPool::class)->getConnectionForTable('tx_twevents_event_organizer_mm')
            ->select(['uid_foreign'], 'tx_twevents_event_organizer_mm', ['uid_local' => $uid], [], ['sorting' => 'ASC'])
            ->fetchFirstColumn();

        return array_values(array_map(strval(...), array_filter($uids, \is_scalar(...))));
    }
}
