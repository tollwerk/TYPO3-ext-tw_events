<?php

/**
 * Invitations to speak along in a proposal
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
use Override;
use Psr\Http\Message\ServerRequestInterface;
use SodiumException;
use Tollwerk\TwAccounts\Invitation\Invitation;
use Tollwerk\TwAccounts\Invitation\InvitationHandler;
use Tollwerk\TwAccounts\Person\Accounts;
use Tollwerk\TwAccounts\Person\ProfileCheck;
use Tollwerk\TwEvents\Domain\CallKind;
use Tollwerk\TwEvents\Domain\LocalTime;
use Tollwerk\TwEvents\Domain\Model\Event;
use Tollwerk\TwEvents\Domain\Repository\EventRepository;
use TYPO3\CMS\Core\Crypto\Cipher\CipherException;
use TYPO3\CMS\Core\Localization\LanguageService;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\Entity\SiteLanguage;

/**
 * Invitations to speak along in a proposal
 *
 * The person who submits a proposal invites further speakers by their addresses; tw_accounts sends the invitation and
 * shows it in the account. Accepting joins the person to the proposal while it is submitted, if the profile is
 * complete as for submitting, with the tagline for a workshop, and if the proposal has room for one more speaker. In
 * an anonymous call, the invitation stores its proposal encrypted.
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwEvents
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-events
 */
final readonly class SpeakerInvitations implements InvitationHandler
{
    /**
     * Kind of the invitations
     *
     * @var string
     */
    public const string KIND = 'tw_events.proposal';

    /**
     * Most further speakers of a proposal, besides the person who submits it
     *
     * @var integer
     */
    public const int FURTHER = 2;

    /**
     * Translations
     *
     * @var string
     */
    private const string LABELS = 'tw_events.messages:';

    /**
     * Constructor
     *
     * @param Proposals              $proposals              Proposals
     * @param Calls                  $calls                  Calls
     * @param EventRepository        $eventRepository        Events, for their titles
     * @param ProfileCheck           $profileCheck           Whether a profile is complete
     * @param LanguageServiceFactory $languageServiceFactory Labels in the language of the request
     */
    public function __construct(
        private Proposals $proposals,
        private Calls $calls,
        private EventRepository $eventRepository,
        private ProfileCheck $profileCheck,
        private LanguageServiceFactory $languageServiceFactory,
    ) {}

    /**
     * Kind of the invitations this handler knows
     *
     * @return string
     */
    #[Override]
    public function kind(): string
    {
        return self::KIND;
    }

    /**
     * What an invitation is for: speaking along in a proposal for a call of an event
     *
     * @param Invitation             $invitation Invitation
     * @param ServerRequestInterface $request    Request
     *
     * @return string Title; '' once the proposal is withdrawn, decided or gone, which hides the invitation
     *
     * @throws DBALException If the proposal cannot be read
     */
    #[Override]
    public function describe(Invitation $invitation, ServerRequestInterface $request): string
    {
        [$proposal, $call] = $this->proposal($invitation);
        if (!$proposal instanceof Proposal || !$call instanceof Call) {
            return '';
        }

        $labels = $this->labels($request);
        $event = $this->eventRepository->findByUid($call->event);

        return \sprintf(
            $labels->sL(self::LABELS . 'invitation.title'),
            $proposal->data->title,
            $labels->sL(self::LABELS . 'call.title.' . $call->kind->value),
            $event instanceof Event ? $event->getTitle() : '',
        );
    }

    /**
     * Join the person to the proposal
     *
     * @param Invitation             $invitation Invitation, as it was open
     * @param array<string, mixed>   $person     Record of the person who accepts
     * @param ServerRequestInterface $request    Request
     *
     * @return string Why the person cannot accept, in the language of the request; '' once accepted
     *
     * @throws DBALException If the proposal cannot be read or written
     * @throws CipherException If the person cannot be encrypted
     * @throws SodiumException If the person cannot be encrypted
     */
    #[Override]
    public function accept(Invitation $invitation, array $person, ServerRequestInterface $request): string
    {
        $labels = $this->labels($request);
        [$proposal, $call] = $this->proposal($invitation);
        if (!$proposal instanceof Proposal || !$call instanceof Call) {
            return $labels->sL(self::LABELS . 'invitation.closed');
        }

        $uid = Accounts::uid($person);
        if ($this->proposals->find($proposal->uid, $uid) instanceof Proposal) {
            return '';
        }

        if (\count($this->proposals->speakers($proposal->uid)) >= self::FURTHER) {
            return $labels->sL(self::LABELS . 'invitation.full');
        }

        $missing = $this->missing($person, $call, $request, $labels);
        if ($missing !== []) {
            return \sprintf($labels->sL(self::LABELS . 'invitation.profile'), implode(', ', $missing));
        }

        $this->proposals->join($call, $proposal->uid, $uid, LocalTime::now());

        return '';
    }

    /**
     * Decline an invitation, which changes nothing in the proposal
     *
     * @param Invitation             $invitation Invitation, as it was open
     * @param array<string, mixed>   $person     Record of the person who declines
     * @param ServerRequestInterface $request    Request
     *
     * @return void
     */
    #[Override]
    public function decline(Invitation $invitation, array $person, ServerRequestInterface $request): void {}

    /**
     * The submitted proposal of an invitation, with its call
     *
     * @param Invitation $invitation Invitation
     *
     * @return array{Proposal|null, Call|null} Proposal and call, or NULL for both if the proposal is no longer
     *     submitted
     *
     * @throws DBALException If the proposal or the call cannot be read
     */
    private function proposal(Invitation $invitation): array
    {
        $proposal = ctype_digit($invitation->reference) ? $this->proposals->get((int) $invitation->reference) : null;
        if (!$proposal instanceof Proposal || $proposal->status !== ProposalStatus::Submitted) {
            return [null, null];
        }

        $call = $this->calls->find($proposal->call);

        return $call instanceof Call ? [$proposal, $call] : [null, null];
    }

    /**
     * Labels of the details the profile of a person lacks to speak in a call
     *
     * @param array<string, mixed>   $person  Record of the person
     * @param Call                   $call    Call
     * @param ServerRequestInterface $request Request, for the site
     * @param LanguageService        $labels  Labels in the language of the request
     *
     * @return list<string>
     */
    private function missing(array $person, Call $call, ServerRequestInterface $request, LanguageService $labels): array
    {
        $site = $request->getAttribute('site');
        $also = $call->kind === CallKind::Workshop ? ['tx_twaccounts_tagline'] : [];
        $missing = [];
        foreach ($this->profileCheck->missing($person, $site instanceof Site ? $site : null, $also) as $detail) {
            $label = ProfileCheck::DETAILS[$detail][0] ?? $detail;
            $missing[] = $labels->sL('tw_accounts.messages:' . $label);
        }

        return $missing;
    }

    /**
     * Labels in the language of the request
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
