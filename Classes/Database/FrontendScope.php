<?php

/**
 * The request of the frontend that restrictions of tw-events apply to, with its time and visibility
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwEvents
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-events
 */

declare(strict_types=1);

namespace Tollwerk\TwEvents\Database;

use DateTimeImmutable;
use Psr\Http\Message\ServerRequestInterface;
use Tollwerk\TwEvents\Domain\LocalTime;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Context\Exception\AspectNotFoundException;
use TYPO3\CMS\Core\Core\SystemEnvironmentBuilder;

/**
 * The request of the frontend that restrictions of tw-events apply to, with its time and visibility
 *
 * TYPO3 creates query restrictions for every query, also before the container of services exists, so they take no
 * services and fetch this one only once they restrict a table of their own.
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwEvents
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-events
 */
final readonly class FrontendScope
{
    /**
     * Constructor
     *
     * @param Context $context Context of the request
     */
    public function __construct(private Context $context) {}

    /**
     * The current request, if it is one of the frontend
     *
     * @return ServerRequestInterface|null Request, or NULL outside the frontend
     */
    public function request(): ?ServerRequestInterface
    {
        $request = $GLOBALS['TYPO3_REQUEST'] ?? null;
        $type = $request instanceof ServerRequestInterface ? $request->getAttribute('applicationType') : null;

        return \is_int($type) && ($type & SystemEnvironmentBuilder::REQUESTTYPE_FE) !== 0 ? $request : null;
    }

    /**
     * Whether the preview shows hidden records or hidden pages
     *
     * @param boolean $pages Whether to ask for pages instead of records
     *
     * @return boolean
     *
     * @throws AspectNotFoundException If the context has no visibility
     */
    public function showsHidden(bool $pages): bool
    {
        $property = $pages ? 'includeHiddenPages' : 'includeHiddenContent';

        return $this->context->getPropertyFromAspect('visibility', $property) === true;
    }

    /**
     * The time of the request, which the preview can simulate
     *
     * @return DateTimeImmutable
     */
    public function now(): DateTimeImmutable
    {
        return LocalTime::now();
    }
}
