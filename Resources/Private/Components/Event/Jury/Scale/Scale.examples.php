<?php

/**
 * Examples of a choice on the scale of the jury
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwEvents
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-events
 */

declare(strict_types=1);

return [
    'examples' => [
        'rating' => [
            'label' => 'Rating',
            'arguments' => [
                'id' => 'example-rating',
                'name' => 'rating',
                'legend' => 'Rating from 1 to 10',
                'value' => 7,
            ],
        ],
        'axis' => [
            'label' => 'Axis',
            'group' => 'Variants',
            'arguments' => [
                'id' => 'example-x',
                'name' => 'x',
                'legend' => 'Between Tech (1) and Non-Tech (10)',
                'from' => 'Tech',
                'to' => 'Non-Tech',
            ],
        ],
        'invalid' => [
            'label' => 'Invalid',
            'group' => 'States',
            'arguments' => [
                'id' => 'example-rating',
                'name' => 'rating',
                'legend' => 'Rating from 1 to 10',
                'errors' => ['Please choose a rating.'],
            ],
        ],
    ],
];
