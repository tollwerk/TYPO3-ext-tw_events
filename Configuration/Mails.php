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

$decision = [
    'name' => 'Ada Lovelace',
    'submitter' => 'Ada Lovelace',
    'call' => 'Call for Presentations',
    'event' => 'Summit 2027',
    'title' => 'Forms for everyone',
    'link' => 'https://www.example.org/event/summit-2027/call-for-presentations',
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
        'purpose' => 'Tells the editors about a new or withdrawn proposal, without the person in an anonymous call, '
            . 'about an answer to a selection and about a deadline that passed',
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
            'confirmed' => [
                'label' => 'Confirmed selection',
                'subject' => 'Confirmed: Forms for everyone',
                'variables' => [
                    'change' => 'confirmed',
                    'submitter' => 'Ada Lovelace',
                    'anonymous' => false,
                    'call' => 'Call for Presentations',
                    'event' => 'Summit 2027',
                    'title' => 'Forms for everyone',
                    'facts' => [['label' => 'Title', 'value' => 'Forms for everyone']],
                    'link' => 'https://www.example.org/event/summit-2027/call-for-presentations',
                ],
            ],
            'expired' => [
                'label' => 'Deadline passed',
                'subject' => 'Deadline passed: Forms for everyone',
                'variables' => [
                    'change' => 'expired',
                    'submitter' => 'Ada Lovelace',
                    'anonymous' => false,
                    'call' => 'Call for Presentations',
                    'event' => 'Summit 2027',
                    'title' => 'Forms for everyone',
                    'facts' => [['label' => 'Title', 'value' => 'Forms for everyone']],
                    'link' => 'https://www.example.org/event/summit-2027/call-for-presentations',
                ],
            ],
        ],
    ],
    'tw_events.proposal-decision' => [
        'template' => 'TwEvents/ProposalDecision',
        'purpose' => 'Tells the people of a proposal that it is selected, turned down, not selected or too late, and '
            . 'confirms their answer',
        'recipient' => 'Each person of the proposal; the person who submitted it answers for all',
        'examples' => [
            'selected' => [
                'label' => 'Selected, to the person who submitted it',
                'subject' => 'Selected: Forms for everyone',
                'variables' => [
                    ...$decision,
                    'decision' => 'selected',
                    'submits' => true,
                    'until' => 'December 8, 2026, 11:59 PM',
                    'paragraph' => 'We are looking forward to your talk.',
                ],
            ],
            'speaker' => [
                'label' => 'Selected, to a further speaker',
                'subject' => 'Selected: Forms for everyone',
                'variables' => [
                    ...$decision,
                    'decision' => 'selected',
                    'submits' => false,
                    'until' => 'December 8, 2026, 11:59 PM',
                    'paragraph' => '',
                ],
            ],
            'rejected' => [
                'label' => 'Turned down in an open call',
                'subject' => 'Your proposal: Forms for everyone',
                'variables' => [
                    ...$decision,
                    'decision' => 'rejected',
                    'submits' => true,
                    'until' => '',
                    'paragraph' => '',
                ],
            ],
            'unselected' => [
                'label' => 'Not selected',
                'subject' => 'Your proposal: Forms for everyone',
                'variables' => [
                    ...$decision,
                    'decision' => 'unselected',
                    'submits' => true,
                    'until' => '',
                    'paragraph' => 'Bring your topic to the BarCamp on the second day.',
                ],
            ],
            'expired' => [
                'label' => 'Too late',
                'subject' => 'Too late: Forms for everyone',
                'variables' => [
                    ...$decision,
                    'decision' => 'expired',
                    'submits' => true,
                    'until' => 'December 8, 2026, 11:59 PM',
                    'paragraph' => '',
                ],
            ],
            'confirmed' => [
                'label' => 'Confirmed',
                'subject' => 'Confirmed: Forms for everyone',
                'variables' => [
                    ...$decision,
                    'decision' => 'confirmed',
                    'submits' => true,
                    'until' => '',
                    'paragraph' => '',
                ],
            ],
            'declined' => [
                'label' => 'Declined',
                'subject' => 'Declined: Forms for everyone',
                'variables' => [
                    ...$decision,
                    'decision' => 'declined',
                    'submits' => true,
                    'until' => '',
                    'paragraph' => '',
                ],
            ],
        ],
    ],
];
