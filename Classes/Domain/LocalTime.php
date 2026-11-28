<?php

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

declare(strict_types=1);

namespace Tollwerk\TwEvents\Domain;

use DateTime;
use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use Tollwerk\TwEvents\Exception\TimeZoneException;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Context\Exception\AspectNotFoundException;
use TYPO3\CMS\Core\Utility\GeneralUtility;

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
final class LocalTime
{
    /**
     * Time zone of events that name none or an unknown one
     *
     * @var string
     */
    public const string DEFAULT_TIMEZONE = 'Europe/Berlin';

    /**
     * A stored time in the time zone of its event
     *
     * The database holds the wall-clock time of the event without zone, so the time is read as it is and placed in
     * the zone of the event.
     *
     * @param DateTime|null $time     Stored time
     * @param string        $timezone Time zone of the event
     *
     * @return DateTimeImmutable|null Time, or NULL without one
     */
    public static function of(?DateTime $time, string $timezone): ?DateTimeImmutable
    {
        if (!$time instanceof DateTime) {
            return null;
        }

        $format = 'Y-m-d H:i:s';
        $local = DateTimeImmutable::createFromFormat($format, $time->format($format), self::zone($timezone));

        return ($local === false) ? null : $local;
    }

    /**
     * The time now, as the context of TYPO3 says, which the preview of the backend can set to another time
     *
     * @return DateTimeImmutable
     */
    public static function now(): DateTimeImmutable
    {
        try {
            $now = GeneralUtility::makeInstance(Context::class)->getPropertyFromAspect('date', 'full');
        } catch (AspectNotFoundException|InvalidArgumentException) {
            $now = null;
        }

        return ($now instanceof DateTimeImmutable) ? $now : new DateTimeImmutable();
    }

    /**
     * Stop unless PHP runs in UTC
     *
     * TYPO3 reads and writes the stored wall-clock times in the time zone of PHP. A time in the gap of the change to
     * summer time of that zone moves by an hour, even for an event in a zone that has the hour; in UTC there is no gap.
     *
     * @param string $timezone Time zone of PHP
     *
     * @return void
     *
     * @throws TimeZoneException If PHP does not run in UTC
     */
    public static function requireUtc(string $timezone): void
    {
        if (\in_array($timezone, ['UTC', 'Etc/UTC'], true)) {
            return;
        }

        throw new TimeZoneException(
            \sprintf(
                'tw_events needs PHP to run in UTC, not in %s: set %s to \'UTC\'.',
                $timezone,
                '$GLOBALS[\'TYPO3_CONF_VARS\'][\'SYS\'][\'phpTimeZone\']',
            ),
            1795907001,
        );
    }

    /**
     * A time zone, or the default for an unknown one
     *
     * Zones that exist only as a link to another, such as Europe/Kiev or US/Eastern, count; offsets such as +01:00 do
     * not.
     *
     * @param string $timezone Identifier of the time zone
     *
     * @return DateTimeZone
     */
    public static function zone(string $timezone): DateTimeZone
    {
        $known = \in_array($timezone, DateTimeZone::listIdentifiers(DateTimeZone::ALL_WITH_BC), true);
        $zone = $known ? timezone_open($timezone) : false;

        return ($zone instanceof DateTimeZone) ? $zone : new DateTimeZone(self::DEFAULT_TIMEZONE);
    }
}
