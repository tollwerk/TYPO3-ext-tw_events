<?php

/**
 * Tests of the order of records to select in the TCA
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwEvents
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-events
 */

declare(strict_types=1);

namespace Tollwerk\TwEvents\Tests\Unit\Configuration;

use PHPUnit\Framework\Attributes\DataProvider;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

/**
 * Select fields order their records without quoted names
 *
 * TYPO3 quotes {#name} with backticks on MariaDB, and then does not recognise the ORDER BY: the query fails, and the
 * field offers no records. On SQLite, where the functional tests run, the quotes are others and the query works.
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwEvents
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-events
 */
final class ForeignTableOrderTest extends UnitTestCase
{
    /**
     * TCA files
     *
     * @return array<string, array{string}> Paths by name
     */
    public static function files(): array
    {
        $files = [];
        foreach ((array) glob(__DIR__ . '/../../../Configuration/TCA/{,Overrides/}*.php', GLOB_BRACE) as $file) {
            $files[basename((string) $file)] = [(string) $file];
        }

        return $files;
    }

    /**
     * No ORDER BY quotes a name
     *
     * @param string $file Path of the TCA file
     *
     * @return void
     */
    #[DataProvider('files')]
    public function testOrderHasNoQuotedNames(string $file): void
    {
        self::assertDoesNotMatchRegularExpression('/ORDER BY[^\'"]*\{#/i', (string) file_get_contents($file));
    }
}
