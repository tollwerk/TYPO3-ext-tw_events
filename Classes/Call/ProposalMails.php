<?php

/**
 * Mails about a new or withdrawn proposal: the confirmation to its person and the notice to the editors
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

use Doctrine\DBAL\Exception as DBALException;
use InvalidArgumentException;
use Psr\Container\ContainerExceptionInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mime\Address;
use Tollwerk\TwAccounts\Person\Accounts;
use Tollwerk\TwBase\Mail\Mailer;
use Tollwerk\TwEvents\Domain\CallKind;
use TYPO3\CMS\Core\Localization\LanguageService;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\Entity\SiteLanguage;
use UnexpectedValueException;

/**
 * Mails about a new or withdrawn proposal: the confirmation to its person and the notice to the editors
 *
 * The editors get the notice at the address of the site setting "twEvents.calls.editors", or else at the contact
 * address of tw_base; without either, no notice goes out. In an anonymous call, the notice does not name the person.
 * The proposal is stored or withdrawn before the mails go out, so a mail that cannot be sent is logged and loses
 * nothing.
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwEvents
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-events
 */
final readonly class ProposalMails
{
    /**
     * Translations of the mails
     *
     * @var string
     */
    private const string LABELS = 'tw_events.messages:';

    /**
     * Constructor
     *
     * @param Mailer                 $mailer                 Mails of tw_base
     * @param LanguageServiceFactory $languageServiceFactory Labels in the language of the site
     * @param LoggerInterface        $logger                 Logger, for mails that cannot be sent
     */
    public function __construct(
        private Mailer $mailer,
        private LanguageServiceFactory $languageServiceFactory,
        private LoggerInterface $logger,
    ) {}

    /**
     * Confirm a new proposal to its person and tell the editors about it
     *
     * @param ServerRequestInterface $request Request, for the site and its language
     * @param Call                   $call    Call
     * @param string                 $event   Title of the event
     * @param array<string, mixed>   $person  Record of the person
     * @param ProposalData           $data    What the person entered
     * @param string                 $link    Address of the page of the call
     *
     * @return void
     *
     * @throws InvalidArgumentException If the format of mails or an address is invalid
     * @throws ContainerExceptionInterface If a setting is not defined
     * @throws DBALException If the page of the legal notice cannot be read
     * @throws UnexpectedValueException If the page of the legal notice cannot be read
     */
    public function submitted(
        ServerRequestInterface $request,
        Call $call,
        string $event,
        array $person,
        ProposalData $data,
        string $link,
    ): void {
        $this->changed('submitted', $request, $call, $event, $person, $data, $link);
    }

    /**
     * Confirm a withdrawn proposal to its person and tell the editors about it
     *
     * @param ServerRequestInterface $request Request, for the site and its language
     * @param Call                   $call    Call
     * @param string                 $event   Title of the event
     * @param array<string, mixed>   $person  Record of the person
     * @param ProposalData           $data    What the person entered
     * @param string                 $link    Address of the page of the call
     *
     * @return void
     *
     * @throws InvalidArgumentException If the format of mails or an address is invalid
     * @throws ContainerExceptionInterface If a setting is not defined
     * @throws DBALException If the page of the legal notice cannot be read
     * @throws UnexpectedValueException If the page of the legal notice cannot be read
     */
    public function withdrawn(
        ServerRequestInterface $request,
        Call $call,
        string $event,
        array $person,
        ProposalData $data,
        string $link,
    ): void {
        $this->changed('withdrawn', $request, $call, $event, $person, $data, $link);
    }

    /**
     * Tell the person and the editors that a proposal changed
     *
     * @param string                 $change  What changed: "submitted" or "withdrawn"
     * @param ServerRequestInterface $request Request, for the site and its language
     * @param Call                   $call    Call
     * @param string                 $event   Title of the event
     * @param array<string, mixed>   $person  Record of the person
     * @param ProposalData           $data    What the person entered
     * @param string                 $link    Address of the page of the call
     *
     * @return void
     *
     * @throws InvalidArgumentException If the format of mails or an address is invalid
     * @throws ContainerExceptionInterface If a setting is not defined
     * @throws DBALException If the page of the legal notice cannot be read
     * @throws UnexpectedValueException If the page of the legal notice cannot be read
     */
    private function changed(
        string $change,
        ServerRequestInterface $request,
        Call $call,
        string $event,
        array $person,
        ProposalData $data,
        string $link,
    ): void {
        $labels = $this->labels($request);
        $title = $labels->sL(self::LABELS . 'call.title.' . $call->kind->value);
        $variables = [
            'change' => $change,
            'call' => $title,
            'event' => $event,
            'title' => $data->title,
            'anonymous' => $call->isAnonymous(),
            'link' => $link,
        ];
        $name = Accounts::name($person);
        $email = Accounts::text($person['email'] ?? null);
        if ($email !== '') {
            $this->send($request, new Address($email, $name), 'TwEvents/ProposalConfirmation', \sprintf(
                $labels->sL(self::LABELS . 'mail.confirmation.' . $change . '.subject'),
                $data->title,
            ), [
                ...$variables,
                'name' => $name,
                'days' => $call->responseDays,
                'facts' => $this->facts($labels, $call, $data, false),
            ]);
        }

        $editors = $this->editors($request);
        if ($editors === '') {
            return;
        }

        $this->send($request, new Address($editors), 'TwEvents/ProposalNotice', \sprintf(
            $labels->sL(self::LABELS . 'mail.notice.' . $change . '.subject'),
            $title,
            $event,
        ), [
            ...$variables,
            'submitter' => $call->isAnonymous() ? '' : $name,
            'facts' => $this->facts($labels, $call, $data, true),
        ]);
    }

    /**
     * Send a mail, and log it if it cannot be sent
     *
     * @param ServerRequestInterface $request   Request
     * @param Address                $to        Recipient
     * @param string                 $template  Name of the template
     * @param string                 $subject   Subject
     * @param array<string, mixed>   $variables Variables of the template
     *
     * @return void
     *
     * @throws InvalidArgumentException If the format of mails or the contact address is invalid
     * @throws DBALException If the page of the legal notice cannot be read
     * @throws UnexpectedValueException If the page of the legal notice cannot be read
     */
    private function send(
        ServerRequestInterface $request,
        Address $to,
        string $template,
        string $subject,
        array $variables,
    ): void {
        try {
            $this->mailer->send($request, $to, $template, $subject, $variables);
        } catch (TransportExceptionInterface $exception) {
            $this->logger->error('A mail about a proposal could not be sent', [
                'template' => $template,
                'exception' => $exception,
            ]);
        }
    }

    /**
     * What the mails show of a proposal
     *
     * @param LanguageService $labels  Labels in the language of the site
     * @param Call            $call    Call
     * @param ProposalData    $data    What the person entered
     * @param boolean         $editors Whether the editors read it, who also get the note
     *
     * @return list<array{label: string, value: string}>
     */
    private function facts(LanguageService $labels, Call $call, ProposalData $data, bool $editors): array
    {
        $facts = [
            ['label' => $labels->sL(self::LABELS . 'proposal.title'), 'value' => $data->title],
            ['label' => $labels->sL(self::LABELS . 'proposal.summary'), 'value' => $data->summary],
        ];
        if ($data->duration > 0) {
            $facts[] = [
                'label' => $labels->sL(self::LABELS . 'proposal.duration'),
                'value' => \sprintf($labels->sL(self::LABELS . 'proposal.duration.minutes'), $data->duration),
            ];
        }

        if ($call->asksForRemote()) {
            $facts[] = [
                'label' => $labels->sL(self::LABELS . 'proposal.attendance'),
                'value' => $labels->sL(self::LABELS . 'proposal.attendance.' . $data->attendanceMode),
            ];
        }

        if ($call->kind === CallKind::Workshop && $data->revenue) {
            $facts[] = [
                'label' => $labels->sL(self::LABELS . 'mail.revenue'),
                'value' => $labels->sL(self::LABELS . 'mail.revenue.wanted'),
            ];
        }

        if ($editors && $data->note !== '') {
            $note = $call->isAnonymous() ? 'jury' : 'editors';
            $facts[] = ['label' => $labels->sL(self::LABELS . 'proposal.note.' . $note), 'value' => $data->note];
        }

        return $facts;
    }

    /**
     * Address of the editors
     *
     * @param ServerRequestInterface $request Request, for the site
     *
     * @return string Address, or an empty string without one
     *
     * @throws ContainerExceptionInterface If a setting is not defined
     */
    private function editors(ServerRequestInterface $request): string
    {
        $site = $request->getAttribute('site');
        if (!$site instanceof Site) {
            return '';
        }

        $settings = $site->getSettings();
        foreach (['twEvents.calls.editors', 'twBase.mail.contact'] as $setting) {
            $address = $settings->has($setting) ? $settings->get($setting) : null;
            if (\is_string($address) && trim($address) !== '') {
                return trim($address);
            }
        }

        return '';
    }

    /**
     * Labels in the language of the site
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
