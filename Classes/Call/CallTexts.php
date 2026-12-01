<?php

/**
 * Texts of a call from its template, with the dates of its event and of the call
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwEvents
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-events
 */

declare(strict_types=1);

namespace Tollwerk\TwEvents\Call;

use DateTimeImmutable;
use Doctrine\DBAL\Exception as DBALException;
use Psr\Http\Message\ServerRequestInterface;
use Tollwerk\TwEvents\Domain\DateFormatter;
use Tollwerk\TwEvents\Domain\Model\Event;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\Query\Restriction\DeletedRestriction;
use TYPO3\CMS\Core\Site\Entity\SiteLanguage;

/**
 * Texts of a call from its template, with the dates of its event and of the call
 *
 * The information of a template names the dates of each event through placeholders: {event.title}, {event.start}
 * and {event.end} as dates, {call.start} and {call.end} as date and time. A template without a translation into the
 * language of the page shows its text in the default language.
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwEvents
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-events
 */
final readonly class CallTexts
{
    /**
     * Table of the templates
     *
     * @var string
     */
    private const string TABLE = 'tx_twevents_call_template';

    /**
     * Constructor
     *
     * @param ConnectionPool $connectionPool Database
     * @param DateFormatter  $dateFormatter  Formats dates
     */
    public function __construct(
        private ConnectionPool $connectionPool,
        private DateFormatter $dateFormatter,
    ) {}

    /**
     * Information about a call, as HTML, with the placeholders replaced
     *
     * @param Call                   $call    Call
     * @param Event                  $event   Its event
     * @param ServerRequestInterface $request Request with the language of the page
     *
     * @return string
     *
     * @throws DBALException If the template cannot be read
     */
    public function description(Call $call, Event $event, ServerRequestInterface $request): string
    {
        $language = $request->getAttribute('language');
        $language = ($language instanceof SiteLanguage) ? $language->getLanguageId() : 0;
        $description = $this->translated($call->template, $language) ?? $this->translated($call->template, 0) ?? '';

        $values = [
            '{event.title}' => $event->getTitle(),
            '{event.start}' => $this->date($event->getStartDate(), false, $request),
            '{event.end}' => $this->date($event->getEndDate() ?? $event->getStartDate(), false, $request),
            '{call.start}' => $this->date($call->start, true, $request),
            '{call.end}' => $this->date($call->end, true, $request),
        ];

        return strtr($description, array_map(htmlspecialchars(...), $values));
    }

    /**
     * The information of a template in a language
     *
     * @param integer $template Uid of the template in the default language
     * @param integer $language Uid of the language
     *
     * @return string|null Information, or NULL without a template in the language
     *
     * @throws DBALException If the template cannot be read
     */
    private function translated(int $template, int $language): ?string
    {
        $query = $this->connectionPool->getQueryBuilderForTable(self::TABLE);
        $query->getRestrictions()->removeAll()->add(new DeletedRestriction());
        $column = $language === 0 ? 'uid' : 'l10n_parent';
        $description = $query->select('description')->from(self::TABLE)
            ->where(
                $query->expr()->eq($column, $query->createNamedParameter($template, Connection::PARAM_INT)),
                $query->expr()->eq('sys_language_uid', $query->createNamedParameter($language, Connection::PARAM_INT)),
            )
            ->executeQuery()
            ->fetchOne();

        return \is_string($description) ? $description : null;
    }

    /**
     * A formatted date, with its time if wanted
     *
     * @param DateTimeImmutable|null $date    Date
     * @param boolean                $time    Whether to add the time
     * @param ServerRequestInterface $request Request with the language of the page
     *
     * @return string Formatted date, or an empty string without one
     */
    private function date(?DateTimeImmutable $date, bool $time, ServerRequestInterface $request): string
    {
        if (!$date instanceof DateTimeImmutable) {
            return '';
        }

        $formatted = $this->dateFormatter->format($date, 'date', $request);

        return $time ? $formatted . ', ' . $this->dateFormatter->format($date, 'time', $request) : $formatted;
    }
}
