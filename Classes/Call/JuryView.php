<?php

/**
 * What the page of the jury shows of a call and of its proposals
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
use InvalidArgumentException;
use Psr\Http\Message\ServerRequestInterface;
use RuntimeException;
use Tollwerk\TwEvents\Domain\Model\Event;
use Tollwerk\TwEvents\Domain\Repository\EventRepository;
use TYPO3\CMS\Core\Localization\LanguageService;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Site\Entity\SiteLanguage;

/**
 * What the page of the jury shows of a call and of its proposals
 *
 * A member sees only the own ratings until they finish, and the ratings of all from then on; the lead, if not a
 * member, sees how many members finished until the meeting. In the meeting, everyone sees the ranking with the
 * ratings of all; once the jury is closed, only the order of the titles.
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwEvents
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-events
 */
final readonly class JuryView
{
    /**
     * Steps of the map per axis, from the lowest mean to the highest in halves
     *
     * @var integer
     */
    private const int STEPS = 2 * (Rating::HIGHEST - Rating::LOWEST);

    /**
     * Translations
     *
     * @var string
     */
    private const string LABELS = 'tw_events.messages:';

    /**
     * Constructor
     *
     * @param Jury                   $jury                   Jury
     * @param CallTexts              $texts                  Texts of the templates of calls
     * @param EventRepository        $eventRepository        Events, for their titles
     * @param LanguageServiceFactory $languageServiceFactory Labels in the language of the request, for numbers
     */
    public function __construct(
        private Jury $jury,
        private CallTexts $texts,
        private EventRepository $eventRepository,
        private LanguageServiceFactory $languageServiceFactory,
    ) {}

    /**
     * Calls of a jury with their events and phases
     *
     * @param list<Call>        $calls Calls
     * @param DateTimeImmutable $now   Time
     *
     * @return list<array{call: Call, event: string, phase: string}>
     */
    public function calls(array $calls, DateTimeImmutable $now): array
    {
        return array_map(fn(Call $call): array => [
            'call' => $call,
            'event' => $this->event($call),
            'phase' => $call->juryPhase($now)->value,
        ], $calls);
    }

    /**
     * A call as a person of its jury sees it
     *
     * @param Call                   $call    Call
     * @param integer                $person  Uid of the person
     * @param boolean                $member  Whether the person is a member of the jury
     * @param DateTimeImmutable      $now     Time
     * @param ServerRequestInterface $request Request, for the language of the axes
     *
     * @return array<string, mixed>
     *
     * @throws DBALException If the jury cannot be read
     * @throws InvalidArgumentException If the group of the jury cannot be searched for
     * @throws RuntimeException If the database cannot search the lists of groups
     */
    public function call(
        Call $call,
        int $person,
        bool $member,
        DateTimeImmutable $now,
        ServerRequestInterface $request,
    ): array {
        $phase = $call->juryPhase($now);
        $finished = $member && $this->jury->hasFinished($call, $person);
        $all = $finished || \in_array($phase, [JuryPhase::Meeting, JuryPhase::Decided], true);
        $ranking = $member || $all ? $this->jury->ranking($call, $person, $all, $now) : [];
        $labels = $this->labels($request);
        $axes = $this->axes($call, $request, $labels);
        $separator = $labels->sL(self::LABELS . 'jury.decimal');
        $separator = $separator === '' ? '.' : $separator;
        $rows = [];
        foreach ($ranking as $index => $entry) {
            $rows[] = [
                'place' => $index + 1,
                'proposal' => $entry['proposal'],
                'own' => $entry['own'],
                'mean' => $this->number($entry['mean'], $separator),
                'x' => $this->number($entry['x'], $separator),
                'y' => $this->number($entry['y'], $separator),
                'lowest' => $entry['lowest'],
                'highest' => $entry['highest'],
                'count' => $entry['count'],
                'first' => $index === 0,
                'last' => $index === \count($ranking) - 1,
            ];
        }

        return [
            'call' => $call,
            'event' => $this->event($call),
            'phase' => $phase->value,
            'member' => $member,
            'finished' => $finished,
            'rating' => $member && $phase === JuryPhase::Rating && !$finished,
            'all' => $all,
            'ranking' => $rows,
            'rated' => \count(array_filter($rows, static fn(array $row): bool => $row['own'] instanceof Rating)),
            'axes' => $axes,
            'mapped' => $all,
            'points' => $all ? $this->points($rows, $ranking) : [],
            'members' => \count($this->jury->members($call)),
            'ready' => \count($this->jury->finished($call)),
        ];
    }

    /**
     * A proposal of a call as a person of its jury sees it, with its neighbours in the order of submission
     *
     * @param array<string, mixed> $view     View of the call, see call()
     * @param integer              $proposal Uid of the proposal
     * @param integer              $person   Uid of the person
     *
     * @return array<string, mixed>|null View, or NULL if the call has no such proposal
     *
     * @throws DBALException If the jury cannot be read
     */
    public function proposal(array $view, int $proposal, int $person): ?array
    {
        $call = $view['call'] ?? null;
        if (!$call instanceof Call) {
            return null;
        }

        $proposals = $this->jury->proposals($call);
        $uids = array_map(static fn(Proposal $one): int => $one->uid, $proposals);
        $index = array_search($proposal, $uids, true);
        if (!\is_int($index)) {
            return null;
        }

        $shown = $proposals[$index] ?? null;
        if (!$shown instanceof Proposal) {
            return null;
        }

        return [
            'proposal' => $shown,
            'own' => $this->jury->rating($shown->uid, $person),
            'notes' => ($view['all'] ?? false) === true ? $this->jury->notes($shown) : [],
            'previous' => $uids[$index - 1] ?? 0,
            'next' => $uids[$index + 1] ?? 0,
            'position' => $index + 1,
            'total' => \count($uids),
        ];
    }

    /**
     * Points of the map: the rated proposals by the means of their placements
     *
     * @param list<array<string, mixed>>                                    $rows    Rows of the ranking
     * @param list<array{x: float|null, y: float|null, proposal: Proposal}> $ranking Ranking
     *
     * @return list<array{place: integer, title: string, x: string, y: string, left: integer, top: integer}>
     */
    private function points(array $rows, array $ranking): array
    {
        $points = [];
        foreach ($ranking as $index => $entry) {
            if ($entry['x'] === null || $entry['y'] === null) {
                continue;
            }

            $points[] = [
                'place' => $index + 1,
                'title' => $entry['proposal']->data->title,
                'x' => \is_string($rows[$index]['x'] ?? null) ? $rows[$index]['x'] : '',
                'y' => \is_string($rows[$index]['y'] ?? null) ? $rows[$index]['y'] : '',
                'left' => $this->step($entry['x']),
                'top' => $this->step($entry['y']),
            ];
        }

        return $points;
    }

    /**
     * The step of a mean on an axis of the map
     *
     * @param float $mean Mean
     *
     * @return integer From 0 at the lowest to STEPS at the highest
     */
    private function step(float $mean): int
    {
        return max(0, min(self::STEPS, (int) round(($mean - Rating::LOWEST) * 2)));
    }

    /**
     * A mean as text with at most one decimal
     *
     * @param float|null $mean      Mean; NULL without ratings
     * @param string     $separator Decimal separator
     *
     * @return string
     */
    private function number(?float $mean, string $separator): string
    {
        $text = $mean === null ? '' : number_format($mean, 1, $separator, '');

        return str_ends_with($text, $separator . '0') ? substr($text, 0, -1 - \strlen($separator)) : $text;
    }

    /**
     * Words at the ends of the axes, with general words where the template has none
     *
     * @param Call                   $call    Call
     * @param ServerRequestInterface $request Request, for the language
     * @param LanguageService        $labels  Labels in the language of the request
     *
     * @return array{xFrom: string, xTo: string, yFrom: string, yTo: string}
     *
     * @throws DBALException If the template cannot be read
     */
    private function axes(Call $call, ServerRequestInterface $request, LanguageService $labels): array
    {
        $axes = $this->texts->axes($call, $request);
        foreach (['xFrom' => 'x.from', 'xTo' => 'x.to', 'yFrom' => 'y.from', 'yTo' => 'y.to'] as $end => $key) {
            if (trim($axes[$end]) !== '') {
                continue;
            }

            $axes[$end] = $labels->sL(self::LABELS . 'jury.axis.' . $key);
        }

        return $axes;
    }

    /**
     * Labels in the language of a request
     *
     * @param ServerRequestInterface $request Request
     *
     * @return LanguageService
     */
    private function labels(ServerRequestInterface $request): LanguageService
    {
        $language = $request->getAttribute('language');

        return $language instanceof SiteLanguage
            ? $this->languageServiceFactory->createFromSiteLanguage($language)
            : $this->languageServiceFactory->create('en');
    }

    /**
     * Title of the event of a call
     *
     * @param Call $call Call
     *
     * @return string
     */
    private function event(Call $call): string
    {
        $event = $this->eventRepository->findByUid($call->event);

        return $event instanceof Event ? $event->getTitle() : '';
    }
}
