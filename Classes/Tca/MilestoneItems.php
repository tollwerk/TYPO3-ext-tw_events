<?php

/**
 * Points in time to choose from for the visibility of content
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

use Doctrine\DBAL\Exception as DBALException;
use Tollwerk\TwEvents\Domain\MilestoneKind;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\Query\Restriction\DeletedRestriction;
use TYPO3\CMS\Core\Localization\LanguageService;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;

/**
 * Points in time to choose from for the visibility of content
 *
 * Content on the page of an event shows from one point in time of the event until another. Each point in time offers
 * its start and, if it lasts, its end: the event itself, the kinds every event can have and the points in time of
 * their own that the event on this page has. A value names the kind, not a record, so that a copied page keeps its
 * visibility at the next event; only a point in time of its own names its record. On the page of an event, the
 * labels show when each point in time is, or that the event does not have it.
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwEvents
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-events
 */
final readonly class MilestoneItems
{
    /**
     * Name of the event itself among the points in time
     *
     * @var string
     */
    public const string EVENT = 'event';

    /**
     * Prefix of a point in time of its own, followed by the uid of its record
     *
     * @var string
     */
    public const string CUSTOM = 'custom-';

    /**
     * Labels of the field
     *
     * @var string
     */
    private const string LABELS = 'tw_events.db:tt_content.tx_twevents_visibility.';

    /**
     * Constructor
     *
     * @param ConnectionPool         $connectionPool Database
     * @param LanguageServiceFactory $languages      Languages of the backend
     */
    public function __construct(private ConnectionPool $connectionPool, private LanguageServiceFactory $languages) {}

    /**
     * Add the start and end of every point in time to the items of the field
     *
     * @param array{items: list<array<string, mixed>>, effectivePid?: integer|string} $params Items processor parameters
     *
     * @return void
     *
     * @throws DBALException If the event of the page cannot be read
     */
    public function addItems(array &$params): void
    {
        $event = $this->eventOnPage((int) ($params['effectivePid'] ?? 0));
        $onEvent = $event !== null;
        $milestones = $event === null ? [] : $this->milestones($event['uid']);

        $this->addPoint($params, self::EVENT, $this->label('event'), $event, $onEvent, true);
        foreach (MilestoneKind::cases() as $kind) {
            if ($kind === MilestoneKind::Custom) {
                continue;
            }

            $milestone = array_find($milestones, static fn(array $row): bool => $row['kind'] === $kind->value);
            $label = $this->language()->sL($kind->label());
            $this->addPoint($params, $kind->value, $label, $milestone, $onEvent, $kind->hasEnd());
        }

        foreach ($milestones as $milestone) {
            if ($milestone['kind'] !== MilestoneKind::Custom->value) {
                continue;
            }

            $name = self::CUSTOM . $milestone['uid'];
            $this->addPoint($params, $name, $milestone['title'], $milestone, true, true);
        }
    }

    /**
     * Add the start and, if it lasts, the end of a point in time as a group of items
     *
     * @param array{items: list<array<string, mixed>>}         $params  Parameters of the items processor
     * @param string                                           $name    Name of the point in time in the value
     * @param string                                           $label   Label of the point in time
     * @param array{start: string|null, end: string|null}|null $times   Start and end, NULL if the event lacks it
     * @param boolean                                          $onEvent Whether the page belongs to an event
     * @param boolean                                          $lasts   Whether the point in time has an end
     *
     * @return void
     */
    private function addPoint(
        array &$params,
        string $name,
        string $label,
        ?array $times,
        bool $onEvent,
        bool $lasts,
    ): void {
        $start = $this->edge('start', $times['start'] ?? null, $onEvent);
        $params['items'][] = ['label' => $label, 'value' => '--div--'];
        $params['items'][] = ['label' => $start, 'value' => $name . '.start'];
        if (!$lasts) {
            return;
        }

        $end = $this->edge('end', $times['end'] ?? null, $onEvent);
        $params['items'][] = ['label' => $end, 'value' => $name . '.end'];
    }

    /**
     * Label of the start or end of a point in time, with its time on the page of an event
     *
     * @param string      $edge    "start" or "end"
     * @param string|null $time    Local time at the event, or NULL if the event lacks it
     * @param boolean     $onEvent Whether the page belongs to an event
     *
     * @return string Label
     */
    private function edge(string $edge, ?string $time, bool $onEvent): string
    {
        $label = $this->label($edge);
        if (!$onEvent) {
            return $label;
        }

        return \sprintf('%s (%s)', $label, $time ?? $this->label('unset'));
    }

    /**
     * Event in the default language whose page this is
     *
     * @param integer $pid Uid of the page
     *
     * @return array{uid: integer, start: string|null, end: string|null}|null Event, or NULL if no event has this page
     *
     * @throws DBALException If the event cannot be read
     */
    private function eventOnPage(int $pid): ?array
    {
        if ($pid <= 0) {
            return null;
        }

        $query = $this->connectionPool->getQueryBuilderForTable('tx_twevents_event');
        $query->getRestrictions()->removeAll()->add(new DeletedRestriction());
        $row = $query->select('uid', 'start', 'end')->from('tx_twevents_event')
            ->where(
                $query->expr()->eq('page', $query->createNamedParameter($pid, Connection::PARAM_INT)),
                $query->expr()->eq('sys_language_uid', $query->createNamedParameter(0, Connection::PARAM_INT)),
            )
            ->setMaxResults(1)
            ->executeQuery()
            ->fetchAssociative();
        if ($row === false) {
            return null;
        }

        return [
            'uid' => self::int($row['uid'] ?? 0),
            'start' => self::time($row['start'] ?? null),
            'end' => self::time($row['end'] ?? null),
        ];
    }

    /**
     * Points in time of an event in the default language, ordered by start
     *
     * @param integer $event Uid of the event
     *
     * @return list<array{uid: integer, kind: string, title: string, start: string|null, end: string|null}> Records
     *
     * @throws DBALException If they cannot be read
     */
    private function milestones(int $event): array
    {
        $query = $this->connectionPool->getQueryBuilderForTable('tx_twevents_milestone');
        $query->getRestrictions()->removeAll()->add(new DeletedRestriction());
        $rows = $query->select('uid', 'kind', 'title', 'start', 'end')->from('tx_twevents_milestone')
            ->where(
                $query->expr()->eq('event', $query->createNamedParameter($event, Connection::PARAM_INT)),
                $query->expr()->eq('sys_language_uid', $query->createNamedParameter(0, Connection::PARAM_INT)),
            )
            ->orderBy('start')
            ->executeQuery()
            ->fetchAllAssociative();

        return array_map(static fn(array $row): array => [
            'uid' => self::int($row['uid'] ?? 0),
            'kind' => \is_string($row['kind'] ?? null) ? $row['kind'] : '',
            'title' => \is_string($row['title'] ?? null) ? $row['title'] : '',
            'start' => self::time($row['start'] ?? null),
            'end' => self::time($row['end'] ?? null),
        ], $rows);
    }

    /**
     * Integer from a database value
     *
     * @param mixed $value Value
     *
     * @return integer Integer, 0 if the value is none
     */
    private static function int(mixed $value): int
    {
        return is_numeric($value) ? (int) $value : 0;
    }

    /**
     * Local time without seconds from a database value
     *
     * @param mixed $value Value of a datetime column
     *
     * @return string|null Time as "Y-m-d H:i", or NULL if there is none
     */
    private static function time(mixed $value): ?string
    {
        return \is_string($value) && $value !== '' ? substr($value, 0, 16) : null;
    }

    /**
     * Translated label of the field
     *
     * @param string $key Key below the labels of the field
     *
     * @return string Label
     */
    private function label(string $key): string
    {
        return $this->language()->sL(self::LABELS . $key);
    }

    /**
     * Language of the backend user, or English where DataHandler checks a value without one
     *
     * @return LanguageService Language
     */
    private function language(): LanguageService
    {
        $language = $GLOBALS['LANG'] ?? null;

        return $language instanceof LanguageService ? $language : $this->languages->create('default');
    }
}
