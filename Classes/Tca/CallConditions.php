<?php

/**
 * Conditions of fields of calls for proposals
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwEvents
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-events
 */

declare(strict_types=1);

namespace Tollwerk\TwEvents\Tca;

namespace Tollwerk\TwEvents\Tca;

use Doctrine\DBAL\Exception as DBALException;
use Tollwerk\TwEvents\Domain\CallKind;
use Tollwerk\TwEvents\Domain\CallSelection;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;

/**
 * Conditions of fields of calls for proposals
 *
 * A call takes its kind and selection from its template, so the form of the call asks the template whether it needs
 * a jury and whether it may offer remote participation.
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwEvents
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-events
 */
final readonly class CallConditions
{
    /**
     * Constructor
     *
     * @param ConnectionPool $connectionPool Database
     */
    public function __construct(private ConnectionPool $connectionPool) {}

    /**
     * Whether the template of the call selects anonymously, with a jury
     *
     * @param array<mixed> $params Condition with the record of the call
     *
     * @return boolean
     *
     * @throws DBALException If the template cannot be read
     */
    public function isAnonymous(array $params): bool
    {
        return $this->template($params, 'selection') === CallSelection::Anonymous->value;
    }

    /**
     * Whether the template of the call asks for workshops
     *
     * @param array<mixed> $params Condition with the record of the call
     *
     * @return boolean
     *
     * @throws DBALException If the template cannot be read
     */
    public function isForWorkshops(array $params): bool
    {
        return $this->template($params, 'kind') === CallKind::Workshop->value;
    }

    /**
     * A value of the template of the call
     *
     * @param array<mixed> $params Condition with the record of the call
     * @param string       $column Column of the template
     *
     * @return mixed Value, or NULL without a template
     *
     * @throws DBALException If the template cannot be read
     */
    private function template(array $params, string $column): mixed
    {
        $record = \is_array($params['record'] ?? null) ? $params['record'] : [];
        $template = $record['template'] ?? 0;
        // FormEngine gives a selected value as a list
        $template = \is_array($template) ? reset($template) : $template;
        if (!is_numeric($template) || (int) $template <= 0) {
            return null;
        }

        $query = $this->connectionPool->getQueryBuilderForTable('tx_twevents_call_template');
        $value = $query->select($column)->from('tx_twevents_call_template')
            ->where($query->expr()->eq('uid', $query->createNamedParameter((int) $template, Connection::PARAM_INT)))
            ->executeQuery()
            ->fetchOne();

        return $value === false ? null : $value;
    }
}
