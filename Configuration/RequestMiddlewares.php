<?php

/**
 * Middlewares of tw-events
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwEvents
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-events
 */

declare(strict_types=1);

use Tollwerk\TwEvents\Middleware\FormerProfileAddresses;
use Tollwerk\TwEvents\Middleware\UnannouncedPages;

return [
    'frontend' => [
        // Before the page resolver answers an unknown segment with 404
        'tollwerk/tw-events/former-profile-addresses' => [
            'target' => FormerProfileAddresses::class,
            'after' => ['typo3/cms-frontend/site'],
            'before' => ['typo3/cms-frontend/page-resolver'],
        ],
        // Once the rootline of the page is known, before the page renders or redirects
        'tollwerk/tw-events/unannounced-pages' => [
            'target' => UnannouncedPages::class,
            'after' => ['typo3/cms-frontend/prepare-tsfe-rendering'],
            'before' => ['typo3/cms-frontend/shortcut-and-mountpoint-redirect'],
        ],
    ],
];
