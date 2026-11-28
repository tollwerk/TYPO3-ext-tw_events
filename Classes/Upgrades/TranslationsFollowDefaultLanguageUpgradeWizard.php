<?php

/**
 * Gives translations the values of their records in the default language that do not depend on the language
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwEvents
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-events
 */

declare(strict_types=1);

namespace Tollwerk\TwEvents\Upgrades;

use Doctrine\DBAL\Exception as DBALException;
use Override;
use Symfony\Component\Console\Output\NullOutput;
use Symfony\Component\Console\Output\OutputInterface;
use TYPO3\CMS\Core\Attribute\UpgradeWizard;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Schema\Capability\LanguageAwareSchemaCapability;
use TYPO3\CMS\Core\Schema\Capability\TcaSchemaCapability;
use TYPO3\CMS\Core\Schema\Exception\UndefinedSchemaException;
use TYPO3\CMS\Core\Schema\Field\FieldTranslationBehaviour;
use TYPO3\CMS\Core\Schema\Field\FieldTypeInterface;
use TYPO3\CMS\Core\Schema\TcaSchemaFactory;
use TYPO3\CMS\Core\Upgrades\ChattyInterface;
use TYPO3\CMS\Core\Upgrades\RepeatableInterface;
use TYPO3\CMS\Core\Upgrades\UpgradeWizardInterface;

/**
 * Gives translations the values of their records in the default language that do not depend on the language
 *
 * Start, end, status, places, addresses and the like have "l10n_mode" set to "exclude": DataHandler keeps them the
 * same in all translations. Translations saved before kept copies of the values at the time they were made, and the
 * lists of a language filter and sort by them. The wizard takes over the values of the default language, relations
 * to people included.
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwEvents
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-events
 */
