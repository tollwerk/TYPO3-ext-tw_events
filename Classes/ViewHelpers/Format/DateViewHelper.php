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

namespace Tollwerk\TwEvents\ViewHelpers\Format;

use DateTimeInterface;
use IntlDateFormatter;
use Psr\Http\Message\ServerRequestInterface;
use Tollwerk\TwBase\ViewHelpers\TypedArguments;
use TYPO3\CMS\Core\Site\Entity\SiteLanguage;
use TYPO3\CMS\Extbase\Utility\LocalizationUtility;
use TYPO3Fluid\Fluid\Core\ViewHelper\AbstractViewHelper;

/**
 * Formats a date or a time in the language of the page and the time zone of the date
 *
 * The patterns of ICU for each format stand in "locallang.xlf" as "format.<format>", so that each language has its
 * own, such as "May 15, 2019" and "15. Mai 2019":
 *
 *     {events:format.date(date: event.startDate, format: 'date')}
 *
 * f:format.date with a pattern formats in the time zone of PHP, not in that of the date, and moves the times of events
 * in other zones.
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwEvents
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-events
 */
final class DateViewHelper extends AbstractViewHelper
{
    use TypedArguments;

    /**
     * Patterns of the formats in English, if a language has none
     *
     * @var array<string, string>
     */
    private const array PATTERNS = ['date' => 'MMMM d, y', 'time' => 'h:mm a', 'day' => 'EEEE, MMMM d'];

    /**
     * Locale without a request
     *
     * @var string
     */
    private const string LOCALE = 'en-US';

    /**
     * Register the arguments
     *
     * @return void
     */
    public function initializeArguments(): void
    {
        $this->registerArgument('date', DateTimeInterface::class, 'Date in its time zone', true);
        $this->registerArgument('format', 'string', '"date", "time" or "day", the weekday and the date', true);
    }

    /**
     * Format the date
     *
     * @return string Formatted date, or an empty string without one or for an unknown format
     */
    public function render(): string
    {
        $date = $this->arguments['date'] ?? null;
        $format = $this->stringArgument('format') ?? '';
        if (!$date instanceof DateTimeInterface || !isset(self::PATTERNS[$format])) {
            return '';
        }

        $request = $this->request();
        $language = ($request instanceof ServerRequestInterface) ? $request->getAttribute('language') : null;
        $locale = ($language instanceof SiteLanguage) ? (string) $language->getLocale() : self::LOCALE;
        $pattern = LocalizationUtility::translate(
            'LLL:EXT:tw_events/Resources/Private/Language/locallang.xlf:format.' . $format,
            null,
            null,
            ($language instanceof SiteLanguage) ? $language->getLocale() : null,
            $request,
        );
        $formatter = new IntlDateFormatter(
            $locale,
            IntlDateFormatter::NONE,
            IntlDateFormatter::NONE,
            $date->getTimezone(),
            IntlDateFormatter::GREGORIAN,
            (($pattern ?? '') !== '') ? $pattern : self::PATTERNS[$format],
        );

        return (string) $formatter->format($date);
    }
}
