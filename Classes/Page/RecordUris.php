<?php

/**
 * Addresses of events, sessions, people and organisations
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwEvents
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-events
 */

declare(strict_types=1);

namespace Tollwerk\TwEvents\Page;

use Doctrine\DBAL\Exception;
use Psr\Http\Message\ServerRequestInterface;
use Tollwerk\TwEvents\Call\Call;
use Tollwerk\TwEvents\Domain\Model\Event;
use Tollwerk\TwEvents\Domain\Model\Organization;
use Tollwerk\TwEvents\Domain\Model\Person;
use Tollwerk\TwEvents\Domain\Model\Session;
use Tollwerk\TwEvents\Domain\Repository\EventRepository;
use Tollwerk\TwEvents\Domain\Repository\PersonRepository;
use TYPO3\CMS\Core\Cache\CacheDataCollector;
use TYPO3\CMS\Core\Cache\CacheTag;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Domain\Repository\PageRepository;
use TYPO3\CMS\Core\Exception\SiteNotFoundException;
use TYPO3\CMS\Core\Routing\InvalidRouteArgumentsException;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\Entity\SiteLanguage;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\CMS\Core\Utility\HttpUtility;
use TYPO3\CMS\Frontend\Cache\CacheLifetimeCalculator;
use TYPO3\CMS\Frontend\ContentObject\ContentObjectRenderer;
use TYPO3\CMS\Frontend\Typolink\LinkFactory;
use TYPO3\CMS\Frontend\Typolink\UnableToLinkException;
use UnexpectedValueException;

/**
 * Addresses of events, sessions, people and organisations
 *
 * Addresses are absolute and in the language of the request, or of the caller. An event with a page of its own lives
 * there while visitors can reach the page and the page shows it; everything else lives on the page that contains its
 * plugin. While a plugin renders, the links come from the link factory of TYPO3, which tags the page with the pages it
 * links to, as links of the editors are; callers without a plugin, such as redirects of old addresses, get the router.
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwEvents
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-events
 */
