<?php

/**
 * Mails of tw_events, for the overview, the preview and the tests of all mails
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwEvents
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-events
 */

declare(strict_types=1);

$talk = [
    ['label' => 'Title', 'value' => 'Forms for everyone'],
    ['label' => 'Summary', 'value' => 'Labels, errors and hints that work for all.'],
    ['label' => 'Duration', 'value' => '30 minutes'],
];
$workshop = [
    ['label' => 'Title', 'value' => 'Testing with screen readers'],
    ['label' => 'Summary', 'value' => 'Hands on, with your own laptop.'],
    ['label' => 'Duration', 'value' => '360 minutes'],
    ['label' => 'Participation', 'value' => 'In person and remotely'],
    ['label' => 'Ticket revenue', 'value' => 'Wanted, with a proper invoice'],
];

return [
    'tw_events.proposal-confirmation' => [
        'template' => 'TwEvents/ProposalConfirmation',
        'purpose' => 'Confirms a new proposal and says what happens next, or confirms a withdrawn one',
        'recipient' => 'The person who submitted the proposal',
        'examples' => [
            'open' => [
                'label' => 'Call for Presentations of a meetup',
                'subject' => 'Your proposal: Forms for everyone',
                'variables' => [
                    'change' => 'submitted',
                    'name' => 'Ada Lovelace',
                    'call' => 'Call for Presentations',
                    'event' => 'Meetup #16',
                    'title' => 'Forms for everyone',
                    'facts' => $talk,
                    'anonymous' => false,
                    'days' => 14,
                    'link' => 'https://www.example.org/event/meetup-16/call-for-presentations',
                ],
            ],
            'anonymous' => [
                'label' => 'Anonymous Call for Presentations',
                'subject' => 'Your proposal: Forms for everyone',
                'variables' => [
                    'change' => 'submitted',
                    'name' => 'Ada Lovelace',
                    'call' => 'Call for Presentations',
                    'event' => 'Summit 2027',
                    'title' => 'Forms for everyone',
                    'facts' => array_slice($talk, 0, 2),
                    'anonymous' => true,
                    'days' => 0,
                    'link' => 'https://www.example.org/event/summit-2027/call-for-presentations',
                ],
            ],
            'withdrawn' => [
                'label' => 'Withdrawn proposal',
                'subject' => 'Withdrawn: Forms for everyone',
                'variables' => [
                    'change' => 'withdrawn',
                    'name' => 'Ada Lovelace',
                    'call' => 'Call for Presentations',
                    'event' => 'Meetup #16',
                    'title' => 'Forms for everyone',
                    'facts' => $talk,
                    'anonymous' => false,
                    'days' => 14,
                    'link' => 'https://www.example.org/event/meetup-16/call-for-presentations',
                ],
            ],
            'workshop' => [
                'label' => 'Call for Workshops',
                'subject' => 'Your proposal: Testing with screen readers',
                'variables' => [
                    'change' => 'submitted',
                    'name' => 'Ada Lovelace',
                    'call' => 'Call for Workshops',
                    'event' => 'Summit 2027',
                    'title' => 'Testing with screen readers',
                    'facts' => $workshop,
                    'anonymous' => false,
                    'days' => 0,
                    'link' => 'https://www.example.org/event/summit-2027/call-for-workshops',
                ],
            ],
        ],
    ],
    'tw_events.proposal-notice' => [
        'template' => 'TwEvents/ProposalNotice',
        'purpose' => 'Tells the editors about a new or withdrawn proposal, without the person in an anonymous call',
        'recipient' => 'The editors: the address "twEvents.calls.editors", or else "twBase.mail.contact"',
        'examples' => [
            'open' => [
                'label' => 'Call for Presentations of a meetup',
                'subject' => 'New proposal: Call for Presentations of Meetup #16',
                'variables' => [
                    'change' => 'submitted',
                    'submitter' => 'Ada Lovelace',
                    'anonymous' => false,
                    'call' => 'Call for Presentations',
                    'event' => 'Meetup #16',
                    'title' => 'Forms for everyone',
                    'facts' => [...$talk, ['label' => 'Note to the organizers', 'value' => 'First time speaking.']],
                    'link' => 'https://www.example.org/event/meetup-16/call-for-presentations',
                ],
            ],
            'anonymous' => [
                'label' => 'Anonymous Call for Presentations',
                'subject' => 'New proposal: Call for Presentations of Summit 2027',
                'variables' => [
                    'change' => 'submitted',
                    'submitter' => '',
                    'anonymous' => true,
                    'call' => 'Call for Presentations',
                    'event' => 'Summit 2027',
                    'title' => 'Forms for everyone',
                    'facts' => array_slice($talk, 0, 2),
                    'link' => 'https://www.example.org/event/summit-2027/call-for-presentations',
                ],
            ],
            'withdrawn' => [
                'label' => 'Withdrawn proposal in an anonymous call',
                'subject' => 'Proposal withdrawn: Call for Presentations of Summit 2027',
                'variables' => [
                    'change' => 'withdrawn',
                    'submitter' => '',
                    'anonymous' => true,
                    'call' => 'Call for Presentations',
                    'event' => 'Summit 2027',
                    'title' => 'Forms for everyone',
                    'facts' => array_slice($talk, 0, 2),
                    'link' => 'https://www.example.org/event/summit-2027/call-for-presentations',
                ],
            ],
        ],
    ],
];
