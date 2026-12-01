<?php

/**
 * The form of a call: submit, change and withdraw the own proposals
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwEvents
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-events
 */

declare(strict_types=1);

namespace Tollwerk\TwEvents\Controller;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\Exception as DBALException;
use InvalidArgumentException;
use LogicException as HashException;
use Psr\Container\ContainerExceptionInterface;
use Psr\Http\Message\ResponseInterface;
use SodiumException;
use Tollwerk\TwAccounts\Configuration\SitePages;
use Tollwerk\TwAccounts\Person\Accounts;
use Tollwerk\TwAccounts\Person\ProfileCheck;
use Tollwerk\TwAccounts\Person\ProfileText;
use Tollwerk\TwEvents\Call\Call;
use Tollwerk\TwEvents\Call\Calls;
use Tollwerk\TwEvents\Call\Jury;
use Tollwerk\TwEvents\Call\Proposal;
use Tollwerk\TwEvents\Call\ProposalData;
use Tollwerk\TwEvents\Call\ProposalMails;
use Tollwerk\TwEvents\Call\ProposalRole;
use Tollwerk\TwEvents\Call\Proposals;
use Tollwerk\TwEvents\Call\ProposalSpeakers;
use Tollwerk\TwEvents\Call\Selection;
use Tollwerk\TwEvents\Call\SpeakerInvitations;
use Tollwerk\TwEvents\Domain\CallKind;
use Tollwerk\TwEvents\Domain\LocalTime;
use Tollwerk\TwEvents\Domain\Model\Event;
use Tollwerk\TwEvents\Domain\Repository\EventRepository;
use Tollwerk\TwFields\Exception\LogicException;
use Tollwerk\TwFields\Form\Form;
use Tollwerk\TwFields\Form\FormFactory;
use Tollwerk\TwFields\Validation\Rules;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Context\Exception\AspectNotFoundException;
use TYPO3\CMS\Core\Crypto\Cipher\CipherException;
use TYPO3\CMS\Core\Http\PropagateResponseException;
use TYPO3\CMS\Core\Http\RedirectResponse;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\Entity\SiteLanguage;
use TYPO3\CMS\Extbase\Mvc\Controller\ActionController;
use TYPO3\CMS\Frontend\Authentication\FrontendUserAuthentication;
use TYPO3\CMS\Frontend\ContentObject\ContentObjectRenderer;
use UnexpectedValueException;

/**
 * The form of a call: submit, change and withdraw the own proposals
 *
 * The page of a call stays in the cache and renders this plugin uncached, with the uids of the event and the call as
 * the data of its content object. Only a person with an account and a valid profile submits; workshops also need a
 * tagline. Below the form, the person finds their proposals in the call, to change them while they can and to
 * withdraw them after a confirmation. Everything works without JavaScript: the server checks every value, and after a
 * change, the browser loads the page again, so that reloading sends nothing twice.
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwEvents
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-events
 */
final class ProposalController extends ActionController
{
    /**
     * Namespace of the fields
     *
     * @var string
     */
    public const string PREFIX = 'tx_twevents_proposals';

    /**
     * Translations of the form
     *
     * @var string
     */
    private const string MESSAGES = 'tw_events.messages:';

    /**
     * Key of the session data that tells the page what just succeeded
     *
     * @var string
     */
    private const string DONE = 'tw_events.proposals.done';

    /**
     * Most characters of the texts, as the fields of a session hold them
     *
     * @var array<string, integer>
     */
    private const array LENGTHS = [
        'title' => 100,
        'summary' => 500,
        'description' => 5000,
        'note' => 2000,
        'speaker' => 255,
    ];