final readonly class RecordUris
{
    /**
     * Constructor
     *
     * @param PluginPages             $pluginPages             Pages that show the records
     * @param PageRepository          $pageRepository          Pages that visitors can reach
     * @param PersonRepository        $personRepository        People, for whether a profile is public
     * @param EventRepository         $eventRepository         Events, for the one a page shows
     * @param SiteFinder              $siteFinder              Sites, for the one a page belongs to
     * @param LinkFactory             $linkFactory             Links of TYPO3
     * @param ConnectionPool          $connectionPool          Database, for when a page starts or ends
     * @param CacheLifetimeCalculator $cacheLifetimeCalculator Lifetime of a page until it starts or ends
     */
    public function __construct(
        private PluginPages $pluginPages,
        private PageRepository $pageRepository,
        private PersonRepository $personRepository,
        private EventRepository $eventRepository,
        private SiteFinder $siteFinder,
        private LinkFactory $linkFactory,
        private ConnectionPool $connectionPool,
        private CacheLifetimeCalculator $cacheLifetimeCalculator,
    ) {}

    /**
     * Page of its own that an event lives on
     *
     * The page counts while visitors of the site can open it in the language of the request and it shows this event:
     * a page that is hidden, scheduled, restricted or deleted, a folder or another page that shows no content, a page
     * of another site, a page without a translation where the language does not fall back, and a page that shows
     * another event, such as a copy, do not count. The event lives on the page of the events then.
     *
     * @param ServerRequestInterface $request Current request, whose page keeps in the cache only while this holds
     * @param Event                  $event   Event
     *
     * @return integer Uid of the page, or 0 if the event lives on the page of the events
     *
     * @throws Exception If the page cannot be read
     * @throws UnexpectedValueException If the page cannot be read
     */
    public function ownPage(ServerRequestInterface $request, Event $event): int
    {
        $site = $request->getAttribute('site');

        return ($site instanceof Site)
            ? $this->ownPageByUid($site, (int) $event->getUid(), $event->getPage(), $this->language($request), $request)
            : 0;
    }

    /**
     * Address of an event: its own page, or the page of the events
     *
     * @param ServerRequestInterface $request Current request
     * @param Event                  $event   Event
     *
     * @return string Address, or an empty string without a page to show the event
     *
     * @throws Exception If the query for the page fails
     * @throws InvalidRouteArgumentsException If the route cannot be built
     * @throws UnexpectedValueException If the page cannot be read
     */
    public function event(ServerRequestInterface $request, Event $event): string
    {
        $site = $request->getAttribute('site');

        if (!$site instanceof Site) {
            return '';
        }

        $uid = (int) $event->getUid();
        $language = $this->language($request);
        $page = $this->ownPageByUid($site, $uid, $event->getPage(), $language, $request);
        $address = ($page > 0) ? $this->link($site, $page, [], $language, $request) : '';

        return ('' !== $address)
            ? $address
            : $this->uri($site, PluginPages::EVENTS, 'Event', 'show', ['event' => $uid], $language, $request);
    }

    /**
     * Address of an event by its uid and page, for callers without the model, such as redirects of old addresses
     *
     * @param Site              $site     Site
     * @param integer           $event    Uid of the event
     * @param integer           $page     Its own page, or 0 if it has none
     * @param SiteLanguage|null $language Language, or NULL for the default language of the site
     *
     * @return string Address, or an empty string without a page to show the event
     *
     * @throws Exception If the query for the page fails
     * @throws InvalidRouteArgumentsException If the route cannot be built
     * @throws UnexpectedValueException If the page cannot be read
     */
    public function eventByUid(Site $site, int $event, int $page, ?SiteLanguage $language = null): string
    {
        // The router builds the address of the root page for a page that visitors cannot reach
        $page = $this->ownPageByUid($site, $event, $page, $language);
        if ($page > 0) {
            return $this->link($site, $page, [], $language);
        }

        return $this->uri($site, PluginPages::EVENTS, 'Event', 'show', ['event' => $event], $language);
    }

    /**
     * Address of a session, on the page of the events
     *
     * @param ServerRequestInterface $request Current request
     * @param Session                $session Session
     *
     * @return string Address, or an empty string without a page to show the session
     *
     * @throws Exception If the query for the page fails
     * @throws InvalidRouteArgumentsException If the route cannot be built
     */
    public function session(ServerRequestInterface $request, Session $session): string
    {
        $site = $request->getAttribute('site');
        $event = $session->getEvent();
        if (!$site instanceof Site || (!$event instanceof Event)) {
            return '';
        }

        $arguments = ['event' => (int) $event->getUid(), 'session' => (int) $session->getUid()];

        $language = $this->language($request);

        return $this->uri($site, PluginPages::EVENTS, 'Event', 'session', $arguments, $language, $request);
    }

    /**
     * Address of a session by its uid and that of its event, for callers without the model
     *
     * @param Site              $site     Site
     * @param integer           $event    Uid of the event
     * @param integer           $session  Uid of the session
     * @param SiteLanguage|null $language Language, or NULL for the default language of the site
     *
     * @return string Address, or an empty string without a page to show the session
     *
     * @throws Exception If the query for the page fails
     * @throws InvalidRouteArgumentsException If the route cannot be built
     */
    public function sessionByUid(Site $site, int $event, int $session, ?SiteLanguage $language = null): string
    {
        $arguments = ['event' => $event, 'session' => $session];

        return $this->uri($site, PluginPages::EVENTS, 'Event', 'session', $arguments, $language);
    }

    /**
     * Address of a call of an event, on the page of the events
     *
     * @param ServerRequestInterface $request Current request
     * @param Event                  $event   Event
     * @param Call                   $call    Call of the event
     *
     * @return string Address, or an empty string without a page of the events
     *
     * @throws Exception If the query for the page fails
     * @throws InvalidRouteArgumentsException If the route cannot be built
     */
    public function call(ServerRequestInterface $request, Event $event, Call $call): string
    {
        $site = $request->getAttribute('site');
        if (!$site instanceof Site) {
            return '';
        }

        $arguments = ['event' => (int) $event->getUid(), 'call' => $call->template];

        return $this->uri($site, PluginPages::EVENTS, 'Event', 'call', $arguments, $this->language($request), $request);
    }

    /**
     * Address of the profile of a person
     *
     * @param ServerRequestInterface $request Current request
     * @param Person                 $person  Person
     *
     * @return string Address, or an empty string without a page for people or a public profile
     *
     * @throws Exception If the query for the page or the profile fails
     * @throws InvalidRouteArgumentsException If the route cannot be built
     */
    public function person(ServerRequestInterface $request, Person $person): string
    {
        $site = $request->getAttribute('site');

        if (!$site instanceof Site || !$this->personRepository->hasPublicProfile($person)) {
            return '';
        }

        $arguments = ['person' => (int) $person->getUid()];

        $language = $this->language($request);

        return $this->uri($site, PluginPages::PEOPLE, 'Person', 'show', $arguments, $language, $request);
    }

    /**
     * Address of the profile of a person by its uid, such as for the sitemap
     *
     * @param Site              $site     Site
     * @param integer           $person   Uid of the person
     * @param SiteLanguage|null $language Language, or NULL for the default language of the site
     *
     * @return string Address, or an empty string without a page for people
     *
     * @throws Exception If the query for the page fails
     * @throws InvalidRouteArgumentsException If the route cannot be built
     */
    public function personByUid(Site $site, int $person, ?SiteLanguage $language = null): string
    {
        return $this->uri($site, PluginPages::PEOPLE, 'Person', 'show', ['person' => $person], $language);
    }

    /**
     * Address of the profile of an organisation
     *
     * @param ServerRequestInterface $request      Current request
     * @param Organization           $organization Organisation
     *
     * @return string Address, or an empty string without a page for organisations
     *
     * @throws Exception If the query for the page fails
     * @throws InvalidRouteArgumentsException If the route cannot be built
     */
    public function organization(ServerRequestInterface $request, Organization $organization): string
    {
        $site = $request->getAttribute('site');

        if (!$site instanceof Site) {
            return '';
        }

        $arguments = ['organization' => (int) $organization->getUid()];
        $language = $this->language($request);

        return $this->uri($site, PluginPages::ORGANIZATIONS, 'Organization', 'show', $arguments, $language, $request);
    }

    /**
     * Address of the profile of an organisation by its uid, such as for the sitemap
     *
     * @param Site              $site         Site
     * @param integer           $organization Uid of the organisation
     * @param SiteLanguage|null $language     Language, or NULL for the default language of the site
     *
     * @return string Address, or an empty string without a page for organisations
     *
     * @throws Exception If the query for the page fails
     * @throws InvalidRouteArgumentsException If the route cannot be built
     */
    public function organizationByUid(Site $site, int $organization, ?SiteLanguage $language = null): string
    {
        $arguments = ['organization' => $organization];

        return $this->uri($site, PluginPages::ORGANIZATIONS, 'Organization', 'show', $arguments, $language);
    }

    /**
     * Own page of an event by its uid and page, if it counts, see ownPage(); for callers without the model
     *
     * @param Site                        $site     Site
     * @param integer                     $event    Uid of the event
     * @param integer                     $page     Uid of its own page, or 0 for none
     * @param SiteLanguage|null           $language Language, or NULL for the default language of the site
     * @param ServerRequestInterface|null $request  Request of a page that renders, to keep it in the cache only while
     *                                              the own page stays as it is
     *
     * @return integer Uid of the page, or 0 if it does not count
     *
     * @throws Exception If the page cannot be read
     * @throws UnexpectedValueException If the page cannot be read
     */
    public function ownPageByUid(
        Site $site,
        int $event,
        int $page,
        ?SiteLanguage $language,
        ?ServerRequestInterface $request = null,
    ): int {
        if ($page <= 0) {
            return 0;
        }

        if ($request instanceof ServerRequestInterface) {
            $this->tagPage($request, $page);
        }

        $row = $this->pageRepository->getPage($page);
        $doktype = is_numeric($row['doktype'] ?? null) ? (int) $row['doktype'] : 0;
        if ($row === [] || \in_array($doktype, PluginPages::UNREACHABLE, true)) {
            return 0;
        }

        try {
            if ($this->siteFinder->getSiteByPageId($page)->getIdentifier() !== $site->getIdentifier()) {
                return 0;
            }
        } catch (SiteNotFoundException) {
            return 0;
        }

        if (!$this->isTranslated($row, $language)) {
            return 0;
        }

        // A copy of an event keeps the page, which shows only one of them
        return ($this->eventRepository->findOneByPage($page)?->getUid() === $event) ? $page : 0;
    }

    /**
     * Address of an action of a plugin on the page that contains it
     *
     * @param Site                               $site       Site
     * @param string                             $module     Value of "Contains plugin" of the page
     * @param string                             $controller Controller
     * @param string                             $action     Action
     * @param array<string, integer|string|null> $arguments  Arguments
     * @param SiteLanguage|null                  $language   Language, or NULL for the default language of the site
     * @param ServerRequestInterface|null        $request    Request of a page that renders, for the link factory
     *
     * @return string Address, or an empty string without such a page
     *
     * @throws Exception If the query for the page fails
     * @throws InvalidRouteArgumentsException If the route cannot be built
     */
    private function uri(
        Site $site,
        string $module,
        string $controller,
        string $action,
        array $arguments,
        ?SiteLanguage $language,
        ?ServerRequestInterface $request = null,
    ): string {
        $page = $this->pluginPages->find($site, $module);
        if ($page === 0) {
            return '';
        }

        $plugin = 'tx_twevents_' . strtolower($controller);

        return $this->link(
            $site,
            $page,
            [$plugin => ['controller' => $controller, 'action' => $action, ...$arguments]],
            $language,
            $request,
        );
    }

    /**
     * Address of a page with parameters
     *
     * @param Site                        $site       Site
     * @param integer                     $page       Uid of the page
     * @param array<string, mixed>        $parameters Parameters
     * @param SiteLanguage|null           $language   Language, or NULL for the default language of the site
     * @param ServerRequestInterface|null $request    Request of a page that renders, for the link factory
     *
     * @return string Address; empty if TYPO3 cannot link the page
     *
     * @throws InvalidRouteArgumentsException If the route cannot be built
     */
    private function link(
        Site $site,
        int $page,
        array $parameters,
        ?SiteLanguage $language,
        ?ServerRequestInterface $request = null,
    ): string {
        // Plugins and their view helpers render with a content object
        $renderer = $request?->getAttribute('currentContentObject');
        if (
            !$request instanceof ServerRequestInterface
            || !$renderer instanceof ContentObjectRenderer
            || !$this->collector($request) instanceof CacheDataCollector
        ) {
            $parameters = [...$parameters, ...$this->languageParameter($language)];

            return (string) $site->getRouter()->generateUri($page, $parameters);
        }
        $configuration = [
            'parameter' => $page,
            'additionalParams' => HttpUtility::buildQueryString($parameters, '&'),
            'forceAbsoluteUrl' => true,
        ];
        if ($language instanceof SiteLanguage) {
            $configuration['language'] = $language->getLanguageId();
        }

        try {
            return $this->linkFactory->create('', $configuration, $renderer)->getUrl();
        } catch (UnableToLinkException) {
            return '';
        }
    }

    /**
     * Whether a page is there in a language: always in the default language and where the language falls back
     *
     * @param array<array-key, mixed> $row      Page in the default language
     * @param SiteLanguage|null       $language Language
     *
     * @return boolean
     *
     * @throws UnexpectedValueException If the translation cannot be read
     */
    private function isTranslated(array $row, ?SiteLanguage $language): bool
    {
        if (!$language instanceof SiteLanguage || $language->getLanguageId() === 0) {
            return true;
        }

        if ($language->getFallbackType() === 'fallback') {
            return true;
        }

        return isset($this->pageRepository->getPageOverlay($row, $language->getLanguageId())['_LOCALIZED_UID']);
    }

    /**
     * Keep the page that renders in the cache only until a page it links to changes, starts or ends
     *
     * DataHandler removes the pages tagged with a page when the page changes, for example when it is hidden. A page
     * that starts or ends changes nothing, so the lifetime of the tag ends then.
     *
     * @param ServerRequestInterface $request Request of a page that renders
     * @param integer                $page    Uid of the page that is linked, or would be if visitors could reach it
     *
     * @return void
     *
     * @throws Exception If the page cannot be read
     */
    private function tagPage(ServerRequestInterface $request, int $page): void
    {
        $collector = $this->collector($request);
        if (!$collector instanceof CacheDataCollector) {
            return;
        }

        // The page may be hidden or scheduled now, and its start counts as much as its end
        $query = $this->connectionPool->getQueryBuilderForTable('pages');
        $query->getRestrictions()->removeAll();
        $row = $query->select('uid', 'starttime', 'endtime')->from('pages')
            ->where($query->expr()->eq('uid', $query->createNamedParameter($page, Connection::PARAM_INT)))
            ->executeQuery()->fetchAssociative();
        $lifetime = \is_array($row)
            ? $this->cacheLifetimeCalculator->calculateLifetimeForRow('pages', $row, PHP_INT_MAX)
            : PHP_INT_MAX;

        $collector->addCacheTags(new CacheTag('pages_' . $page, $lifetime));
    }

    /**
     * Cache of the page that renders
     *
     * @param ServerRequestInterface $request Request
     *
     * @return CacheDataCollector|null Cache; null outside a page that renders
     */
    private function collector(ServerRequestInterface $request): ?CacheDataCollector
    {
        $collector = $request->getAttribute('frontend.cache.collector');

        return ($collector instanceof CacheDataCollector) ? $collector : null;
    }

    /**
     * Language of a request
     *
     * @param ServerRequestInterface $request Request
     *
     * @return SiteLanguage|null Language, or NULL without one
     */
    private function language(ServerRequestInterface $request): ?SiteLanguage
    {
        $language = $request->getAttribute('language');

        return ($language instanceof SiteLanguage) ? $language : null;
    }

    /**
     * Parameter of the router for a language, which without it builds addresses in the default language of the site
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
