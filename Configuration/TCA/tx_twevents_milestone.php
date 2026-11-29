<?php

/**
 * TCA of named points in time of an event
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwEvents
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-events
 */

declare(strict_types=1);

use Tollwerk\TwEvents\Domain\MilestoneKind;

return [
    'ctrl' => [
        'title' => 'tw_events.db:tx_twevents_milestone',
        'label' => 'kind',
        'label_alt' => 'title, start',
        'label_alt_force' => true,
        'tstamp' => 'tstamp',
        'crdate' => 'crdate',
        'delete' => 'deleted',
        'default_sortby' => 'start ASC',
        'hideTable' => true,
        'languageField' => 'sys_language_uid',
        'transOrigPointerField' => 'l10n_parent',
        'transOrigDiffSourceField' => 'l10n_diffsource',
        'translationSource' => 'l10n_source',
        'typeicon_classes' => [
            'default' => 'actions-clock',
        ],
    ],
    'types' => [
        '0' => [
            'showitem' => '
                --div--;core.form.tabs:general,
                    kind, title, --palette--;;period,
                --div--;core.form.tabs:language,
                    sys_language_uid, l10n_parent,
            ',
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
        'kind' => [
            'l10n_mode' => 'exclude',
            'label' => 'tw_events.db:tx_twevents_milestone.kind',
            'onChange' => 'reload',
            'config' => [
                'type' => 'select',
                'renderType' => 'selectSingle',
                'items' => array_map(
                    static fn(MilestoneKind $kind): array => ['label' => $kind->label(), 'value' => $kind->value],
                    MilestoneKind::cases(),
                ),
                'default' => MilestoneKind::Announcement->value,
            ],
        ],
        // Only a point in time of its own needs a name; the others take the name of their kind
        'title' => [
            'label' => 'tw_events.db:tx_twevents_milestone.title',
            'displayCond' => 'FIELD:kind:=:' . MilestoneKind::Custom->value,
            'config' => [
                'type' => 'input',
                'eval' => 'trim',
                'required' => true,
            ],
        ],
        'start' => [
            'l10n_mode' => 'exclude',
            'label' => 'tw_events.db:tx_twevents_milestone.start',
            'description' => 'tw_events.db:local_time',
            'config' => [
                'type' => 'datetime',
                'dbType' => 'datetime',
                'required' => true,
            ],
        ],
        'end' => [
            'l10n_mode' => 'exclude',
            'label' => 'tw_events.db:tx_twevents_milestone.end',
            'description' => 'tw_events.db:tx_twevents_milestone.end.description',
            'displayCond' => 'FIELD:kind:!=:' . MilestoneKind::Announcement->value,
            'config' => [
                'type' => 'datetime',
                'dbType' => 'datetime',
                'nullable' => true,
            ],
        ],
    ],
];
