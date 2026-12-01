<?php

/**
 * Requests of the frontend for the site of a call, to send mails from the backend or the command line
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwEvents
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-events
 */

declare(strict_types=1);

namespace Tollwerk\TwEvents\Call;

use InvalidArgumentException;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Core\Core\SystemEnvironmentBuilder;
use TYPO3\CMS\Core\Exception\SiteNotFoundException;
use TYPO3\CMS\Core\Http\NormalizedParams;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Site\Entity\SiteLanguage;
use TYPO3\CMS\Core\Site\SiteFinder;

/**
 * Requests of the frontend for the site of a call, to send mails from the backend or the command line
 *
 * Mails need the site, for its settings and its legal notice, and a language of the frontend, for their translations
 * and addresses. A mail about a proposal goes out in the language of its submission, whoever triggers it.
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwEvents
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-events
 */
final readonly class SiteRequests
{
    /**
     * Constructor
     *
     * @param SiteFinder $siteFinder Sites
     */
    public function __construct(private SiteFinder $siteFinder) {}

    /**
     * A request of the frontend for the site of a call in a language
     *
     * @param Call    $call     Call
     * @param integer $language Uid of the language; the default language if the site has no such language
     *
     * @return ServerRequestInterface|null Request, or NULL if the call lies in no site
     *
     * @throws InvalidArgumentException If the address of the site is invalid
     */
    public function forCall(Call $call, int $language): ?ServerRequestInterface
    {
        try {
            $site = $this->siteFinder->getSiteByPageId($call->pid);
        } catch (SiteNotFoundException) {
            return null;
        }

        $siteLanguage = array_find(
            $site->getLanguages(),
            static fn(SiteLanguage $one): bool => $one->getLanguageId() === $language,
        ) ?? $site->getDefaultLanguage();
        $request = new ServerRequest($siteLanguage->getBase(), 'GET')
            ->withAttribute('site', $site)
            ->withAttribute('language', $siteLanguage)
            ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_FE);

        return $request->withAttribute('normalizedParams', NormalizedParams::createFromRequest($request));
    }
}
