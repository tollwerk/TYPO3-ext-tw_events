<?php

/**
 * Redirects former addresses of profiles to the current ones
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwEvents
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-events
 */

declare(strict_types=1);

namespace Tollwerk\TwEvents\Middleware;

use Doctrine\DBAL\Exception as DBALException;
use InvalidArgumentException;
use JsonException;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Tollwerk\TwEvents\Domain\Repository\PersonRepository;
use Tollwerk\TwEvents\Page\PluginPages;
use Tollwerk\TwEvents\Page\RecordUris;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Http\RedirectResponse;
use TYPO3\CMS\Core\Routing\InvalidRouteArgumentsException;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\Entity\SiteLanguage;

/**
 * Redirects former addresses of profiles to the current ones
 *
 * A person who changes the name gets a new URL segment, and tw-accounts keeps the former ones in
 * tx_twaccounts_former_slugs. An address of the page of the people with a former segment that no one has now leads to
 * the profile with 301, if the profile is public; a private profile does not tell its new name.
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwEvents
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-events
 */
final readonly class FormerProfileAddresses implements MiddlewareInterface
{
    /**
     * Constructor
     *
     * @param PluginPages      $pluginPages      Pages that show the records
     * @param RecordUris       $recordUris       Addresses of the profiles
     * @param PersonRepository $personRepository People, for whether a profile is public
     * @param ConnectionPool   $connectionPool   Database
     */
    public function __construct(
        private PluginPages $pluginPages,
        private RecordUris $recordUris,
        private PersonRepository $personRepository,
        private ConnectionPool $connectionPool,
    ) {}

    /**
     * Redirect a former address of a profile, or pass the request on
     *
     * @param ServerRequestInterface  $request Request
     * @param RequestHandlerInterface $handler Next handler
     *
     * @return ResponseInterface
     *
     * @throws DBALException If the people cannot be read
     * @throws JsonException If a segment cannot be encoded
     * @throws InvalidRouteArgumentsException If an address cannot be built
     * @throws InvalidArgumentException If the redirect cannot be built
     */
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $site = $request->getAttribute('site');
        $language = $request->getAttribute('language');
        $language = ($language instanceof SiteLanguage) ? $language : null;
        $target = ($site instanceof Site) ? $this->target($site, $language, $request->getUri()->getPath()) : '';

        return ($target === '') ? $handler->handle($request) : new RedirectResponse($target, 301);
    }

    /**
     * Current address of the profile at a former address
     *
     * @param Site              $site     Site
     * @param SiteLanguage|null $language Language of the request
     * @param string            $path     Path of the request
     *
     * @return string Address, or an empty string if the path is no former address of a public profile
     *
     * @throws DBALException If the people cannot be read
     * @throws JsonException If a segment cannot be encoded
     * @throws InvalidRouteArgumentsException If an address cannot be built
     */
    private function target(Site $site, ?SiteLanguage $language, string $path): string
    {
        $page = $this->pluginPages->find($site, PluginPages::PEOPLE);
        $path = rtrim($path, '/');
        $parent = \dirname($path);
        $segment = rawurldecode(basename($path));
        if ($page === 0 || $segment === '' || $parent === '/') {
            return '';
        }

        // Only below the page of the people, and only where the route would not find the profile
        $people = $site->getRouter()->generateUri($page, $this->languageParameter($language))->getPath();
        if (rtrim($people, '/') !== $parent || $this->isCurrent($segment)) {
            return '';
        }

        foreach ($this->formerOwners($segment) as $uid) {
            if ($this->personRepository->hasPublicProfileByUid($uid)) {
                return $this->recordUris->personByUid($site, $uid, $language);
            }
        }

        return '';
    }

    /**
     * Whether a person has a segment now, whose profile the route shows
     *
     * @param string $segment URL segment
     *
     * @return boolean
     *
     * @throws DBALException If the people cannot be read
     */
    private function isCurrent(string $segment): bool
    {
        $query = $this->connectionPool->getQueryBuilderForTable('fe_users');

        return false !== $query->select('uid')->from('fe_users')
            ->where($query->expr()->eq('tx_twaccounts_slug', $query->createNamedParameter($segment)))
            ->setMaxResults(1)
            ->executeQuery()
            ->fetchOne();
    }

    /**
     * Visible people who had a segment, the latest change first
     *
     * @param string $segment URL segment
     *
     * @return list<integer> Uids
     *
     * @throws DBALException If the people cannot be read
     * @throws JsonException If the segment cannot be encoded
     */
    private function formerOwners(string $segment): array
    {
        $query = $this->connectionPool->getQueryBuilderForTable('fe_users');
        $quoted = json_encode($segment, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        $like = '%' . $query->escapeLikeWildcards($quoted) . '%';
        $rows = $query->select('uid', 'tx_twaccounts_former_slugs')->from('fe_users')
            ->where($query->expr()->like('tx_twaccounts_former_slugs', $query->createNamedParameter($like)))
            ->orderBy('tstamp', 'DESC')
            ->addOrderBy('uid', 'DESC')
            ->executeQuery()
            ->fetchAllAssociative();
        $uids = [];
        foreach ($rows as $row) {
            $former = $row['tx_twaccounts_former_slugs'] ?? null;
            $former = \is_string($former) ? json_decode($former, true) : null;
            $uid = $row['uid'] ?? null;
            if (!\is_array($former) || !\in_array($segment, $former, true) || !is_numeric($uid)) {
                continue;
            }

            $uids[] = (int) $uid;
        }

        return $uids;
    }

    /**
     * Parameter of the router for a language
     *
     * @param SiteLanguage|null $language Language, or NULL for the default language
     *
     * @return array{_language?: SiteLanguage}
     */
    private function languageParameter(?SiteLanguage $language): array
    {
        return ($language instanceof SiteLanguage) ? ['_language' => $language] : [];
    }
}
