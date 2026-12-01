<?php

/**
 * The own proposals of a person on the account page, where the person confirms or declines a selection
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
use DateTimeZone;
use Doctrine\DBAL\Exception as DBALException;
use InvalidArgumentException;
use Psr\Http\Message\ServerRequestInterface;
use Throwable;
use Tollwerk\TwAccounts\Event\AccountPart;
use Tollwerk\TwAccounts\Event\AccountPartsEvent;
use Tollwerk\TwAccounts\Person\Accounts;
use Tollwerk\TwEvents\Domain\LocalTime;
use Tollwerk\TwEvents\Domain\Model\Event;
use Tollwerk\TwEvents\Domain\Repository\EventRepository;
use Tollwerk\TwEvents\Page\RecordUris;
use TYPO3\CMS\Core\Attribute\AsEventListener;
use TYPO3\CMS\Core\Http\RedirectResponse;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Site\Entity\SiteLanguage;
use TYPO3\CMS\Core\View\ViewFactoryData;
use TYPO3\CMS\Core\View\ViewFactoryInterface;
use TYPO3\CMS\Frontend\Authentication\FrontendUserAuthentication;

/**
 * The own proposals of a person on the account page, where the person confirms or declines a selection
 *
 * The part lists the proposals the person submitted or speaks along in, with their call, their event, their status
 * and a link to the page of the call, where the person changes, withdraws or steps back. The person who submitted a
 * selected proposal confirms it here until the deadline, or declines it after a question. Once its event is over, a
 * proposal is no longer listed; it stays in the database. Without a proposal, there is no part.
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwEvents
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-events
 */
