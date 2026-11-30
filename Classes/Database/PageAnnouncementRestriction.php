<?php

/**
 * Restriction of the pages of events to the time after their announcement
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

use Doctrine\DBAL\Exception as DBALException;
use InvalidArgumentException;
use Override;
use Psr\Http\Message\ServerRequestInterface;
use Tollwerk\TwEvents\Domain\MilestoneTimes;
use TYPO3\CMS\Core\Context\Exception\AspectNotFoundException;
use TYPO3\CMS\Core\Database\Query\Expression\CompositeExpression;
use TYPO3\CMS\Core\Database\Query\Expression\ExpressionBuilder;
use TYPO3\CMS\Core\Database\Query\Restriction\QueryRestrictionInterface;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Restriction of the pages of events to the time after their announcement
 *
 * In the frontend, the page of an event with an announcement among its named points in time shows in no menu and no
 * sitemap before it; UnannouncedPages answers its address. A preview that shows hidden pages shows it, one with a
 * simulated time shows it as at that time.
 *
 * As the restriction for hidden pages, queries can remove it, so the rootline and the resolution of addresses stay as
 * TYPO3 builds them. TYPO3 creates it for every query, also before the container of services exists, so it fetches
 * its services only when it restricts pages, see FrontendScope.
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwEvents
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-events
 */
final readonly class PageAnnouncementRestriction implements QueryRestrictionInterface
{
    /**
     * Table of the pages
     *
     * @var string
     */
    private const string TABLE = 'pages';

    /**
     * Leave out the pages of events that are not announced yet in the frontend
     *
     * @param array<mixed>      $queriedTables     Tables of the query by alias
     * @param ExpressionBuilder $expressionBuilder Builder of the expression
     *
     * @return CompositeExpression Constraints
     *
     * @throws AspectNotFoundException  If the context has no visibility
     * @throws DBALException            If the pages of the events cannot be read
     * @throws InvalidArgumentException If TYPO3 cannot create the services
     */
    #[Override]
    public function buildExpression(array $queriedTables, ExpressionBuilder $expressionBuilder): CompositeExpression
    {
        $aliases = array_keys($queriedTables, self::TABLE, true);
        $scope = $aliases === [] ? null : GeneralUtility::makeInstance(FrontendScope::class);
        $request = $scope?->request();
        $restricts = $scope instanceof FrontendScope && $request instanceof ServerRequestInterface;
        if (!$restricts || $scope->showsHidden(true)) {
            return $expressionBuilder->and();
        }

        $unannounced = GeneralUtility::makeInstance(MilestoneTimes::class)->unannounced($request, $scope->now());
        $constraints = [];
        foreach ($unannounced === [] ? [] : $aliases as $alias) {
            $constraints[] = $expressionBuilder->notIn($alias . '.uid', $unannounced);
            $constraints[] = $expressionBuilder->notIn($alias . '.l10n_parent', $unannounced);
        }

        return $expressionBuilder->and(...$constraints);
    }
}
