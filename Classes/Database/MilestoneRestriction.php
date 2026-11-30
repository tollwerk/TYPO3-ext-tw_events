<?php

/**
 * Restriction of content on the page of an event to its points in time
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
use Tollwerk\TwEvents\Domain\LocalTime;
use Tollwerk\TwEvents\Domain\MilestoneTimes;
use TYPO3\CMS\Core\Core\SystemEnvironmentBuilder;
use TYPO3\CMS\Core\Database\Query\Expression\CompositeExpression;
use TYPO3\CMS\Core\Database\Query\Expression\ExpressionBuilder;
use TYPO3\CMS\Core\Database\Query\Restriction\EnforceableQueryRestrictionInterface;
use TYPO3\CMS\Core\Database\Query\Restriction\QueryRestrictionInterface;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Restriction of content on the page of an event to its points in time
 *
 * In the frontend, content on the page of an event shows from the point in time in "tx_twevents_visible_from" until
 * the one in "tx_twevents_visible_until", see MilestoneTimes. An empty field sets no limit, and so does a field on a
 * page without an event. The restriction is enforced: Content areas of containers fetch their children without the
 * default restrictions, and they must not show content before its time either. In the backend it restricts nothing.
 *
 * TYPO3 creates the restriction for every query, also before the container of services exists, so it reads the
 * points in time only when it restricts content in the frontend.
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwEvents
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-events
 */
final readonly class MilestoneRestriction implements QueryRestrictionInterface, EnforceableQueryRestrictionInterface
{
    /**
     * Table of the content
     *
     * @var string
     */
    private const string TABLE = 'tt_content';

    /**
     * Whether removing all restrictions keeps this one
     *
     * @return boolean Always
     */
    #[Override]
    public function isEnforced(): bool
    {
        return true;
    }

    /**
     * Limit content in the frontend to the points in time of the event on its page
     *
     * @param array<mixed>      $queriedTables     Tables of the query by alias
     * @param ExpressionBuilder $expressionBuilder Builder of the expression
     *
     * @return CompositeExpression Constraints
     *
     * @throws DBALException            If the points in time cannot be read
     * @throws InvalidArgumentException If TYPO3 cannot create the reader of the points in time
     */
    #[Override]
    public function buildExpression(array $queriedTables, ExpressionBuilder $expressionBuilder): CompositeExpression
    {
        $aliases = array_keys($queriedTables, self::TABLE, true);
        $request = $aliases === [] ? null : $this->frontendRequest();
        if (!$request instanceof ServerRequestInterface) {
            return $expressionBuilder->and();
        }

        $times = GeneralUtility::makeInstance(MilestoneTimes::class);
        $pages = $times->pages($request);
        if ($pages === []) {
            return $expressionBuilder->and();
        }

        $now = LocalTime::now();
        $reached = [];
        foreach ($pages as $page) {
            $reached[$page] = array_map($expressionBuilder->literal(...), $times->reached($request, $page, $now));
        }

        $constraints = [];
        foreach ($aliases as $alias) {
            $constraints[] = $this->field($expressionBuilder, (string) $alias, 'from', $reached, true);
            $constraints[] = $this->field($expressionBuilder, (string) $alias, 'until', $reached, false);
        }

        return $expressionBuilder->and(...$constraints);
    }

    /**
     * Constraint of one visibility field: no limit, a page without an event, or a point in time that is reached or not
     *
     * @param ExpressionBuilder            $expressionBuilder Builder of the expression
     * @param string                       $alias             Alias of the content table
     * @param string                       $edge              "from" or "until"
     * @param array<integer, list<string>> $reached           Quoted points in time that each event has reached, by page
     * @param boolean                      $shown             Whether reaching the point in time shows the content
     *
     * @return CompositeExpression Constraint
     *
     * @throws DBALException If the database cannot quote a value
     */
    private function field(
        ExpressionBuilder $expressionBuilder,
        string $alias,
        string $edge,
        array $reached,
        bool $shown,
    ): CompositeExpression {
        $field = $alias . '.tx_twevents_visible_' . $edge;
        $pid = $alias . '.pid';
        $alternatives = [
            $expressionBuilder->eq($field, $expressionBuilder->literal('')),
            $expressionBuilder->notIn($pid, array_map(strval(...), array_keys($reached))),
        ];
        foreach ($reached as $page => $points) {
            if ($points === []) {
                // Nothing reached: content shown from a point in time stays hidden, content hidden at one shows
                if (!$shown) {
                    $alternatives[] = $expressionBuilder->eq($pid, $page);
                }

                continue;
            }

            $alternatives[] = $expressionBuilder->and(
                $expressionBuilder->eq($pid, $page),
                $shown ? $expressionBuilder->in($field, $points) : $expressionBuilder->notIn($field, $points),
            );
        }

        return $expressionBuilder->or(...$alternatives);
    }

    /**
     * The current request, if it is one of the frontend
     *
     * @return ServerRequestInterface|null Request, or NULL outside the frontend
     */
    private function frontendRequest(): ?ServerRequestInterface
    {
        $request = $GLOBALS['TYPO3_REQUEST'] ?? null;
        $type = $request instanceof ServerRequestInterface ? $request->getAttribute('applicationType') : null;

        return \is_int($type) && ($type & SystemEnvironmentBuilder::REQUESTTYPE_FE) !== 0 ? $request : null;
    }
}