#[AsEventListener]
final readonly class AccountProposals
{
    /**
     * Namespace of the fields
     *
     * @var string
     */
    public const string PREFIX = 'tx_twevents_account';

    /**
     * Key of the session data that names the answer that just succeeded
     *
     * @var string
     */
    private const string DONE = 'tw_events.account.done';

    /**
     * Constructor
     *
     * @param Proposals              $proposals              Proposals
     * @param Calls                  $calls                  Calls
     * @param Selection              $selection              Selection, for the answers
     * @param EventRepository        $eventRepository        Events, for their titles
     * @param RecordUris             $recordUris             Addresses of the calls
     * @param ViewFactoryInterface   $viewFactory            Views
     * @param LanguageServiceFactory $languageServiceFactory Labels, for the heading
     */
    public function __construct(
        private Proposals $proposals,
        private Calls $calls,
        private Selection $selection,
        private EventRepository $eventRepository,
        private RecordUris $recordUris,
        private ViewFactoryInterface $viewFactory,
        private LanguageServiceFactory $languageServiceFactory,
    ) {}

    /**
     * Answer a selection, or add the part with the own proposals
     *
     * @param AccountPartsEvent $event Event of the account page
     *
     * @return void
     *
     * @throws DBALException If the proposals cannot be read or written
     * @throws InvalidArgumentException If the address of the page is invalid
     */
    public function __invoke(AccountPartsEvent $event): void
    {
        $now = LocalTime::now();
        $items = $this->items($event->request, Accounts::uid($event->person), $now);
        $values = $event->request->getParsedBody();
        $values = \is_array($values) && \is_array($values[self::PREFIX] ?? null) ? $values[self::PREFIX] : [];
        $declining = null;
        if ($event->request->getMethod() === 'POST' && $values !== []) {
            $declining = $this->answer($event, $items, $values, $now);
            if ($event->response() instanceof \Psr\Http\Message\ResponseInterface) {
                return;
            }
        }

        $user = $event->request->getAttribute('frontend.user');
        $done = $user instanceof FrontendUserAuthentication ? $user->getSessionData(self::DONE) : null;
        if ($user instanceof FrontendUserAuthentication && $done !== null) {
            $user->setAndSaveSessionData(self::DONE, null);
        }

        if ($items === [] && !\is_string($done)) {
            return;
        }

        $view = $this->viewFactory->create(new ViewFactoryData(
            templateRootPaths: ['EXT:tw_events/Resources/Private/Templates/'],
            request: $event->request,
        ));
        $view->assignMultiple([
            'items' => $items,
            'declining' => $declining,
            'done' => \is_string($done) ? $done : '',
            'prefix' => self::PREFIX,
            'here' => $this->here($event->request),
        ]);
        $event->add(new AccountPart('proposals', $this->heading($event->request), $view->render('Account/Proposals')));
    }

    /**
     * The own proposals whose event is not over, with what the part shows of them
     *
     * @param ServerRequestInterface $request Request of the account page
     * @param integer                $person  Uid of the person
     * @param DateTimeImmutable      $now     Time
     *
     * @return list<array{proposal: Proposal, call: Call, event: string, link: string, answerable: boolean,
     *     until: DateTimeImmutable|null}>
     *
     * @throws DBALException If the proposals or their calls cannot be read
     */
    private function items(ServerRequestInterface $request, int $person, DateTimeImmutable $now): array
    {
        $calls = [];
        $items = [];
        foreach ($person > 0 ? $this->proposals->ofPerson($person) : [] as $proposal) {
            $calls[$proposal->call] ??= $this->calls->find($proposal->call);
            $call = $calls[$proposal->call];
            if (!$call instanceof Call || $call->isEventOver($now)) {
                continue;
            }

            $event = $this->eventRepository->findByUid($call->event);
            $items[] = [
                'proposal' => $proposal,
                'call' => $call,
                'event' => $event instanceof Event ? $event->getTitle() : '',
                'link' => $event instanceof Event ? $this->link($request, $event, $call) : '',
                'answerable' => $proposal->canAnswer($now),
                'until' => $proposal->respondUntil?->setTimezone($call->zone ?? new DateTimeZone('UTC')),
            ];
        }

        return $items;
    }

    /**
     * Confirm a selection, or ask whether to decline it and decline it after the confirmation
     *
     * @param AccountPartsEvent                           $event  Event of the account page
     * @param list<array{proposal: Proposal, call: Call}> $items  Own proposals
     * @param array<mixed>                                $values Values of the form
     * @param DateTimeImmutable                           $now    Time
     *
     * @return Proposal|null The proposal the person wants to decline, to ask first; NULL otherwise
     *
     * @throws DBALException If the proposal cannot be read or written
     * @throws InvalidArgumentException If the address of the page is invalid
     */
    private function answer(AccountPartsEvent $event, array $items, array $values, DateTimeImmutable $now): ?Proposal
    {
        $accept = is_numeric($values['accept'] ?? null) ? (int) $values['accept'] : 0;
        $decline = is_numeric($values['decline'] ?? null) ? (int) $values['decline'] : 0;
        $item = array_find(
            $items,
            static fn(array $one): bool => \in_array($one['proposal']->uid, [$accept, $decline], true),
        );
        if ($item === null || !$item['proposal']->canAnswer($now)) {
            return null;
        }

        $confirm = $accept > 0;
        if (!$confirm && ($values['confirm'] ?? null) !== '1') {
            return $item['proposal'];
        }

        if ($this->selection->answer($item['call'], $item['proposal'], $confirm, $now)) {
            $user = $event->request->getAttribute('frontend.user');
            if ($user instanceof FrontendUserAuthentication) {
                $user->setAndSaveSessionData(self::DONE, $confirm ? 'confirmed' : 'declined');
            }

            $event->respond(new RedirectResponse($this->here($event->request) . '#account-proposals', 303));
        }

        return null;
    }

    /**
     * Address of the page of a call; empty if it cannot be built
     *
     * @param ServerRequestInterface $request Request
     * @param Event                  $event   Event
     * @param Call                   $call    Call
     *
     * @return string
     */
    private function link(ServerRequestInterface $request, Event $event, Call $call): string
    {
        try {
            return $this->recordUris->call($request, $event, $call);
        } catch (Throwable) {
            return '';
        }
    }

    /**
     * Address of the account page, without query and fragment
     *
     * @param ServerRequestInterface $request Request
     *
     * @return string
     *
     * @throws InvalidArgumentException If the address is invalid
     */
    private function here(ServerRequestInterface $request): string
    {
        return (string) $request->getUri()->withQuery('')->withFragment('');
    }

    /**
     * Heading of the part in the language of the page
     *
     * @param ServerRequestInterface $request Request
     *
     * @return string
     */
    private function heading(ServerRequestInterface $request): string
    {
        $language = $request->getAttribute('language');
        $labels = $language instanceof SiteLanguage
            ? $this->languageServiceFactory->createFromSiteLanguage($language)
            : $this->languageServiceFactory->create('en');

        return $labels->sL('tw_events.messages:proposal.heading.own');
    }
}
