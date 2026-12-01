<?php

/**
 * Backend modules of tw_events
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwEvents
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-events
 */

declare(strict_types=1);

use Tollwerk\TwEvents\Controller\ProposalModuleController;

// Only for groups with access to the module, which administrators grant in the permissions of a group
return [
    ProposalModuleController::MODULE => [
        'parent' => 'content',
        'position' => ['after' => '*'],
        'access' => 'user',
        'path' => '/module/content/proposals',
        'iconIdentifier' => 'module-list',
        'labels' => 'tw_events.modules.proposals',
        'routes' => [
            '_default' => [
                'target' => ProposalModuleController::class . '::index',
            ],
            'decide' => [
                'target' => ProposalModuleController::class . '::decide',
                'methods' => ['POST'],
            ],
        ],
    ],
];
