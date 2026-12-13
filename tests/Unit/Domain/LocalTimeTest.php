<?php

/**
 * Tests of the times of events
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwEvents
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-events
 */

declare(strict_types=1);

namespace Tollwerk\TwEvents\Tests\Unit\Domain;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\DoesNotPerformAssertions;
use Tollwerk\TwEvents\Domain\LocalTime;
use Tollwerk\TwEvents\Exception\TimeZoneException;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

/**
 * Times of events, which are stored as local times of their time zone
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwEvents
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-events
 */
final class LocalTimeTest extends UnitTestCase
{
    /**
     * Time zones of PHP that tw_events runs in
     *
     * @return array<string, array{string}>
     */
    public static function utc(): array
    {
        return ['UTC' => ['UTC'], 'Etc/UTC' => ['Etc/UTC']];
    }

    /**
     * PHP may run in UTC
     *
     * @param string $timezone Time zone of PHP
     *
     * @return void
     *
     * @throws TimeZoneException If PHP must not run in the time zone
     */
    #[DataProvider('utc')]
    #[DoesNotPerformAssertions]
    public function testUtcIsAccepted(string $timezone): void
    {
        LocalTime::requireUtc($timezone);
    }

    /**
     * PHP in another time zone stops tw_events, with the setting to change
     *
     * @return void
     */
    public function testOtherTimeZonesOfPhpStop(): void
    {
        try {
            LocalTime::requireUtc('Europe/Berlin');
            self::fail('PHP in Europe/Berlin does not stop tw_events');
        } catch (TimeZoneException $exception) {
            self::assertStringContainsString("['SYS']['phpTimeZone']", $exception->getMessage());
        }
    }

    /**
     * Time zones and what they stand for
     *
     * @return array<string, array{string, string}>
     */
    public static function zones(): array
    {
        return [
            'canonical' => ['America/New_York', 'America/New_York'],
            'link to another zone' => ['Europe/Kiev', 'Europe/Kiev'],
            'former name of a country' => ['US/Eastern', 'US/Eastern'],
            'offset' => ['+01:00', LocalTime::DEFAULT_TIMEZONE],
            'unknown' => ['Atlantis/Capital', LocalTime::DEFAULT_TIMEZONE],
        ];
    }

    /**
     * Time zones that exist only as a link to another keep their name, others fall back to the default
     *
     * @param string $timezone Identifier of the time zone
     * @param string $expected Name of the zone
     *
     * @return void
     */
    #[DataProvider('zones')]
    public function testZonesOfFormerNamesCount(string $timezone, string $expected): void
    {
        self::assertSame($expected, LocalTime::zone($timezone)->getName());
    }
}
