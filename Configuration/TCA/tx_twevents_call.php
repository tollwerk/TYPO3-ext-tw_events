<?php

/**
 * TCA of calls for proposals of an event
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwEvents
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-events
 */

declare(strict_types=1);

use Tollwerk\TwEvents\Tca\CallConditions;

return [
    'ctrl' => [
        'title' => 'tw_events.db:tx_twevents_call',
        'label' => 'template',
        'label_alt' => 'start, end',
        'label_alt_force' => true,
        'tstamp' => 'tstamp',
        'crdate' => 'crdate',
        'delete' => 'deleted',
        'default_sortby' => 'start ASC',
        'hideTable' => true,
        'typeicon_classes' => [
            'default' => 'actions-comment',
        ],
    ],
    'types' => [
        '0' => [
            'showitem' => 'template, --palette--;;period, jury',
        ],
    ],
    'palettes' => [
        'period' => ['showitem' => 'start, end'],
    ],
    'columns' => [
        'event' => [
            'config' => [
                'type' => 'passthrough',
            ],
        ],
        // Name, kind, selection, conditions and texts come from the template, which serves one event after the other
        'template' => [
            'label' => 'tw_events.db:tx_twevents_call.template',
            'description' => 'tw_events.db:tx_twevents_call.template.description',
            'onChange' => 'reload',
            'config' => [
                'type' => 'select',
                'renderType' => 'selectSingle',
                'foreign_table' => 'tx_twevents_call_template',
                'foreign_table_where' => 'AND {#tx_twevents_call_template}.{#sys_language_uid} IN (-1, 0) '
                    . 'ORDER BY {#tx_twevents_call_template}.{#title}',
                'items' => [
                    ['label' => '', 'value' => 0],
                ],
                'default' => 0,
                'required' => true,
            ],
        ],
        'start' => [
            'label' => 'tw_events.db:tx_twevents_call.start',
            'description' => 'tw_events.db:local_time',
            'config' => [
                'type' => 'datetime',
                'dbType' => 'datetime',
                'required' => true,
            ],
        ],
        'end' => [
            'label' => 'tw_events.db:tx_twevents_call.end',
            'description' => 'tw_events.db:tx_twevents_call.end.description',
            'config' => [
                'type' => 'datetime',
                'dbType' => 'datetime',
                'nullable' => true,
            ],
        ],
        // Members of the group rate the proposals of an anonymous call
        'jury' => [
            'label' => 'tw_events.db:tx_twevents_call.jury',
            'description' => 'tw_events.db:tx_twevents_call.jury.description',
            'displayCond' => 'USER:' . CallConditions::class . '->isAnonymous',
            'config' => [
                'type' => 'select',
                'renderType' => 'selectSingle',
                'foreign_table' => 'fe_groups',
                'items' => [
                    ['label' => '', 'value' => 0],
                ],
                'default' => 0,
            ],
        ],
    ],
];