    /**
     * Constructor
     *
     * @param Calls            $calls           Calls of events
     * @param Proposals        $proposals       Proposals
     * @param Accounts         $accounts        Accounts of people
     * @param ProfileCheck     $profileCheck    Whether a profile is complete
     * @param FormFactory      $formFactory     Forms of tw_fields
     * @param ProposalMails    $mails           Mails about new proposals
     * @param EventRepository  $eventRepository Events, for the title in the mails
     * @param ProposalSpeakers $speakers        Further speakers of the proposals
     * @param Jury             $jury            Jury of the calls
     * @param Context          $context         Context, for the groups of the person
     * @param Selection        $selection       Selection, for the answers of the people
     */
    public function __construct(
        private readonly Calls $calls,
        private readonly Proposals $proposals,
        private readonly Accounts $accounts,
        private readonly ProfileCheck $profileCheck,
        private readonly FormFactory $formFactory,
        private readonly ProposalMails $mails,
        private readonly EventRepository $eventRepository,
        private readonly ProposalSpeakers $speakers,
        private readonly Jury $jury,
        private readonly Context $context,
        private readonly Selection $selection,
    ) {}

    /**
     * Show the form of the call and the own proposals; submit, change or withdraw one
     *
     * @return ResponseInterface
     *
     * @throws DBALException If the call or the proposals cannot be read or written
     * @throws CipherException If the person cannot be encrypted
     * @throws SodiumException If the person cannot be encrypted
     * @throws LogicException If the rules of the form are invalid
     * @throws PropagateResponseException To load the page again after a change
     * @throws ContainerExceptionInterface If a page setting is not defined
     * @throws InvalidArgumentException If the address of the page is invalid
     * @throws UnexpectedValueException If the page of the legal notice in the mails cannot be read
     * @throws HashException If the hash of an invitation cannot be made
     * @throws AspectNotFoundException If the groups of the person are unknown
     */
    public function formAction(): ResponseInterface
    {
        $call = $this->call();
        if (!$call instanceof Call) {
            return $this->htmlResponse('');
        }

        $user = $this->request->getAttribute('frontend.user');
        $uid = $user instanceof FrontendUserAuthentication && \is_array($user->user) ? Accounts::uid($user->user) : 0;
        $person = $uid === 0 ? [] : $this->accounts->person($uid);
        $now = LocalTime::now();
        $this->view->assignMultiple([
            'call' => $call,
            'open' => $call->isOpen($now),
            'anonymous' => $call->isAnonymous(),
            'signIn' => SitePages::page($this->request, 'signIn'),
            'account' => SitePages::page($this->request, 'account'),
            'redirect' => $this->request->getUri()->getPath(),
        ]);
        if (!$user instanceof FrontendUserAuthentication || !Accounts::hasAccount($person)) {
            return $this->htmlResponse();
        }

        $missing = $this->missing($person, $call);
        $form = $this->form($call, false, SpeakerInvitations::FURTHER);
        $this->view->assignMultiple(['form' => $form->view(), 'values' => []]);
        if ($this->request->getMethod() === 'POST') {
            $this->dispatch($call, $form, $person, $user, $now, $missing === []);
        }

        $done = $user->getSessionData(self::DONE);
        if (\is_string($done)) {
            $user->setAndSaveSessionData(self::DONE, null);
        }

        // Once the event is over, the proposals stay in the database without being shown
        $own = $call->isEventOver($now) ? [] : $this->proposals->ofPerson($uid, $call->uid);
        $this->view->assignMultiple([
            'prefix' => self::PREFIX,
            'person' => $person,
            'missing' => $missing,
            'durations' => $call->durations,
            'done' => \is_string($done) ? $done : '',
            'jury' => $this->juryPage($call),
            'own' => array_map(fn(Proposal $proposal): array => [
                'proposal' => $proposal,
                'editable' => $proposal->isEditable($call, $now),
                'withdrawable' => $proposal->isWithdrawable(),
                'stepBack' => $proposal->canStepBack(),
                'answerable' => $proposal->canAnswer($now),
                'until' => $proposal->respondUntil?->setTimezone($call->zone ?? new DateTimeZone('UTC')),
                'speakers' => $proposal->role === ProposalRole::Submitter ? $this->speakers->of($proposal->uid) : [],
            ], $own),
        ]);

        return $this->htmlResponse();
    }

