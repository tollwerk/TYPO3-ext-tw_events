<?php

/**
 * Formats a date or a time in the language of the page and the time zone of the date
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

use DateTimeInterface;
use IntlDateFormatter;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Core\Site\Entity\SiteLanguage;
use TYPO3\CMS\Extbase\Utility\LocalizationUtility;

/**
 * Formats a date or a time in the language of the page and the time zone of the date
 *
 * The patterns of ICU for each format stand in "locallang.xlf" as "format.<format>", so that each language has its
 * own, such as "May 15, 2019" and "15. Mai 2019".
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwEvents
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-events
 */
final readonly class DateFormatter
{
    /**
     * Patterns of the formats in English, if a language has none
     *
     * @var array<string, string>
     */
    public const array PATTERNS = ['date' => 'MMMM d, y', 'time' => 'h:mm a', 'day' => 'EEEE, MMMM d'];

    /**
     * Locale without a request
     *
     * @var string
     */
    private const string LOCALE = 'en-US';

    /**
     * Formatted date or time
     *
     * @param DateTimeInterface           $date    Date in its time zone
     * @param string                      $format  "date", "time" or "day", the weekday and the date
     * @param ServerRequestInterface|null $request Request with the language of the page
     *
     * @return string Formatted date, or an empty string for an unknown format
     */
    public function format(DateTimeInterface $date, string $format, ?ServerRequestInterface $request): string
    {
        if (!isset(self::PATTERNS[$format])) {
            return '';
        }

        $language = $request?->getAttribute('language');
        $language = ($language instanceof SiteLanguage) ? $language : null;
        $pattern = LocalizationUtility::translate(
            'LLL:EXT:tw_events/Resources/Private/Language/locallang.xlf:format.' . $format,
            null,
            null,
            $language?->getLocale(),
            $request,
        );
        $formatter = new IntlDateFormatter(
            $language instanceof SiteLanguage ? (string) $language->getLocale() : self::LOCALE,
            IntlDateFormatter::NONE,
            IntlDateFormatter::NONE,
            $date->getTimezone(),
            IntlDateFormatter::GREGORIAN,
            (($pattern ?? '') !== '') ? $pattern : self::PATTERNS[$format],
        );

        return (string) $formatter->format($date);
    }
}
