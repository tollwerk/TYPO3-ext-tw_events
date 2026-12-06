<?php

/**
 * Plugins of tw_events as content elements
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwEvents
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-events
 */

declare(strict_types=1);

use Tollwerk\TwEvents\Tca\MilestoneItems;
use TYPO3\CMS\Core\Utility\ExtensionManagementUtility;
use TYPO3\CMS\Extbase\Utility\ExtensionUtility;

if (!defined('TYPO3')) {
    die();
}

foreach (
    [
        'EventList' => 'FILE:EXT:tw_events/Configuration/FlexForms/EventList.xml',
        'Event' => 'FILE:EXT:tw_events/Configuration/FlexForms/Event.xml',
        'Person' => '',
        'Organization' => '',
        'PersonSelection' => 'FILE:EXT:tw_events/Configuration/FlexForms/PersonSelection.xml',
        'OrganizationSelection' => 'FILE:EXT:tw_events/Configuration/FlexForms/OrganizationSelection.xml',
        'Jury' => '',
    ] as $plugin => $flexForm
) {
    ExtensionUtility::registerPlugin(
        'TwEvents',
        $plugin,
        'tw_events.plugins:' . lcfirst($plugin) . '.title',
        'content-calendar',
        'events',
        'tw_events.plugins:' . lcfirst($plugin) . '.description',
        $flexForm,
    );
}

// Content on the page of an event shows from one of its points in time until another, see MilestoneItems
$visibility = static fn(string $edge): array => [
    'exclude' => true,
    'l10n_mode' => 'exclude',
    'label' => 'tw_events.db:tt_content.tx_twevents_visible_' . $edge,
    'description' => 'tw_events.db:tt_content.tx_twevents_visible_' . $edge . '.description',
    'config' => [
        'type' => 'select',
        'renderType' => 'selectSingle',
        'items' => [
            ['label' => '', 'value' => ''],
        ],
        'itemsProcFunc' => MilestoneItems::class . '->addItems',
        'default' => '',
    ],
];
ExtensionManagementUtility::addTCAcolumns('tt_content', [
    'tx_twevents_visible_from' => $visibility('from'),
    'tx_twevents_visible_until' => $visibility('until'),
]);
ExtensionManagementUtility::addFieldsToPalette(
    'tt_content',
    'access',
    '--linebreak--, tx_twevents_visible_from, tx_twevents_visible_until',
    'after:endtime',
);
