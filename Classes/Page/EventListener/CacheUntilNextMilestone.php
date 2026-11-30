<?php

/**
 * Keeps the page of an event in the cache until it reaches its next point in time
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwEvents
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-events
 */

declare(strict_types=1);

namespace Tollwerk\TwEvents\Page\EventListener;

use DateTimeImmutable;
use Doctrine\DBAL\Exception as DBALException;
use Psr\Http\Message\ServerRequestInterface;
use Tollwerk\TwEvents\Domain\EventTimes;
use Tollwerk\TwEvents\Domain\MilestoneTimes;
use TYPO3\CMS\Core\Attribute\AsEventListener;
use TYPO3\CMS\Core\Context\Exception\AspectNotFoundException;
use TYPO3\CMS\Frontend\Event\ModifyCacheLifetimeForPageEvent;

/**
 * Keeps the page of an event in the cache until it reaches its next point in time
 *
 * Content on the page of an event shows from one point in time until another, see MilestoneRestriction. The cache
 * of TYPO3 knows the start and stop times of content, but not the points in time of the event, so this limits the
 * lifetime of the page to the next of them. Whether content uses it does not matter: the page changes rarely enough.
 *
 * When an event is announced or its ticket sales start or end, lists, menus, the sitemap and the link to register
 * change on any page, so no page stays in the cache longer than until the next of these times.
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwEvents
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-events
 */
#[AsEventListener('tw-events/cache-until-next-milestone')]
final readonly class CacheUntilNextMilestone
{
    /**
     * Constructor
     *
     * @param MilestoneTimes $times      Points in time of the events
     * @param EventTimes     $eventTimes Stored points in time of the events
     */
    public function __construct(private MilestoneTimes $times, private EventTimes $eventTimes) {}

    /**
     * Limit the lifetime of the page to its next point in time, up to the second after it
     *
     * @param ModifyCacheLifetimeForPageEvent $event Lifetime of the page
     *
     * @return void
     *
     * @throws AspectNotFoundException If the context has no time
     * @throws DBALException           If the points in time cannot be read
     */
    public function __invoke(ModifyCacheLifetimeForPageEvent $event): void
    {
        $request = $GLOBALS['TYPO3_REQUEST'] ?? null;
        if (!$request instanceof ServerRequestInterface) {
            return;
        }

        // TYPO3 counts the lifetime from the start of the request, which the preview of the backend can move
        $requestTime = $event->getContext()->getPropertyFromAspect('date', 'timestamp');
        $requestTime = \is_int($requestTime) ? $requestTime : time();
        $now = new DateTimeImmutable()->setTimestamp($requestTime);
        $next = array_filter(
            [
                $this->times->next($request, $event->getPageId(), $now)?->getTimestamp(),
                $this->eventTimes->nextChange($now),
            ],
            static fn(?int $time): bool => $time !== null,
        );
        if ($next === []) {
            return;
        }

        $lifetime = max(1, min($next) - $requestTime + 1);
        if ($lifetime >= $event->getCacheLifetime()) {
            return;
        }

        $event->setCacheLifetime($lifetime);
    }
}
