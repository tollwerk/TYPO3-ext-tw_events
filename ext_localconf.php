<?php

/**
 * Plugins of tw_events
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwEvents
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-events
 */

declare(strict_types=1);

use Tollwerk\TwEvents\Controller\EventController;
use Tollwerk\TwEvents\Controller\JuryController;
use Tollwerk\TwEvents\Controller\OrganizationController;
use Tollwerk\TwEvents\Controller\PersonController;
use Tollwerk\TwEvents\Controller\ProposalController;
use Tollwerk\TwEvents\Database\EventAnnouncementRestriction;
use Tollwerk\TwEvents\Database\MilestoneRestriction;
use Tollwerk\TwEvents\Database\PageAnnouncementRestriction;
use Tollwerk\TwEvents\Domain\LocalTime;
use Tollwerk\TwEvents\Hook\EventTimesHook;
use Tollwerk\TwEvents\Tca\LatitudeEvaluation;
use Tollwerk\TwEvents\Tca\LongitudeEvaluation;
use TYPO3\CMS\Extbase\Utility\ExtensionUtility;

if (!defined('TYPO3')) {
    die();
}

// Stored times are wall-clock times, which TYPO3 reads and writes in the time zone of PHP
LocalTime::requireUtc(date_default_timezone_get());

ExtensionUtility::configurePlugin('TwEvents', 'EventList', [EventController::class => 'list']);
ExtensionUtility::configurePlugin('TwEvents', 'Event', [EventController::class => 'show, session, call']);
// The form of a call, which its cached page renders uncached through lib.twEventsProposals
ExtensionUtility::configurePlugin(
    'TwEvents',
    'Proposals',
    [ProposalController::class => 'form'],
    [ProposalController::class => 'form'],
);
// The page of the jury, which only signed-in members and the lead see and change
ExtensionUtility::configurePlugin(
    'TwEvents',
    'Jury',
    [JuryController::class => 'show'],
    [JuryController::class => 'show'],
);
ExtensionUtility::configurePlugin('TwEvents', 'Person', [PersonController::class => 'list, show']);
ExtensionUtility::configurePlugin('TwEvents', 'Organization', [OrganizationController::class => 'list, show']);
ExtensionUtility::configurePlugin('TwEvents', 'PersonSelection', [PersonController::class => 'selection']);
ExtensionUtility::configurePlugin(
    'TwEvents',
    'OrganizationSelection',
    [OrganizationController::class => 'selection'],
);

// Coordinates keep the six decimals of the database, which the number field of TYPO3 rounds to two
$configuration = $GLOBALS['TYPO3_CONF_VARS'] ?? null;
if (is_array($configuration)) {
    $GLOBALS['TYPO3_CONF_VARS'] = array_replace_recursive($configuration, [
        'SC_OPTIONS' => [
            'tce' => ['formevals' => [LatitudeEvaluation::class => '', LongitudeEvaluation::class => '']],
            // Events store when they start and are over, for lists in any time zone
            't3lib/class.t3lib_tcemain.php' => [
                'processDatamapClass' => ['tw_events' => EventTimesHook::class],
                'processCmdmapClass' => ['tw_events' => EventTimesHook::class],
            ],
        ],
        // Content on the page of an event shows from one of its points in time until another, and events with their
        // pages from their announcement
        'DB' => [
            'additionalQueryRestrictions' => [
                MilestoneRestriction::class => [],
                EventAnnouncementRestriction::class => [],
                PageAnnouncementRestriction::class => [],
            ],
        ],
        // Templates of the mails, which use the layout of tw_base; tw_accounts has the number 20
        'MAIL' => ['templateRootPaths' => [30 => 'EXT:tw_events/Resources/Private/Templates/Email/']],
    ]);
}
