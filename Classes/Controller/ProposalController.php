<?php

/**
 * The form of a call: submit a proposal and see the own ones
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

use Doctrine\DBAL\Exception as DBALException;
use InvalidArgumentException;
use Psr\Container\ContainerExceptionInterface;
use Psr\Http\Message\ResponseInterface;
use SodiumException;
use Tollwerk\TwAccounts\Configuration\SitePages;
use Tollwerk\TwAccounts\Person\Accounts;
use Tollwerk\TwAccounts\Person\ProfileCheck;
use Tollwerk\TwAccounts\Person\ProfileText;
use Tollwerk\TwEvents\Call\Call;
use Tollwerk\TwEvents\Call\Calls;
use Tollwerk\TwEvents\Call\ProposalData;
use Tollwerk\TwEvents\Call\Proposals;
use Tollwerk\TwEvents\Domain\CallKind;
use Tollwerk\TwEvents\Domain\LocalTime;
use Tollwerk\TwFields\Exception\LogicException;
use Tollwerk\TwFields\Form\Form;
use Tollwerk\TwFields\Form\FormFactory;
use Tollwerk\TwFields\Validation\Rules;
use TYPO3\CMS\Core\Crypto\Cipher\CipherException;
use TYPO3\CMS\Core\Http\PropagateResponseException;
use TYPO3\CMS\Core\Http\RedirectResponse;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Extbase\Mvc\Controller\ActionController;
use TYPO3\CMS\Frontend\Authentication\FrontendUserAuthentication;
use TYPO3\CMS\Frontend\ContentObject\ContentObjectRenderer;

/**
 * The form of a call: submit a proposal and see the own ones
 *
 * The page of a call stays in the cache and renders this plugin uncached, with the uids of the event and the call as
 * the data of its content object. Only a person with an account and a valid profile submits; workshops also need a
 * tagline. The form works without JavaScript: the server checks every value, and after a proposal is submitted, the
 * browser loads the page again, so that reloading sends nothing twice.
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
    private const array LENGTHS = ['title' => 100, 'summary' => 500, 'description' => 5000, 'note' => 2000];

    /**
     * Constructor
     *
     * @param Calls        $calls        Calls of events
     * @param Proposals    $proposals    Proposals
     * @param Accounts     $accounts     Accounts of people
     * @param ProfileCheck $profileCheck Whether a profile is complete
     * @param FormFactory  $formFactory  Forms of tw_fields
     */
    public function __construct(
        private readonly Calls $calls,
        private readonly Proposals $proposals,
        private readonly Accounts $accounts,
        private readonly ProfileCheck $profileCheck,
        private readonly FormFactory $formFactory,
    ) {}

    /**
     * Show the form of the call and the own proposals, and submit a proposal
     *
     * @return ResponseInterface
     *
     * @throws DBALException If the call or the proposals cannot be read or written
     * @throws CipherException If the person cannot be encrypted
     * @throws SodiumException If the person cannot be encrypted
     * @throws LogicException If the rules of the form are invalid
     * @throws PropagateResponseException To load the page again after a proposal is submitted
     * @throws ContainerExceptionInterface If a page setting is not defined
     * @throws InvalidArgumentException If the address of the page is invalid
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
        $form = $this->form($call);
        $values = [];
        if ($this->request->getMethod() === 'POST' && $call->isOpen($now) && $missing === []) {
            $values = $this->values($form);
            $data = $this->check($form, $call, $values);
            if ($data instanceof ProposalData) {
                $this->proposals->submit($call, $uid, $data, $now);
                $user->setAndSaveSessionData(self::DONE, 'submitted');

                throw new PropagateResponseException(
                    new RedirectResponse((string) $this->request->getUri()->withQuery('')->withFragment(''), 303),
                    1796112001,
                );
            }
        }

        $done = $user->getSessionData(self::DONE);
        if (\is_string($done)) {
            $user->setAndSaveSessionData(self::DONE, null);
        }

        $this->view->assignMultiple([
            'person' => $person,
            'missing' => $missing,
            'form' => $form->view(),
            'values' => $values,
            'durations' => $call->durations,
            'done' => \is_string($done) ? $done : '',
            'own' => $this->proposals->ofPerson($uid, $call->uid),
        ]);

        return $this->htmlResponse();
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
     * @param Call $call Call
     *
     * @return Form
     *
     * @throws LogicException If the rules are invalid
     */
    private function form(Call $call): Form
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

        $form->field(
            'note',
            self::MESSAGES . 'proposal.note.' . ($call->isAnonymous() ? 'jury' : 'editors'),
            new Rules(type: 'textarea', maxLength: self::LENGTHS['note']),
        );

        return $form->field('consent', self::MESSAGES . 'proposal.consent', new Rules(true, 'checkbox'));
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
            $value = $this->request->hasArgument($field) ? $this->request->getArgument($field) : '';
            $values[$field] = \is_string($value) ? trim($value) : '';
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