    /**
     * The page of the jury, if the person belongs to the jury of the call or leads its meeting
     *
     * @param Call $call Call
     *
     * @return integer Uid of the page; 0 if the person does not belong to the jury or the site has no such page
     *
     * @throws AspectNotFoundException If the groups of the person are unknown
     * @throws ContainerExceptionInterface If the page setting is not defined
     */
    private function juryPage(Call $call): int
    {
        $site = $this->request->getAttribute('site');
        $page = $site instanceof Site ? $site->getSettings()->get('twEvents.pages.jury') : null;
        if (!\is_int($page) || $page === 0 || $call->isEventOver(LocalTime::now())) {
            return 0;
        }

        $groups = Jury::groups($this->context);

        return $this->jury->isMember($call, $groups) || $this->jury->isLead($call, $groups) ? $page : 0;
    }

    /**
     * Do what the form asks for: step back from a proposal, manage its speakers, withdraw, change or submit one
     *
     * @param Call                       $call     Call
     * @param Form                       $form     Form of a new proposal
     * @param array<string, mixed>       $person   Record of the person
     * @param FrontendUserAuthentication $user     Session of the person
     * @param DateTimeImmutable          $now      Time
     * @param boolean                    $complete Whether the profile is complete for submitting
     *
     * @return void
     *
     * @throws DBALException If the proposals cannot be read or written
     * @throws CipherException If the person cannot be encrypted
     * @throws SodiumException If the person cannot be encrypted
     * @throws LogicException If the rules of a form are invalid
     * @throws HashException If the hash of an invitation cannot be made
     * @throws PropagateResponseException To load the page again after a change
     * @throws ContainerExceptionInterface If the address of the editors is not defined
     * @throws UnexpectedValueException If the page of the legal notice in the mails cannot be read
     * @throws InvalidArgumentException If the address of the page is invalid
     */
    private function dispatch(
        Call $call,
        Form $form,
        array $person,
        FrontendUserAuthentication $user,
        DateTimeImmutable $now,
        bool $complete,
    ): void {
        $uid = Accounts::uid($person);
        if (max($this->uidArgument('accept'), $this->uidArgument('decline')) > 0) {
            $this->answer($call, $uid, $user, $now);
        } elseif ($this->uidArgument('stepBack') > 0) {
            $this->stepBack($call, $uid, $user);
        } elseif ($this->uidArgument('speakersOf') > 0) {
            $this->manageSpeakers($call, $uid, $user);
        } elseif ($this->uidArgument('withdraw') > 0) {
            $this->withdraw($call, $person, $user, $now);
        } elseif (max($this->uidArgument('edit'), $this->uidArgument('proposal')) > 0) {
            $this->edit($call, $person, $user, $now);
        } elseif ($call->isOpen($now) && $complete) {
            $this->submit($call, $form, $person, $user, $now);
        }
    }

    /**
     * Confirm a selected own proposal, or ask whether to decline it and decline it after the confirmation
     *
     * @param Call                       $call   Call
     * @param integer                    $person Uid of the person who submitted the proposal
     * @param FrontendUserAuthentication $user   Session of the person
     * @param DateTimeImmutable          $now    Time
     *
     * @return void
     *
     * @throws DBALException If the proposal cannot be read or written
     * @throws PropagateResponseException To load the page again after the answer
     * @throws InvalidArgumentException If the address of the page is invalid
     */
    private function answer(Call $call, int $person, FrontendUserAuthentication $user, DateTimeImmutable $now): void
    {
        $accept = $this->uidArgument('accept') > 0;
        $proposal = $this->own(max($this->uidArgument('accept'), $this->uidArgument('decline')), $person, $call);
        if (!$proposal instanceof Proposal || !$proposal->canAnswer($now)) {
            return;
        }

        if (!$accept && $this->argument('confirm') !== '1') {
            $this->view->assign('declining', $proposal);

            return;
        }

        if (!$this->selection->answer($call, $proposal, $accept, $now)) {
            return;
        }

        $this->succeeded($user, $accept ? 'confirmed' : 'declined');
    }

