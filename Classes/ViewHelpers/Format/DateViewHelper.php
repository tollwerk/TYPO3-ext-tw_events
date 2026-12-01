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
use Tollwerk\TwBase\ViewHelpers\TypedArguments;
use Tollwerk\TwEvents\Domain\DateFormatter;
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
     * Constructor
     *
     * @param DateFormatter $dateFormatter Formats dates
     */
    public function __construct(private readonly DateFormatter $dateFormatter) {}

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
        if (!$date instanceof DateTimeInterface) {
            return '';
        }

        return $this->dateFormatter->format($date, $format, $this->request());
    }
}
