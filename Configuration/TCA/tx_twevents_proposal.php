<?php

/**
 * TCA of proposals for sessions, submitted to a call
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwEvents
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-events
 */

declare(strict_types=1);

use Tollwerk\TwEvents\Call\ProposalStatus;
use Tollwerk\TwEvents\Domain\CallKind;

return [
    'ctrl' => [
        'title' => 'tw_events.db:tx_twevents_proposal',
        'label' => 'title',
        'label_alt' => 'status',
        'label_alt_force' => true,
        'tstamp' => 'tstamp',
        'crdate' => 'crdate',
        'delete' => 'deleted',
        'default_sortby' => 'crdate DESC',
        'typeicon_classes' => [
            'default' => 'actions-comment',
        ],
    ],
    'types' => [
        '0' => [
            'showitem' => '
                --div--;core.form.tabs:general,
                    --palette--;;origin, title, summary, description, --palette--;;format, note,
                --div--;tw_events.db:tabs.conditions,
                    --palette--;;workshop, consented_at,
            ',
        ],
    ],
    'palettes' => [
        'origin' => ['showitem' => 'event, call_uid, status, jury_rank, respond_until, session'],
        'format' => ['showitem' => 'kind, duration, attendance_mode'],
        'workshop' => ['showitem' => 'revenue, invoice'],
    ],
    'columns' => [
        'event' => [
            'label' => 'tw_events.db:tx_twevents_proposal.event',
            'config' => [
                'type' => 'select',
                'renderType' => 'selectSingle',
                'foreign_table' => 'tx_twevents_event',
                'foreign_table_where' => 'AND {#tx_twevents_event}.{#sys_language_uid} IN (-1, 0)',
                'readOnly' => true,
            ],
        ],
        'call_uid' => [
            'label' => 'tw_events.db:tx_twevents_proposal.call',
            'config' => [
                'type' => 'select',
                'renderType' => 'selectSingle',
                'foreign_table' => 'tx_twevents_call',
                'readOnly' => true,
            ],
        ],
        'status' => [
            'label' => 'tw_events.db:tx_twevents_proposal.status',
            'config' => [
                'type' => 'select',
                'renderType' => 'selectSingle',
                'items' => array_map(
                    static fn(ProposalStatus $status): array => [
                        'label' => $status->label(),
                        'value' => $status->value,
                    ],
                    ProposalStatus::cases(),
                ),
                'default' => ProposalStatus::Submitted->value,
                'readOnly' => true,
            ],
        ],
        // The type of the session that an accepted proposal becomes
        'kind' => [
            'label' => 'tw_events.db:tx_twevents_proposal.kind',
            'config' => [
                'type' => 'select',
                'renderType' => 'selectSingle',
                'items' => array_map(
                    static fn(CallKind $kind): array => ['label' => $kind->label(), 'value' => $kind->value],
                    CallKind::cases(),
                ),
                'default' => CallKind::Talk->value,
                'readOnly' => true,
            ],
        ],
        'title' => [
            'label' => 'tw_events.db:tx_twevents_proposal.title',
            'config' => [
                'type' => 'input',
                'eval' => 'trim',
                'max' => 100,
                'required' => true,
            ],
        ],
        'summary' => [
            'label' => 'tw_events.db:summary',
            'config' => [
                'type' => 'text',
                'rows' => 3,
                'eval' => 'trim',
            ],
        ],
        'description' => [
            'label' => 'tw_events.db:description',
            'config' => [
                'type' => 'text',
                'enableRichtext' => true,
            ],
        ],
        'duration' => [
            'label' => 'tw_events.db:tx_twevents_session.duration',
            'config' => [
                'type' => 'number',
                'range' => ['lower' => 0],
                'default' => 0,
            ],
        ],
        'attendance_mode' => [
            'label' => 'tw_events.db:tx_twevents_session.attendance_mode',
            'config' => [
                'type' => 'select',
                'renderType' => 'selectSingle',
                'items' => [
                    ['label' => 'tw_events.db:tx_twevents_session.attendance_mode.offline', 'value' => 'offline'],
                    ['label' => 'tw_events.db:tx_twevents_session.attendance_mode.mixed', 'value' => 'mixed'],
                ],
                'default' => 'offline',
            ],
        ],
        // Not published: for the jury or the editors only
        'note' => [
            'label' => 'tw_events.db:tx_twevents_proposal.note',
            'config' => [
                'type' => 'text',
                'rows' => 3,
                'eval' => 'trim',
            ],
        ],
        'revenue' => [
            'label' => 'tw_events.db:tx_twevents_proposal.revenue',
            'config' => [
                'type' => 'check',
                'renderType' => 'checkboxToggle',
                'default' => 0,
                'readOnly' => true,
            ],
        ],
        'invoice' => [
            'label' => 'tw_events.db:tx_twevents_proposal.invoice',
            'config' => [
                'type' => 'check',
                'renderType' => 'checkboxToggle',
                'default' => 0,
                'readOnly' => true,
            ],
        ],
        // When the person agreed to the code of conduct and the privacy policy
        'consented_at' => [
            'label' => 'tw_events.db:tx_twevents_proposal.consented_at',
            'config' => [
                'type' => 'datetime',
                'readOnly' => true,
            ],
        ],
        // Place in the order the jury agrees on in its meeting; 0 before the meeting
        'jury_rank' => [
            'label' => 'tw_events.db:tx_twevents_proposal.jury_rank',
            'config' => [
                'type' => 'number',
                'readOnly' => true,
                'default' => 0,
            ],
        ],
        // The hidden session a confirmed proposal was taken over as
        'session' => [
            'label' => 'tw_events.db:tx_twevents_proposal.session',
            'config' => [
                'type' => 'select',
                'renderType' => 'selectSingle',
                'foreign_table' => 'tx_twevents_session',
                'items' => [
                    ['label' => '', 'value' => 0],
                ],
                'default' => 0,
                'readOnly' => true,
            ],
        ],
        // Set when the editors select the proposal; the person who submitted it confirms until then
        'respond_until' => [
            'label' => 'tw_events.db:tx_twevents_proposal.respond_until',
            'description' => 'tw_events.db:tx_twevents_proposal.respond_until.description',
            'config' => [
                'type' => 'datetime',
                'readOnly' => true,
                'default' => 0,
            ],
        ],
    ],
];
