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
            'showitem' => 'active, template, --palette--;;period, remote, --palette--;;jury, selection_closed',
        ],
    ],
    'palettes' => [
        'period' => ['showitem' => 'start, end'],
        'jury' => ['showitem' => 'jury, lead, --linebreak--, meeting, decided, revealed'],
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
                // Without {#…} in ORDER BY: MariaDB quotes with backticks, with which TYPO3 does not find the order
                'foreign_table_where' => 'AND {#tx_twevents_call_template}.{#sys_language_uid} IN (-1, 0) '
                    . 'ORDER BY tx_twevents_call_template.title',
                'items' => [
                    ['label' => '', 'value' => 0],
                ],
                'default' => 0,
                'required' => true,
            ],
        ],
        // A call without a period is open while it is active, such as for a meetup
        'active' => [
            'label' => 'tw_events.db:tx_twevents_call.active',
            'description' => 'tw_events.db:tx_twevents_call.active.description',
            'config' => [
                'type' => 'check',
                'renderType' => 'checkboxToggle',
                'default' => 1,
            ],
        ],
        'start' => [
            'label' => 'tw_events.db:tx_twevents_call.start',
            'description' => 'tw_events.db:tx_twevents_call.start.description',
            'config' => [
                'type' => 'datetime',
                'dbType' => 'datetime',
                'nullable' => true,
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
        // Not every event can offer workshops remotely; people who propose one then choose
        'remote' => [
            'label' => 'tw_events.db:tx_twevents_call.remote',
            'description' => 'tw_events.db:tx_twevents_call.remote.description',
            'displayCond' => 'USER:' . CallConditions::class . '->isForWorkshops',
            'config' => [
                'type' => 'check',
                'renderType' => 'checkboxToggle',
                'default' => 0,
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
        // Members of the group lead the meeting of the jury on its page: they start it, order and decide
        'lead' => [
            'label' => 'tw_events.db:tx_twevents_call.lead',
            'description' => 'tw_events.db:tx_twevents_call.lead.description',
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
        'meeting' => [
            'label' => 'tw_events.db:tx_twevents_call.meeting',
            'description' => 'tw_events.db:tx_twevents_call.meeting.description',
            'displayCond' => 'USER:' . CallConditions::class . '->isAnonymous',
            'config' => [
                'type' => 'datetime',
                'readOnly' => true,
                'default' => 0,
            ],
        ],
        'decided' => [
            'label' => 'tw_events.db:tx_twevents_call.decided',
            'description' => 'tw_events.db:tx_twevents_call.decided.description',
            'displayCond' => 'USER:' . CallConditions::class . '->isAnonymous',
            'config' => [
                'type' => 'datetime',
                'readOnly' => true,
                'default' => 0,
            ],
        ],
        // Set when the editors close the selection, which tells all other people that their proposals are not selected
        'selection_closed' => [
            'label' => 'tw_events.db:tx_twevents_call.selection_closed',
            'description' => 'tw_events.db:tx_twevents_call.selection_closed.description',
            'config' => [
                'type' => 'datetime',
                'readOnly' => true,
                'default' => 0,
            ],
        ],
        // Set when the people of an anonymous call are revealed, after the jury or on the command line
        'revealed' => [
            'label' => 'tw_events.db:tx_twevents_call.revealed',
            'description' => 'tw_events.db:tx_twevents_call.revealed.description',
            'displayCond' => 'USER:' . CallConditions::class . '->isAnonymous',
            'config' => [
                'type' => 'datetime',
                'readOnly' => true,
                'default' => 0,
            ],
        ],
    ],
];
