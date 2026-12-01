<?php

/**
 * Examples of the map of the jury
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
        'default' => [
            'label' => 'Default',
            'arguments' => [
                'id' => 'example-map',
                'caption' => 'Map of the proposals',
                'axes' => ['xFrom' => 'Tech', 'xTo' => 'Non-Tech', 'yFrom' => 'Web', 'yTo' => 'Non-Web'],
                'points' => [
                    ['place' => 1, 'title' => 'Accessible forms', 'x' => '2.5', 'y' => '3', 'left' => 3, 'top' => 4],
                    ['place' => 2, 'title' => 'Captions', 'x' => '7', 'y' => '8.5', 'left' => 12, 'top' => 15],
                    ['place' => 3, 'title' => 'Inclusive hiring', 'x' => '10', 'y' => '10', 'left' => 18, 'top' => 18],
                ],
            ],
        ],
    ],
];
