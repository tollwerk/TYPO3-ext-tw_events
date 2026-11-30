<?php

/**
 * Answers the page of an event and its subpages with "page not found" until the event is announced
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

namespace Tollwerk\TwEvents\Middleware;

use Doctrine\DBAL\Exception as DBALException;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Tollwerk\TwEvents\Domain\LocalTime;
use Tollwerk\TwEvents\Domain\MilestoneTimes;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Context\Exception\AspectNotFoundException;
use TYPO3\CMS\Core\Error\Http\PageNotFoundException;
use TYPO3\CMS\Frontend\Controller\ErrorController;
use TYPO3\CMS\Frontend\Page\PageAccessFailureReasons;
use TYPO3\CMS\Frontend\Page\PageInformation;

/**
 * Answers the page of an event and its subpages with "page not found" until the event is announced
 *
 * Menus and the sitemap leave out pages of events before their announcement, see PageAnnouncementRestriction. The
 * resolution of the address removes all restrictions, so this answers the address itself, once the rootline of the
 * page is known. A preview that shows hidden pages shows the page, as for hidden ones.
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwEvents
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-events
 */
final readonly class UnannouncedPages implements MiddlewareInterface
{
    /**
     * Constructor
     *
     * @param MilestoneTimes  $times           Points in time of the events
     * @param Context         $context         Context of the request
     * @param ErrorController $errorController Answers of errors
     */
    public function __construct(
        private MilestoneTimes $times,
        private Context $context,
        private ErrorController $errorController,
    ) {}

    /**
     * Answer a page whose rootline holds the page of an event that is not announced yet with "page not found"
     *
     * @param ServerRequestInterface  $request Request
     * @param RequestHandlerInterface $handler Next handler
     *
     * @return ResponseInterface
     *
     * @throws AspectNotFoundException If the context has no visibility
     * @throws DBALException           If the events cannot be read
     * @throws PageNotFoundException   If the site has no page for errors
     */
    #[\Override]
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $page = $request->getAttribute('frontend.page.information');
        if (
            !$page instanceof PageInformation
            || $this->context->getPropertyFromAspect('visibility', 'includeHiddenPages') === true
        ) {
            return $handler->handle($request);
        }

        $unannounced = $this->times->unannounced($request, LocalTime::now());
        $rootline = array_column($page->getRootLine(), 'uid');
        if (array_intersect($unannounced, array_filter($rootline, is_numeric(...))) === []) {
            return $handler->handle($request);
        }

        return $this->errorController->pageNotFoundAction(
            $request,
            'The event of the page is not announced yet',
            ['code' => PageAccessFailureReasons::ACCESS_DENIED_PAGE_NOT_RESOLVED],
        );
    }
}