    /**
     * Withdraw an open invitation of an own proposal, or remove a further speaker from it
     *
     * @param Call                       $call   Call
     * @param integer                    $person Uid of the person who submitted the proposal
     * @param FrontendUserAuthentication $user   Session of the person
     *
     * @return void
     *
     * @throws DBALException If the proposal or its speakers cannot be read or written
     * @throws HashException If the hash of an invitation cannot be made
     * @throws PropagateResponseException To load the page again after the change
     * @throws InvalidArgumentException If the address of the page is invalid
     */
    private function manageSpeakers(Call $call, int $person, FrontendUserAuthentication $user): void
    {
        $proposal = $this->own($this->uidArgument('speakersOf'), $person, $call);
        if (!$proposal instanceof Proposal || !$proposal->isWithdrawable()) {
            return;
        }

        if ($this->speakers->revoke($proposal->uid, $this->uidArgument('revoke'))) {
            $this->succeeded($user, 'revoked');
        }

        if (!$this->proposals->leave($proposal->uid, $this->uidArgument('remove'))) {
            return;
        }

        $this->succeeded($user, 'removed');
    }

    /**
     * Step back from a proposal as a further speaker
     *
     * @param Call                       $call   Call
     * @param integer                    $person Uid of the person
     * @param FrontendUserAuthentication $user   Session of the person
     *
     * @return void
     *
     * @throws DBALException If the proposal cannot be read or written
     * @throws PropagateResponseException To load the page again after stepping back
     * @throws InvalidArgumentException If the address of the page is invalid
     */
    private function stepBack(Call $call, int $person, FrontendUserAuthentication $user): void
    {
        $proposal = $this->own($this->uidArgument('stepBack'), $person, $call);
        if (!$proposal instanceof Proposal || !$proposal->canStepBack()) {
            return;
        }

        if (!$this->proposals->leave($proposal->uid, $person)) {
            return;
        }

        $this->succeeded($user, 'steppedBack');
    }

    /**
     * Submit a new proposal and send the mails about it, or show what is wrong with it
     *
     * @param Call                       $call   Call
     * @param Form                       $form   Form of a new proposal
     * @param array<string, mixed>       $person Record of the person
     * @param FrontendUserAuthentication $user   Session of the person
     * @param DateTimeImmutable          $now    Time
     *
     * @return void
     *
     * @throws DBALException If it cannot be written
     * @throws CipherException If the person cannot be encrypted
     * @throws SodiumException If the person cannot be encrypted
     * @throws LogicException If a field is not declared
     * @throws PropagateResponseException To load the page again after the proposal is submitted
     * @throws ContainerExceptionInterface If the address of the editors is not defined
     * @throws UnexpectedValueException If the page of the legal notice in the mails cannot be read
     * @throws InvalidArgumentException If the address of the page is invalid
     */
    private function submit(
        Call $call,
        Form $form,
        array $person,
        FrontendUserAuthentication $user,
        DateTimeImmutable $now,
    ): void {
        $values = $this->values($form);
        $addresses = $this->addresses($form, $values, $person, []);
        $data = $this->check($form, $call, $values);
        if ($data instanceof ProposalData) {
            $language = $this->request->getAttribute('language');
            $language = $language instanceof SiteLanguage ? $language->getLanguageId() : 0;
            $uid = $this->proposals->submit($call, Accounts::uid($person), $data, $now, $language);
            $this->speakers->invite($this->request, $call, $uid, Accounts::uid($person), $addresses);
            $title = $this->eventTitle($call);
            $this->mails->submitted($this->request, $call, $title, $person, $data, $this->link());
            $this->succeeded($user, 'submitted');
        }

        $this->view->assignMultiple(['form' => $form->view(), 'values' => $values]);
    }