#[UpgradeWizard('twEvents_translationsFollowDefaultLanguage')]
final class TranslationsFollowDefaultLanguageUpgradeWizard implements
    UpgradeWizardInterface,
    RepeatableInterface,
    ChattyInterface
{
    /**
     * Tables of tw_events with translations
     *
     * @var list<string>
     */
    private const array TABLES = [
        'tx_twevents_event',
        'tx_twevents_session',
        'tx_twevents_organization',
        'tx_twevents_participation',
        'tx_twevents_coverage',
        'tx_twevents_note',
    ];

    /**
     * Output
     *
     * @var OutputInterface
     */
    private OutputInterface $output;

    /**
     * Constructor
     *
     * @param ConnectionPool   $connectionPool   Database
     * @param TcaSchemaFactory $tcaSchemaFactory Schemas of the tables
     */
    public function __construct(
        private readonly ConnectionPool $connectionPool,
        private readonly TcaSchemaFactory $tcaSchemaFactory,
    ) {
        $this->output = new NullOutput();
    }

    /**
     * Title
     *
     * @return string
     */
    #[Override]
    public function getTitle(): string
    {
        return 'Give translations of events the values of the default language';
    }

    /**
     * Description
     *
     * @return string
     */
    #[Override]
    public function getDescription(): string
    {
        return 'Translations of events, sessions, organisations, participations, coverage and notes take over the '
            . 'values that do not depend on the language from their record in the default language, such as start, '
            . 'status, place, address, speakers and organisers.';
    }

    /**
     * Set the output
     *
     * @param OutputInterface $output Output
     *
     * @return void
     */
    #[Override]
    public function setOutput(OutputInterface $output): void
    {
        $this->output = $output;
    }

    /**
     * Whether a translation differs from its record in the default language
     *
     * @return boolean
     *
     * @throws DBALException If the records cannot be read
     */
    #[Override]
    public function updateNecessary(): bool
    {
        return array_any(self::TABLES, fn(string $table): bool => $this->synchronize($table, false) > 0);
    }

    /**
     * Prerequisites
     *
     * @return list<class-string>
     */
    #[Override]
    public function getPrerequisites(): array
    {
        return [];
    }

    /**
     * Take over the values
     *
     * @return boolean
     *
     * @throws DBALException If the records cannot be read or written
     */
    #[Override]
    public function executeUpdate(): bool
    {
        foreach (self::TABLES as $table) {
            $count = $this->synchronize($table, true);
            if ($count === 0) {
                continue;
            }

            $this->output->writeln(\sprintf('%d translations in %s take over the default language.', $count, $table));
        }

        return true;
    }

    /**
     * Find, and if asked give, translations of a table the values of the default language
     *
     * @param string  $table Table
     * @param boolean $write Whether to write the values
     *
     * @return integer Translations that differ
     *
     * @throws DBALException If the records cannot be read or written
     */
    private function synchronize(string $table, bool $write): int
    {
        $fields = $this->excludedFields($table);
        $pointer = $this->pointerField($table);
        if ($fields === [] || $pointer === null) {
            return 0;
        }

        $count = 0;
        foreach ($this->translations($table, $pointer) as $translation => $original) {
            [$values, $relations] = $this->differences($table, $fields, $translation, $original);
            if ($values === [] && $relations === []) {
                continue;
            }

            ++$count;
            if (!$write) {
                continue;
            }

            $this->write($table, $translation, $original, $values, $relations);
        }

        return $count;
    }

    /**
     * Values and relations in which a translation differs from its record in the default language
     *
     * @param string                     $table       Table
     * @param array<string, string|null> $fields      Fields that do not depend on the language, see excludedFields()
     * @param integer                    $translation Uid of the translation
     * @param integer                    $original    Uid of the record in the default language
     *
     * @return array{array<string, mixed>, list<string>} Values of the default language by column, and the tables of
     *                                                    the relations that differ
     *
     * @throws DBALException If the records cannot be read
     */
    private function differences(string $table, array $fields, int $translation, int $original): array
    {
        $row = $this->row($table, $translation);
        $parent = $this->row($table, $original);
        if ($row === null || $parent === null) {
            return [[], []];
        }

        $values = [];
        $relations = [];
        foreach ($fields as $name => $mm) {
            if ($mm !== null && $this->relations($mm, $translation) !== $this->relations($mm, $original)) {
                $relations[] = $mm;
            }

            $value = $parent[$name] ?? null;
            if (!\array_key_exists($name, $parent) || $this->text($row[$name] ?? null) === $this->text($value)) {
                continue;
            }

            $values[$name] = $value;
        }

        return [$values, $relations];
    }

    /**
     * Write the values of the default language into a translation
     *
     * @param string               $table       Table
     * @param integer              $translation Uid of the translation
     * @param integer              $original    Uid of the record in the default language
     * @param array<string, mixed> $values      Values of columns
     * @param list<string>         $relations   Tables of relations to copy
     *
     * @return void
     *
     * @throws DBALException If the records cannot be written
     */
    private function write(string $table, int $translation, int $original, array $values, array $relations): void
    {
        if ($values !== []) {
            $this->connectionPool->getConnectionForTable($table)->update($table, $values, ['uid' => $translation]);
        }

        foreach ($relations as $mm) {
            $connection = $this->connectionPool->getConnectionForTable($mm);
            $connection->delete($mm, ['uid_local' => $translation]);
            foreach ($this->relationRows($mm, $original) as $relation) {
                $connection->insert($mm, ['uid_local' => $translation, ...$relation]);
            }
        }
    }

    /**
     * Fields that do not depend on the language, with the table of their relations for fields with one
     *
     * @param string $table Table
     *
     * @return array<string, string|null> Tables of relations or null, by the names of the fields
     */
    private function excludedFields(string $table): array
    {
        try {
            $schema = $this->tcaSchemaFactory->get($table);
        } catch (UndefinedSchemaException) {
            return [];
        }

        $fields = [];
        $excluded = static fn(FieldTypeInterface $field): bool
            => $field->getTranslationBehaviour() === FieldTranslationBehaviour::Excluded;
        foreach ($schema->getFields($excluded) as $field) {
            $mm = $field->getConfiguration()['MM'] ?? null;
            $fields[$field->getName()] = (\is_string($mm) && $mm !== '') ? $mm : null;
        }

        return $fields;
    }

    /**
     * Field that points from a translation to its record in the default language
     *
     * @param string $table Table
     *
     * @return string|null Name, or NULL if the table has no translations
     */
    private function pointerField(string $table): ?string
    {
        try {
            $schema = $this->tcaSchemaFactory->get($table);
        } catch (UndefinedSchemaException) {
            return null;
        }

        if (!$schema->isLanguageAware()) {
            return null;
        }

        $capability = $schema->getCapability(TcaSchemaCapability::Language);

        return ($capability instanceof LanguageAwareSchemaCapability)
            ? $capability->getTranslationOriginPointerField()->getName()
            : null;
    }

    /**
     * Translations that are not deleted
     *
     * @param string $table   Table
     * @param string $pointer Field that points to the record in the default language
     *
     * @return array<integer, integer> Uids of the records in the default language, by the uids of the translations
     *
     * @throws DBALException If the records cannot be read
     */
    private function translations(string $table, string $pointer): array
    {
        $query = $this->connectionPool->getQueryBuilderForTable($table);
        $query->getRestrictions()->removeAll();
        $rows = $query->select('uid', $pointer)->from($table)
            ->where(
                $query->expr()->gt($pointer, $query->createNamedParameter(0, Connection::PARAM_INT)),
                $query->expr()->eq('deleted', $query->createNamedParameter(0, Connection::PARAM_INT)),
            )
            ->orderBy('uid')
            ->executeQuery()
            ->fetchAllAssociative();
        $translations = [];
        foreach ($rows as $row) {
            $translations[(int) $this->text($row['uid'] ?? 0)] = (int) $this->text($row[$pointer] ?? 0);
        }

        return $translations;
    }

    /**
     * A record that is not deleted
     *
     * @param string  $table Table
     * @param integer $uid   Uid
     *
     * @return array<string, mixed>|null Record, or NULL if it is missing or deleted
     *
     * @throws DBALException If the record cannot be read
     */
    private function row(string $table, int $uid): ?array
    {
        $query = $this->connectionPool->getQueryBuilderForTable($table);
        $query->getRestrictions()->removeAll();
        $row = $query->select('*')->from($table)
            ->where(
                $query->expr()->eq('uid', $query->createNamedParameter($uid, Connection::PARAM_INT)),
                $query->expr()->eq('deleted', $query->createNamedParameter(0, Connection::PARAM_INT)),
            )
            ->executeQuery()
            ->fetchAssociative();

        return \is_array($row) ? $row : null;
    }

    /**
     * Related uids of a record, in their order
     *
     * @param string  $mm  Table of the relations
     * @param integer $uid Uid of the record
     *
     * @return list<string>
     *
     * @throws DBALException If the relations cannot be read
     */
    private function relations(string $mm, int $uid): array
    {
        return array_map(
            fn(array $relation): string => $this->text($relation['uid_foreign'] ?? ''),
            $this->relationRows($mm, $uid),
        );
    }

    /**
     * Relations of a record, without the record itself
     *
     * @param string  $mm  Table of the relations
     * @param integer $uid Uid of the record
     *
     * @return list<array<string, mixed>>
     *
     * @throws DBALException If the relations cannot be read
     */
    private function relationRows(string $mm, int $uid): array
    {
        $query = $this->connectionPool->getQueryBuilderForTable($mm);
        $query->getRestrictions()->removeAll();
        $rows = $query->select('uid_foreign', 'sorting', 'sorting_foreign')->from($mm)
            ->where($query->expr()->eq('uid_local', $query->createNamedParameter($uid, Connection::PARAM_INT)))
            ->orderBy('sorting')
            ->executeQuery()
            ->fetchAllAssociative();

        return array_values($rows);
    }

    /**
     * A value as text, for comparison
     *
     * @param mixed $value Value
     *
     * @return string Text; empty for null and values that are not scalar
     */
    private function text(mixed $value): string
    {
        return \is_scalar($value) ? (string) $value : '';
    }
}
