<?php

/**
 * Rating of a proposal by a member of the jury
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwEvents
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-events
 */

declare(strict_types=1);

namespace Tollwerk\TwEvents\Call;

/**
 * Rating of a proposal by a member of the jury
 *
 * A rating from 1 to 10, the place on the two axes of the map, also from 1 to 10, and a note that the other members see
 * once they have finished.
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwEvents
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-events
 */
final readonly class Rating
{
    /**
     * Lowest value of the rating and the axes
     *
     * @var integer
     */
    public const int LOWEST = 1;

    /**
     * Highest value of the rating and the axes
     *
     * @var integer
     */
    public const int HIGHEST = 10;

    /**
     * Constructor
     *
     * @param integer $rating Rating
     * @param integer $x      Place on the horizontal axis
     * @param integer $y      Place on the vertical axis
     * @param string  $note   Note
     */
    public function __construct(
        public int $rating,
        public int $x,
        public int $y,
        public string $note = '',
    ) {}

    /**
     * Whether the rating and both places are in range
     *
     * @return boolean
     */
    public function isValid(): bool
    {
        return array_all(
            [$this->rating, $this->x, $this->y],
            static fn(int $value): bool => $value >= self::LOWEST && $value <= self::HIGHEST,
        );
    }
}