    /**
     * Show the form of an own proposal, and change it with the values from that form
     *
     * @param Call                       $call   Call
     * @param array<string, mixed>       $person Record of the person
     * @param FrontendUserAuthentication $user   Session of the person
     * @param DateTimeImmutable          $now    Time
     *
     * @return void
     *
     * @throws DBALException If it cannot be read or written
     * @throws LogicException If the rules of the form are invalid
     * @throws HashException If the hash of an invitation cannot be made
     * @throws PropagateResponseException To load the page again after the proposal is changed
     * @throws InvalidArgumentException If the address of the page is invalid
     */
    private function edit(Call $call, array $person, FrontendUserAuthentication $user, DateTimeImmutable $now): void
    {
        $changed = $this->uidArgument('proposal');
        $proposal = $this->own(max($this->uidArgument('edit'), $changed), Accounts::uid($person), $call);
        if (!$proposal instanceof Proposal || !$proposal->isEditable($call, $now)) {
            return;
        }

        $form = $this->form($call, true, $this->speakers->room($proposal->uid));
        $values = $this->stored($proposal);
        if ($changed > 0) {
            $values = $this->values($form);
            $addresses = $this->addresses($form, $values, $person, $this->speakers->taken($proposal->uid));
            $data = $this->check($form, $call, $values);
            if ($data instanceof ProposalData) {
                $this->proposals->change($call, $proposal, $data, $now);
                $this->speakers->invite($this->request, $call, $proposal->uid, Accounts::uid($person), $addresses);
                $this->succeeded($user, 'changed');
            }
        }

        $this->view->assignMultiple(['editing' => $proposal, 'form' => $form->view(), 'values' => $values]);
    }

    /**
     * Ask whether to withdraw an own proposal, and withdraw it after the confirmation and send the mails about it
     *
     * @param Call                       $call   Call
     * @param array<string, mixed>       $person Record of the person
     * @param FrontendUserAuthentication $user   Session of the person
     * @param DateTimeImmutable          $now    Time
     *
     * @return void
     *
     * @throws DBALException If it cannot be read or written
     * @throws HashException If the hash of an invitation cannot be made
     * @throws PropagateResponseException To load the page again after the proposal is withdrawn
     * @throws InvalidArgumentException If the address of the page is invalid
     * @throws ContainerExceptionInterface If the address of the editors is not defined
     * @throws UnexpectedValueException If the page of the legal notice in the mails cannot be read
     */
    private function withdraw(
        Call $call,
        array $person,
        FrontendUserAuthentication $user,
        DateTimeImmutable $now,
    ): void {
        $proposal = $this->own($this->uidArgument('withdraw'), Accounts::uid($person), $call);
        if (!$proposal instanceof Proposal || !$proposal->isWithdrawable()) {
            return;
        }

        if ($this->argument('confirm') === '1') {
            $this->proposals->withdraw($call, $proposal, $now);
            $this->speakers->close($proposal->uid);
            $title = $this->eventTitle($call);
            $this->mails->withdrawn($this->request, $call, $title, $person, $proposal->data, $this->link());
            $this->succeeded($user, 'withdrawn');
        }

        $this->view->assign('withdrawing', $proposal);
    }

    /**
     * Title of the event of a call, in the language of the page
     *
     * @param Call $call Call
     *
     * @return string Title, or an empty string if the event cannot be found
     */
    private function eventTitle(Call $call): string
    {
        $event = $this->eventRepository->findByUid($call->event);

        return $event instanceof Event ? $event->getTitle() : '';
    }

    /**
     * Address of the page of the call
     *
     * @return string
     *
     * @throws InvalidArgumentException If the address of the page is invalid
     */
    private function link(): string
    {
        return (string) $this->request->getUri()->withQuery('')->withFragment('');
    }

    /**
     * Load the page again after a change, so that reloading sends nothing twice, and tell it what succeeded
     *
     * @param FrontendUserAuthentication $user Session of the person
     * @param string                     $done What succeeded: "submitted", "changed" or "withdrawn"
     *
     * @return never
     *
     * @throws PropagateResponseException To load the page again
     * @throws InvalidArgumentException If the address of the page is invalid
     */
    private function succeeded(FrontendUserAuthentication $user, string $done): never
    {
        $user->setAndSaveSessionData(self::DONE, $done);

        throw new PropagateResponseException(
            new RedirectResponse(
                (string) $this->request->getUri()->withQuery('')->withFragment('proposals-status'),
                303,
            ),
            1796112001,
        );
    }

    /**
     * A proposal of the person in the call
     *
     * @param integer $proposal Uid of the proposal
     * @param integer $person   Uid of the person
     * @param Call    $call     Call
     *
     * @return Proposal|null Proposal, or NULL if the person submitted none with the uid to the call
     *
     * @throws DBALException If it cannot be read
     */
    private function own(int $proposal, int $person, Call $call): ?Proposal
    {
        $found = $proposal > 0 ? $this->proposals->find($proposal, $person) : null;

        return $found?->call === $call->uid ? $found : null;
    }

