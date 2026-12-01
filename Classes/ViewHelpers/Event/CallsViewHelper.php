<?php

/**
 * Open calls of an event with their addresses
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwEvents
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-events
 */

declare(strict_types=1);

namespace Tollwerk\TwEvents\ViewHelpers\Event;

use DateTimeImmutable;
use Doctrine\DBAL\Exception;
use Psr\Http\Message\ServerRequestInterface;
use Tollwerk\TwBase\ViewHelpers\TypedArguments;
use Tollwerk\TwEvents\Call\Call;
use Tollwerk\TwEvents\Call\Calls;
use Tollwerk\TwEvents\Domain\LocalTime;
use Tollwerk\TwEvents\Domain\Model\Event;
use Tollwerk\TwEvents\Page\RecordUris;
use TYPO3\CMS\Core\Cache\CacheDataCollector;
use TYPO3\CMS\Core\Routing\InvalidRouteArgumentsException;
use TYPO3Fluid\Fluid\Core\ViewHelper\AbstractViewHelper;

/**
 * Open calls of an event with their addresses
 *
 *     <f:for each="{events:event.calls(event: event)}" as="open">
 *         <a href="{open.uri}">…</a>
 *     </f:for>
 *
 * Each item has the call, its address and its end, or NULL without one. The page stays in the cache until a call of
 * the event opens or closes.
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwEvents
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-events
 */
final class CallsViewHelper extends AbstractViewHelper
{
    use TypedArguments;

    /**
     * Constructor
     *
     * @param Calls      $calls      Calls of events
     * @param RecordUris $recordUris Addresses of records
     */
    public function __construct(
        private readonly Calls $calls,
        private readonly RecordUris $recordUris,
    ) {}

    /**
     * Register the arguments
     *
     * @return void
     */
    public function initializeArguments(): void
    {
        $this->registerArgument('event', Event::class, 'Event', true);
    }

    /**
     * Open calls of the event
     *
     * @return list<array{call: Call, uri: string, end: DateTimeImmutable|null}>
     *
     * @throws Exception If the calls or the page of the events cannot be read
     * @throws InvalidRouteArgumentsException If an address cannot be built
     */
    public function render(): array
    {
        $request = $this->request();
        $event = $this->arguments['event'] ?? null;
        if (!$request instanceof ServerRequestInterface || !$event instanceof Event) {
            return [];
        }

        $now = LocalTime::now();
        $open = [];
        $next = null;
        foreach ($this->calls->ofEvent((int) $event->getUid()) as $call) {
            $change = $call->nextChange($now);
            if ($change instanceof DateTimeImmutable && (!$next instanceof DateTimeImmutable || $change < $next)) {
                $next = $change;
            }

            if (!$call->isOpen($now)) {
                continue;
            }

            $uri = $this->recordUris->call($request, $event, $call);
            if ($uri === '') {
                continue;
            }

            $open[] = ['call' => $call, 'uri' => $uri, 'end' => $call->end];
        }

        $cache = $request->getAttribute('frontend.cache.collector');
        if ($next instanceof DateTimeImmutable && $cache instanceof CacheDataCollector) {
            $cache->restrictMaximumLifetime(max(1, $next->getTimestamp() - $now->getTimestamp() + 1));
        }

        return $open;
    }
}
