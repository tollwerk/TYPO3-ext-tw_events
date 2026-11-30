<?php

/**
 * Restriction of events to the time after their announcement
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

use InvalidArgumentException;
use Override;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Core\Context\Exception\AspectNotFoundException;
use TYPO3\CMS\Core\Database\Query\Expression\CompositeExpression;
use TYPO3\CMS\Core\Database\Query\Expression\ExpressionBuilder;
use TYPO3\CMS\Core\Database\Query\Restriction\EnforceableQueryRestrictionInterface;
use TYPO3\CMS\Core\Database\Query\Restriction\QueryRestrictionInterface;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Restriction of events to the time after their announcement
 *
 * In the frontend, an event with an announcement among its named points in time shows nowhere before it: not in
 * lists, not under its address, and neither do the sessions, participations and people whose queries join it. A
 * preview that shows hidden records shows it, one with a simulated time shows it as at that time.
 *
 * Extbase removes all restrictions that queries can remove and adds its own, so queries cannot remove this one; those
 * that need every event, such as for the points in time, remove it by its type. TYPO3 creates it for every query, also
 * before the container of services exists, so it fetches its services only when it restricts events, see
 * FrontendScope.
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwEvents
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-events
 */
final readonly class EventAnnouncementRestriction implements
    QueryRestrictionInterface,
    EnforceableQueryRestrictionInterface
{
    /**
     * Table of the events
     *
     * @var string
     */
    private const string TABLE = 'tx_twevents_event';

    /**
     * Whether queries keep the restriction when they remove all others
     *
     * @return boolean
     */
    #[Override]
    public function isEnforced(): bool
    {
        return true;
    }

    /**
     * Leave out events that are not announced yet in the frontend
     *
     * @param array<mixed>      $queriedTables     Tables of the query by alias
     * @param ExpressionBuilder $expressionBuilder Builder of the expression
     *
     * @return CompositeExpression Constraints
     *
     * @throws AspectNotFoundException  If the context has no visibility
     * @throws InvalidArgumentException If TYPO3 cannot create the services
     */
    #[Override]
    public function buildExpression(array $queriedTables, ExpressionBuilder $expressionBuilder): CompositeExpression
    {
        $aliases = array_keys($queriedTables, self::TABLE, true);
        $scope = $aliases === [] ? null : GeneralUtility::makeInstance(FrontendScope::class);
        $request = $scope?->request();
        $restricts = $scope instanceof FrontendScope && $request instanceof ServerRequestInterface;
        if (!$restricts || $scope->showsHidden(false)) {
            return $expressionBuilder->and();
        }

        $now = $scope->now()->getTimestamp();
        $constraints = [];
        foreach ($aliases as $alias) {
            $constraints[] = $expressionBuilder->lte($alias . '.announce_at', $now);
        }

        return $expressionBuilder->and(...$constraints);
    }
}