    /**
     * A submitted text
     *
     * @param string $name Name of the field
     *
     * @return string Text, or an empty string without one
     */
    private function argument(string $name): string
    {
        $value = $this->request->hasArgument($name) ? $this->request->getArgument($name) : '';

        return \is_string($value) ? trim($value) : '';
    }

    /**
     * A submitted uid
     *
     * @param string $name Name of the field
     *
     * @return integer Uid, or 0 without a valid one
     */
    private function uidArgument(string $name): int
    {
        $value = $this->argument($name);

        return ctype_digit($value) ? (int) $value : 0;
    }

    /**
     * The values of a proposal as the form shows them
     *
     * @param Proposal $proposal Proposal
     *
     * @return array<string, string>
     */
    private function stored(Proposal $proposal): array
    {
        $data = $proposal->data;

        return [
            'title' => $data->title,
            'summary' => $data->summary,
            'description' => ProfileText::toMarkdown($data->description),
            'duration' => $data->duration > 0 ? (string) $data->duration : '',
            'attendance' => $data->attendanceMode,
            'revenue' => $data->revenue ? '1' : '',
            'invoice' => $data->invoice ? '1' : '',
            'note' => $data->note,
        ];
    }

    /**
     * The call of the page, from the data of the content object
     *
     * @return Call|null Call, or NULL if the data name none of the event
     *
     * @throws DBALException If the call cannot be read
     */
    private function call(): ?Call
    {
        $renderer = $this->request->getAttribute('currentContentObject');
        $data = $renderer instanceof ContentObjectRenderer ? $renderer->data : [];
        $event = is_numeric($data['event'] ?? null) ? (int) $data['event'] : 0;
        $call = is_numeric($data['call'] ?? null) ? $this->calls->find((int) $data['call']) : null;

        return $call instanceof Call && $call->event === $event ? $call : null;
    }

    /**
     * Details the profile lacks to submit to the call, each with the key of its label and the id of its field on the
     * account page
     *
     * @param array<string, mixed> $person Record of the person
     * @param Call                 $call   Call
     *
     * @return list<array{label: string, target: string}>
     */
    private function missing(array $person, Call $call): array
    {
        $site = $this->request->getAttribute('site');
        $also = $call->kind === CallKind::Workshop ? ['tx_twaccounts_tagline'] : [];
        $missing = [];
        foreach ($this->profileCheck->missing($person, $site instanceof Site ? $site : null, $also) as $detail) {
            $details = ProfileCheck::DETAILS[$detail] ?? null;
            if ($details === null) {
                continue;
            }

            $missing[] = ['label' => $details[0], 'target' => $details[1]];
        }

        return $missing;
    }

    /**
     * Form of a proposal, with the fields the call asks for
     *
     * The person agrees to the conditions once, when submitting the proposal.
     *
     * @param Call    $call    Call
     * @param boolean $editing Whether the person changes a proposal
     * @param integer $room    How many further speakers the proposal can still invite
     *
     * @return Form
     *
     * @throws LogicException If the rules are invalid
     */
    private function form(Call $call, bool $editing, int $room): Form
    {
        $form = $this->formFactory->create($this->request, 'proposal', self::MESSAGES . 'proposal', self::PREFIX);
        $form->field('title', self::MESSAGES . 'proposal.title', new Rules(true, maxLength: self::LENGTHS['title']));
        $form->field(
            'summary',
            self::MESSAGES . 'proposal.summary',
            new Rules(true, 'textarea', maxLength: self::LENGTHS['summary']),
        );
        $form->field(
            'description',
            self::MESSAGES . 'proposal.description',
            new Rules(true, 'textarea', maxLength: self::LENGTHS['description']),
        );
        if ($call->durations !== []) {
            $form->field('duration', self::MESSAGES . 'proposal.duration', new Rules(true, 'radio'));
        }

        if ($call->asksForRemote()) {
            $form->field('attendance', self::MESSAGES . 'proposal.attendance', new Rules(true, 'radio'));
        }

        if ($call->kind === CallKind::Workshop) {
            $form->field('revenue', self::MESSAGES . 'proposal.revenue', new Rules(type: 'checkbox'));
            $form->field('invoice', self::MESSAGES . 'proposal.invoice', new Rules(type: 'checkbox'));
        }

        for ($speaker = 1; $speaker <= $room; ++$speaker) {
            $form->field(
                'speaker' . $speaker,
                self::MESSAGES . 'proposal.speaker.' . $speaker,
                new Rules(type: 'email', maxLength: self::LENGTHS['speaker']),
            );
        }

        $form->field(
            'note',
            self::MESSAGES . 'proposal.note.' . ($call->isAnonymous() ? 'jury' : 'editors'),
            new Rules(type: 'textarea', maxLength: self::LENGTHS['note']),
        );

        if ($editing) {
            return $form;
        }

        return $form->field('consent', self::MESSAGES . 'proposal.consent', new Rules(true, 'checkbox'));
    }

