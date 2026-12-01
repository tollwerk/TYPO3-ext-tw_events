<?php

/**
 * TCA of templates of calls for proposals
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwEvents
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-events
 */

declare(strict_types=1);

use Tollwerk\TwEvents\Domain\CallKind;
use Tollwerk\TwEvents\Domain\CallSelection;

return [
    'ctrl' => [
        'title' => 'tw_events.db:tx_twevents_call_template',
        'label' => 'title',
        'tstamp' => 'tstamp',
        'crdate' => 'crdate',
        'delete' => 'deleted',
        'default_sortby' => 'title ASC',
        'languageField' => 'sys_language_uid',
        'transOrigPointerField' => 'l10n_parent',
        'transOrigDiffSourceField' => 'l10n_diffsource',
        'translationSource' => 'l10n_source',
        'enablecolumns' => [
            'disabled' => 'hidden',
        ],
        'typeicon_classes' => [
            'default' => 'actions-comment',
        ],
    ],
    'types' => [
        '0' => [
            'showitem' => '
                --div--;core.form.tabs:general,
                    title, slug, --palette--;;selection, --palette--;;conditions, description,
                    --palette--;tw_events.db:tx_twevents_call_template.axes;axes,
                --div--;tw_events.db:tx_twevents_call_template.tabs.mails,
                    mail_selected, mail_rejected, mail_unselected,
                --div--;core.form.tabs:language,
                    sys_language_uid, l10n_parent,
                --div--;core.form.tabs:access,
                    hidden,
            ',
        ],
    ],
    'palettes' => [
        'selection' => ['showitem' => 'kind, selection'],
        'conditions' => ['showitem' => 'durations, response_days'],
        'axes' => ['showitem' => 'axis_x_from, axis_x_to, --linebreak--, axis_y_from, axis_y_to'],
    ],
    'columns' => [
        'title' => [
            'label' => 'tw_events.db:tx_twevents_call_template.title',
            'description' => 'tw_events.db:tx_twevents_call_template.title.description',
            'config' => [
                'type' => 'input',
                'eval' => 'trim',
                'required' => true,
            ],
        ],
        'kind' => [
            'l10n_mode' => 'exclude',
            'label' => 'tw_events.db:tx_twevents_call_template.kind',
            'description' => 'tw_events.db:tx_twevents_call_template.kind.description',
            'config' => [
                'type' => 'select',
                'renderType' => 'selectSingle',
                'items' => array_map(
                    static fn(CallKind $kind): array => ['label' => $kind->label(), 'value' => $kind->value],
                    CallKind::cases(),
                ),
                'default' => CallKind::Talk->value,
            ],
        ],
        'selection' => [
            'l10n_mode' => 'exclude',
            'label' => 'tw_events.db:tx_twevents_call_template.selection',
            'config' => [
                'type' => 'select',
                'renderType' => 'selectSingle',
                'items' => array_map(
                    static fn(CallSelection $selection): array => [
                        'label' => $selection->label(),
                        'value' => $selection->value,
                    ],
                    CallSelection::cases(),
                ),
                'default' => CallSelection::Open->value,
            ],
        ],
        // The editors notify one person after the other, so each has days to accept from their notification
        'response_days' => [
            'l10n_mode' => 'exclude',
            'label' => 'tw_events.db:tx_twevents_call_template.response_days',
            'description' => 'tw_events.db:tx_twevents_call_template.response_days.description',
            'config' => [
                'type' => 'number',
                'range' => ['lower' => 1, 'upper' => 30],
                'default' => 3,
            ],
        ],
        // The address of the call under its event, such as "call-for-presentations"; events have one call per segment
        'slug' => [
            'l10n_mode' => 'exclude',
            'label' => 'tw_events.db:tx_twevents_call_template.slug',
            'description' => 'tw_events.db:tx_twevents_call_template.slug.description',
            'config' => [
                'type' => 'slug',
                'generatorOptions' => [
                    'fields' => ['title'],
                    'replacements' => ['/' => '-'],
                ],
                'fallbackCharacter' => '-',
                'prependSlash' => false,
                'required' => true,
            ],
        ],
        // Durations to choose from in the form; without them, it asks for none
        'durations' => [
            'l10n_mode' => 'exclude',
            'label' => 'tw_events.db:tx_twevents_call_template.durations',
            'description' => 'tw_events.db:tx_twevents_call_template.durations.description',
            'config' => [
                'type' => 'input',
                'eval' => 'trim',
                'placeholder' => '20, 30, 45, 60',
                'max' => 100,
            ],
        ],
        // Ends of the two axes on which the jury places each proposal, to see the mix of topics on a map
        'axis_x_from' => [
            'label' => 'tw_events.db:tx_twevents_call_template.axis_x_from',
            'description' => 'tw_events.db:tx_twevents_call_template.axis.description',
            'displayCond' => 'FIELD:selection:=:anonymous',
            'config' => ['type' => 'input', 'eval' => 'trim', 'max' => 40, 'placeholder' => 'Tech'],
        ],
        'axis_x_to' => [
            'label' => 'tw_events.db:tx_twevents_call_template.axis_x_to',
            'displayCond' => 'FIELD:selection:=:anonymous',
            'config' => ['type' => 'input', 'eval' => 'trim', 'max' => 40, 'placeholder' => 'Non-Tech'],
        ],
        'axis_y_from' => [
            'label' => 'tw_events.db:tx_twevents_call_template.axis_y_from',
            'displayCond' => 'FIELD:selection:=:anonymous',
            'config' => ['type' => 'input', 'eval' => 'trim', 'max' => 40, 'placeholder' => 'Web'],
        ],
        'axis_y_to' => [
            'label' => 'tw_events.db:tx_twevents_call_template.axis_y_to',
            'displayCond' => 'FIELD:selection:=:anonymous',
            'config' => ['type' => 'input', 'eval' => 'trim', 'max' => 40, 'placeholder' => 'Non-Web'],
        ],
        'mail_selected' => [
            'label' => 'tw_events.db:tx_twevents_call_template.mail_selected',
            'description' => 'tw_events.db:tx_twevents_call_template.mail_selected.description',
            'config' => [
                'type' => 'text',
                'rows' => 4,
            ],
        ],
        'mail_rejected' => [
            'label' => 'tw_events.db:tx_twevents_call_template.mail_rejected',
            'description' => 'tw_events.db:tx_twevents_call_template.mail_rejected.description',
            'config' => [
                'type' => 'text',
                'rows' => 4,
            ],
        ],
        'mail_unselected' => [
            'label' => 'tw_events.db:tx_twevents_call_template.mail_unselected',
            'description' => 'tw_events.db:tx_twevents_call_template.mail_unselected.description',
            'config' => [
                'type' => 'text',
                'rows' => 4,
            ],
        ],
        'description' => [
            'label' => 'tw_events.db:tx_twevents_call_template.description',
            'description' => 'tw_events.db:tx_twevents_call_template.description.description',
            'config' => [
                'type' => 'text',
                'enableRichtext' => true,
            ],
        ],
    ],
];
