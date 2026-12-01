<?php

/**
 * Mails about the selection of a proposal, to its people and to the editors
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
use Psr\Http\Message\ServerRequestInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Mime\Address;
use Throwable;
use Tollwerk\TwAccounts\Person\Accounts;
use Tollwerk\TwBase\Mail\Mailer;
use Tollwerk\TwEvents\Domain\DateFormatter;
use Tollwerk\TwEvents\Domain\Model\Event;
use Tollwerk\TwEvents\Domain\Repository\EventRepository;
use Tollwerk\TwEvents\Page\RecordUris;
use TYPO3\CMS\Core\Localization\LanguageService;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Routing\InvalidRouteArgumentsException;
use TYPO3\CMS\Core\Site\Entity\SiteLanguage;

/**
 * Mails about the selection of a proposal, to its people and to the editors
 *
 * Every person of a proposal hears of each decision; the person who submitted it is asked to confirm, the further
 * speakers learn that this person does. The editors hear of each answer and of each deadline that passed. The mails go
 * out in the language of the submission, with the paragraph the template of the call adds. A mail that cannot be sent
 * is logged; the decision stays.
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwEvents
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-events
 */
final readonly class SelectionMails
{
    /**
     * Translations of the mails
     *
     * @var string
     */
    private const string LABELS = 'tw_events.messages:';

    /**
     * Decisions whose mails add the paragraph of the template
     *
     * @var list<string>
     */
    private const array PARAGRAPHS = ['selected', 'rejected', 'unselected'];

    /**
     * Constructor
     *
     * @param Mailer                 $mailer                 Mails of tw_base
     * @param ProposalMails          $proposalMails          Mails about proposals, for the address of the editors
     * @param Proposals              $proposals              Proposals, for their people
     * @param Accounts               $accounts               Accounts of the people
     * @param CallTexts              $texts                  Texts of the templates of calls
     * @param SiteRequests           $siteRequests           Requests for the site of a call
     * @param EventRepository        $eventRepository        Events, for their titles
     * @param RecordUris             $recordUris             Addresses of calls
     * @param DateFormatter          $dateFormatter          Dates in the language of the mail
     * @param LanguageServiceFactory $languageServiceFactory Labels in the language of the mail
     * @param LoggerInterface        $logger                 Logger, for mails that cannot be sent
     */
    public function __construct(
        private Mailer $mailer,
        private ProposalMails $proposalMails,
        private Proposals $proposals,
        private Accounts $accounts,
        private CallTexts $texts,
        private SiteRequests $siteRequests,
        private EventRepository $eventRepository,
        private RecordUris $recordUris,
        private DateFormatter $dateFormatter,
        private LanguageServiceFactory $languageServiceFactory,
        private LoggerInterface $logger,
    ) {}

    /**
     * Tell the people of a proposal of a decision, and the editors of an answer or a passed deadline
     *
     * @param string   $decision Decision: "selected", "rejected", "unselected", "expired", "confirmed" or "declined"
     * @param Call     $call     Call
     * @param Proposal $proposal Proposal, with its deadline once selected
     *
     * @return void
     */
    public function send(string $decision, Call $call, Proposal $proposal): void
    {
        try {
            $request = $this->siteRequests->forCall($call, $proposal->language);
            if (!$request instanceof ServerRequestInterface) {
                return;
            }

            $variables = $this->variables($decision, $call, $proposal, $request);
            $this->toPeople($decision, $proposal, $request, $variables);
            if (\in_array($decision, ['confirmed', 'declined', 'expired'], true)) {
                $this->toEditors($decision, $request, $variables);
            }
        } catch (Throwable $exception) {
            $this->logger->error('A mail about the selection of a proposal could not be sent', [
                'proposal' => $proposal->uid,
                'decision' => $decision,
                'exception' => $exception,
            ]);
        }
    }

    /**
     * What every mail about a decision says
     *
     * @param string                 $decision Decision
     * @param Call                   $call     Call
     * @param Proposal               $proposal Proposal
     * @param ServerRequestInterface $request  Request for the site in the language of the proposal
     *
     * @return array<string, mixed>
     *
     * @throws DBALException If the template, the event or the people cannot be read
     * @throws InvalidRouteArgumentsException If the address of the call cannot be built
     */
    private function variables(string $decision, Call $call, Proposal $proposal, ServerRequestInterface $request): array
    {
        $labels = $this->labels($request);
        $event = $this->eventRepository->findByUid($call->event);
        $until = $proposal->respondUntil?->setTimezone($call->zone ?? new DateTimeZone('UTC'));
        $language = $request->getAttribute('language');

        return [
            'decision' => $decision,
            'call' => $labels->sL(self::LABELS . 'call.title.' . $call->kind->value),
            'event' => $event instanceof Event ? $event->getTitle() : '',
            'title' => $proposal->data->title,
            'until' => $until instanceof DateTimeImmutable ? \sprintf(
                '%s, %s',
                $this->dateFormatter->format($until, 'date', $request),
                $this->dateFormatter->format($until, 'time', $request),
            ) : '',
            'paragraph' => \in_array($decision, self::PARAGRAPHS, true)
                ? $this->texts->mailParagraph(
                    $call,
                    $decision,
                    $language instanceof SiteLanguage ? $language->getLanguageId() : 0,
                )
                : '',
            'link' => $event instanceof Event ? $this->recordUris->call($request, $event, $call) : '',
            'anonymous' => $call->isAnonymous(),
            'submitter' => Accounts::name($this->accounts->person($this->proposals->people($proposal->uid)[0] ?? 0)),
        ];
    }

    /**
     * Send the mail about a decision to every person of a proposal
     *
     * @param string                 $decision  Decision
     * @param Proposal               $proposal  Proposal
     * @param ServerRequestInterface $request   Request for the site in the language of the proposal
     * @param array<string, mixed>   $variables What every mail says
     *
     * @return void
     *
     * @throws Throwable If a mail cannot be composed or sent
     */
    private function toPeople(
        string $decision,
        Proposal $proposal,
        ServerRequestInterface $request,
        array $variables,
    ): void {
        $labels = $this->labels($request);
        $people = $this->proposals->people($proposal->uid);
        foreach ($people as $index => $uid) {
            $person = $this->accounts->person($uid);
            $email = Accounts::text($person['email'] ?? null);
            if ($email === '') {
                continue;
            }

            $name = Accounts::name($person);
            $subject = $labels->sL(self::LABELS . 'mail.decision.' . $decision . '.subject');
            $subject = \sprintf($subject, $proposal->data->title);
            $this->mailer->send($request, new Address($email, $name), 'TwEvents/ProposalDecision', $subject, [
                ...$variables,
                'name' => $name,
                'submits' => $index === 0,
            ]);
        }
    }

    /**
     * Tell the editors of an answer or a passed deadline
     *
     * @param string                 $decision  Decision: "confirmed", "declined" or "expired"
     * @param ServerRequestInterface $request   Request for the site in the language of the proposal
     * @param array<string, mixed>   $variables What every mail says
     *
     * @return void
     *
     * @throws Throwable If the mail cannot be composed or sent
     */
    private function toEditors(string $decision, ServerRequestInterface $request, array $variables): void
    {
        $editors = $this->proposalMails->editors($request);
        if ($editors === '') {
            return;
        }

        $labels = $this->labels($request);
        $title = \is_string($variables['title'] ?? null) ? $variables['title'] : '';
        $this->mailer->send($request, new Address($editors), 'TwEvents/ProposalNotice', \sprintf(
            $labels->sL(self::LABELS . 'mail.notice.' . $decision . '.subject'),
            $title,
        ), [
            ...$variables,
            'change' => $decision,
            'anonymous' => false,
            'facts' => [['label' => $labels->sL(self::LABELS . 'proposal.title'), 'value' => $title]],
        ]);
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
}