    /**
     * Addresses of further speakers to invite, from the fields of the form; wrong ones become errors
     *
     * @param Form                  $form   Form
     * @param array<string, string> $values Submitted values
     * @param array<string, mixed>  $person Record of the person who submits
     * @param list<string>          $taken  Addresses the proposal has already, in lower case
     *
     * @return list<string> Addresses in lower case
     *
     * @throws LogicException If a field is not declared
     */
    private function addresses(Form $form, array $values, array $person, array $taken): array
    {
        $own = mb_strtolower(trim(Accounts::text($person['email'] ?? null)));
        $addresses = [];
        foreach ($values as $field => $value) {
            if (!str_starts_with($field, 'speaker') || $value === '') {
                continue;
            }

            $address = mb_strtolower($value);
            if ($address === $own) {
                $form->error($field, self::MESSAGES . 'proposal.speaker.own');
            } elseif (\in_array($address, [...$taken, ...$addresses], true)) {
                $form->error($field, self::MESSAGES . 'proposal.speaker.taken');
            } else {
                $addresses[] = $address;
            }
        }

        return $addresses;
    }

    /**
     * The submitted values of the fields of a form
     *
     * @param Form $form Form
     *
     * @return array<string, string>
     */
    private function values(Form $form): array
    {
        $values = [];
        foreach (array_keys($form->view()['fields']) as $field) {
            $values[$field] = $this->argument($field);
        }

        return $values;
    }

    /**
     * Check the values of a proposal
     *
     * @param Form                  $form   Form of the call
     * @param Call                  $call   Call
     * @param array<string, string> $values Submitted values
     *
     * @return ProposalData|null What the person entered, or NULL if the form has errors
     *
     * @throws LogicException If a field is not declared
     */
    private function check(Form $form, Call $call, array $values): ?ProposalData
    {
        $form->validate($values);
        $duration = (int) ($values['duration'] ?? 0);
        $chosen = ($values['duration'] ?? '') !== '';
        if ($call->durations !== [] && $chosen && !\in_array($duration, $call->durations, true)) {
            $form->error('duration', self::MESSAGES . 'proposal.duration.invalid');
        }

        $attendance = $values['attendance'] ?? ProposalData::IN_PERSON;
        if ($call->asksForRemote() && !\in_array($attendance, [ProposalData::IN_PERSON, ProposalData::MIXED], true)) {
            $form->error('attendance', self::MESSAGES . 'proposal.attendance.invalid');
        }

        // Who wants the ticket revenue of a workshop must be able to invoice it
        $revenue = ($values['revenue'] ?? '') === '1';
        $invoice = ($values['invoice'] ?? '') === '1';
        if ($revenue && !$invoice) {
            $form->error('invoice', self::MESSAGES . 'proposal.invoice.required');
        }

        if (!$form->isValid()) {
            return null;
        }

        return new ProposalData(
            $values['title'] ?? '',
            $values['summary'] ?? '',
            ProfileText::toHtml($values['description'] ?? ''),
            $call->durations === [] ? 0 : $duration,
            $call->asksForRemote() ? $attendance : ProposalData::IN_PERSON,
            $values['note'] ?? '',
            $revenue,
            $revenue && $invoice,
        );
    }
}
