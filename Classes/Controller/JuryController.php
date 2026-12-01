<?php

/**
 * The page of the jury: its calls, their rankings and proposals, the ratings and the meeting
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
use Doctrine\DBAL\Exception as DBALException;
use InvalidArgumentException;
use Psr\Container\ContainerExceptionInterface;
use Psr\Http\Message\ResponseInterface;
use RuntimeException;
use Tollwerk\TwAccounts\Configuration\SitePages;
use Tollwerk\TwAccounts\Person\Accounts;
use Tollwerk\TwEvents\Call\Call;
use Tollwerk\TwEvents\Call\Calls;
use Tollwerk\TwEvents\Call\Jury;
use Tollwerk\TwEvents\Call\JuryMeeting;
use Tollwerk\TwEvents\Call\JuryView;
use Tollwerk\TwEvents\Call\Proposal;
use Tollwerk\TwEvents\Call\Rating;
use Tollwerk\TwEvents\Domain\LocalTime;
use Tollwerk\TwFields\Exception\LogicException;
use Tollwerk\TwFields\Form\Form;
use Tollwerk\TwFields\Form\FormFactory;
use Tollwerk\TwFields\Validation\Rules;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Context\Exception\AspectNotFoundException;
use TYPO3\CMS\Core\Http\PropagateResponseException;
use TYPO3\CMS\Core\Http\RedirectResponse;
use TYPO3\CMS\Extbase\Mvc\Controller\ActionController;
use TYPO3\CMS\Frontend\Authentication\FrontendUserAuthentication;

/**
 * The page of the jury: its calls, their rankings and proposals, the ratings and the meeting
 *
 * The page lists the anonymous calls whose jury or lead the signed-in person belongs to. Members rate the proposals
 * of a closed call and finish; the lead starts the meeting, orders the proposals and closes the jury. Everything
 * works with forms and links, without JavaScript; each change redirects to the page again.
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwEvents
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-events
 */
final class JuryController extends ActionController
{
    /**
     * Namespace of the arguments
     *
     * @var string
     */
    public const string PREFIX = 'tx_twevents_jury';

    /**
     * Translations
     *
     * @var string
     */
    private const string MESSAGES = 'tw_events.messages:';

    /**
     * Key of what just succeeded in the session
     *
     * @var string
     */
    private const string DONE = 'tw_events.jury.done';

    /**
     * Most characters of a note
     *
     * @var integer
     */
    private const int NOTE = 2000;

    /**
     * Confirmations the page asks for before an irreversible step
     *
     * @var list<string>
     */
    private const array CONFIRMATIONS = ['finish', 'start', 'decide'];

    /**
     * Constructor
     *
     * @param Calls       $calls       Calls
     * @param Jury        $jury        Jury
     * @param JuryMeeting $meeting     Meeting of the jury
     * @param JuryView    $juryView    What the page shows
     * @param FormFactory $formFactory Forms of tw_fields
     * @param Context     $context     Context, for the groups of the person
     */
    public function __construct(
        private readonly Calls $calls,
        private readonly Jury $jury,
        private readonly JuryMeeting $meeting,
        private readonly JuryView $juryView,
        private readonly FormFactory $formFactory,
        private readonly Context $context,
    ) {}

    /**
     * Show the calls of the jury, a call or a proposal, and do what a form asks for
     *
     * @return ResponseInterface
     *
     * @throws AspectNotFoundException If the groups of the person are unknown
     * @throws ContainerExceptionInterface If a page setting is not defined
     * @throws DBALException If the jury cannot be read or written
     * @throws InvalidArgumentException If the group of the jury cannot be searched for
     * @throws LogicException If the rules of the form are invalid
     * @throws PropagateResponseException To redirect after a change
     * @throws RuntimeException If the database cannot search the lists of groups
     */
    public function showAction(): ResponseInterface
    {
        $user = $this->request->getAttribute('frontend.user');
        $signedIn = $user instanceof FrontendUserAuthentication && \is_array($user->user);
        $person = $signedIn ? Accounts::uid($user->user) : 0;
        $this->view->assignMultiple([
            'prefix' => self::PREFIX,
            'signIn' => SitePages::page($this->request, 'signIn'),
            'redirect' => $this->request->getUri()->getPath(),
        ]);
        if (!$user instanceof FrontendUserAuthentication || $person === 0) {
            return $this->htmlResponse();
        }

        $now = LocalTime::now();
        $groups = $this->groups();
        $calls = $this->calls->ofJury($groups);
        $uid = $this->uidArgument('call');
        $call = array_find($calls, static fn(Call $one): bool => $one->uid === $uid);
        if (!$call instanceof Call) {
            $this->view->assignMultiple(['person' => true, 'calls' => $this->juryView->calls($calls, $now)]);

            return $this->htmlResponse();
        }

        $member = $this->jury->isMember($call, $groups);
        $lead = $this->jury->isLead($call, $groups);
        $form = $this->form();
        $values = [];
        if ($this->request->getMethod() === 'POST') {
            $values = $this->dispatch($call, $person, $member, $lead, $form, $user, $now);
        }

        $view = $this->juryView->call($call, $person, $member, $now, $this->request);
        $proposal = $this->juryView->proposal($view, $this->uidArgument('proposal'), $person);
        $done = $user->getSessionData(self::DONE);
        $user->setAndSaveSessionData(self::DONE, null);
        $this->view->assignMultiple([
            ...$view,
            'person' => true,
            'lead' => $lead,
            'shown' => $proposal,
            'form' => $form->view(),
            'values' => $values === [] ? $this->values($proposal) : $values,
            'asking' => \in_array($this->argument('ask'), self::CONFIRMATIONS, true) ? $this->argument('ask') : '',
            'done' => \is_string($done) ? $done : '',
            'here' => $this->here($call, $proposal === null ? 0 : $this->uidArgument('proposal')),
        ]);

        return $this->htmlResponse();
    }

    /**
     * Do what a form asks for, and redirect if it succeeds
     *
     * @param Call                       $call   Call
     * @param integer                    $person Uid of the person
     * @param boolean                    $member Whether the person is a member of the jury
     * @param boolean                    $lead   Whether the person leads the meeting
     * @param Form                       $form   Form of a rating
     * @param FrontendUserAuthentication $user   Session of the person
     * @param DateTimeImmutable          $now    Time
     *
     * @return array<string, string> Submitted values of a rating that is not valid
     *
     * @throws DBALException If the jury cannot be read or written
     * @throws InvalidArgumentException If the group of the jury cannot be searched for
     * @throws LogicException If a field is not declared
     * @throws PropagateResponseException To redirect after a change
     * @throws RuntimeException If the database cannot search the lists of groups
     */
    private function dispatch(
        Call $call,
        int $person,
        bool $member,
        bool $lead,
        Form $form,
        FrontendUserAuthentication $user,
        DateTimeImmutable $now,
    ): array {
        if ($member && $this->argument('rate') !== '') {
            return $this->rate($call, $person, $form, $user, $now);
        }

        $up = $this->uidArgument('up');
        $moved = $up > 0 ? $up : $this->uidArgument('down');
        $step = match (true) {
            $member && $this->argument('finish') === '1' => 'finished',
            $lead && $this->argument('start') === '1' => 'started',
            $lead && $moved > 0 => 'moved',
            $lead && $this->argument('decide') === '1' => 'decided',
            default => '',
        };
        $done = match ($step) {
            'finished' => $this->meeting->finish($call, $person, $now),
            'started' => $this->meeting->start($call, $now),
            'moved' => $this->meeting->move($call, $moved, $up > 0, $now),
            'decided' => $this->meeting->decide($call, $now),
            default => false,
        };
        if ($done) {
            $this->succeeded($user, $step, $call, 0, $step === 'moved' ? 'jury-proposal-' . $moved : 'jury-title');
        }

        return [];
    }

    /**
     * Store the rating of a proposal, and redirect to it or to the next one
     *
     * @param Call                       $call   Call
     * @param integer                    $person Uid of the member
     * @param Form                       $form   Form of a rating
     * @param FrontendUserAuthentication $user   Session of the member
     * @param DateTimeImmutable          $now    Time
     *
     * @return array<string, string> Submitted values if they are not valid
     *
     * @throws DBALException If the rating cannot be read or written
     * @throws InvalidArgumentException If the address of the page is invalid
     * @throws LogicException If a field is not declared
     * @throws PropagateResponseException To redirect once it is stored
     */
    private function rate(
        Call $call,
        int $person,
        Form $form,
        FrontendUserAuthentication $user,
        DateTimeImmutable $now,
    ): array {
        $values = [];
        foreach (['rating', 'x', 'y', 'note'] as $field) {
            $values[$field] = $this->argument($field);
        }

        $form->validate($values);
        foreach (['rating', 'x', 'y'] as $field) {
            $value = (int) $values[$field];
            if ($values[$field] === '' || ($value >= Rating::LOWEST && $value <= Rating::HIGHEST)) {
                continue;
            }

            $form->error($field, self::MESSAGES . 'jury.scale.invalid');
        }

        $uid = $this->uidArgument('proposal');
        $proposal = array_find($this->jury->proposals($call), static fn(Proposal $one): bool => $one->uid === $uid);
        if (!$form->isValid() || !$proposal instanceof Proposal) {
            return $values;
        }

        $rating = new Rating((int) $values['rating'], (int) $values['x'], (int) $values['y'], $values['note']);
        if (!$this->jury->rate($call, $proposal, $person, $rating, $now)) {
            $form->formError(self::MESSAGES . 'jury.rate.closed');

            return $values;
        }

        $view = $this->juryView->proposal(['call' => $call], $uid, $person);
        $next = $this->argument('rate') === 'next' && \is_int($view['next'] ?? null) ? $view['next'] : 0;
        $section = $next > 0 ? 'jury-proposal-title' : 'jury-status';
        $this->succeeded($user, 'rated', $call, $next > 0 ? $next : $uid, $section);
    }

    /**
     * Remember what succeeded and show the page again
     *
     * @param FrontendUserAuthentication $user     Session of the person
     * @param string                     $done     What succeeded
     * @param Call                       $call     Call
     * @param integer                    $proposal Uid of the proposal to show; 0 for the call
     * @param string                     $section  Id to jump to
     *
     * @return never
     *
     * @throws InvalidArgumentException If the address of the page is invalid
     * @throws PropagateResponseException Always, with the redirect
     */
    private function succeeded(
        FrontendUserAuthentication $user,
        string $done,
        Call $call,
        int $proposal,
        string $section,
    ): never {
        $user->setAndSaveSessionData(self::DONE, $done);

        throw new PropagateResponseException(
            new RedirectResponse($this->here($call, $proposal) . '#' . $section, 303),
            1796200001,
        );
    }

    /**
     * Address of the page with a call and, if wanted, one of its proposals
     *
     * @param Call    $call     Call
     * @param integer $proposal Uid of the proposal; 0 for the call
     *
     * @return string
     */
    private function here(Call $call, int $proposal): string
    {
        $arguments = ['call' => $call->uid, ...($proposal > 0 ? ['proposal' => $proposal] : [])];

        return $this->uriBuilder->reset()->uriFor('show', $arguments);
    }

    /**
     * The form of a rating
     *
     * @return Form
     *
     * @throws LogicException If the rules of the form are invalid
     */
    private function form(): Form
    {
        $form = $this->formFactory->create($this->request, 'jury', self::MESSAGES . 'jury', self::PREFIX);
        $form->field('rating', self::MESSAGES . 'jury.rating', new Rules(true, 'radio'));
        $form->field('x', self::MESSAGES . 'jury.x', new Rules(true, 'radio'));
        $form->field('y', self::MESSAGES . 'jury.y', new Rules(true, 'radio'));

        return $form->field('note', self::MESSAGES . 'jury.note', new Rules(type: 'textarea', maxLength: self::NOTE));
    }

    /**
     * The values of the form from the own rating of a proposal
     *
     * @param array<string, mixed>|null $proposal View of the proposal
     *
     * @return array<string, string|integer>
     */
    private function values(?array $proposal): array
    {
        $own = $proposal['own'] ?? null;

        return $own instanceof Rating
            ? ['rating' => $own->rating, 'x' => $own->x, 'y' => $own->y, 'note' => $own->note]
            : ['rating' => 0, 'x' => 0, 'y' => 0, 'note' => ''];
    }

    /**
     * Uids of the groups of the signed-in person
     *
     * @return list<integer>
     *
     * @throws AspectNotFoundException If the groups of the person are unknown
     */
    private function groups(): array
    {
        $groups = $this->context->getPropertyFromAspect('frontend.user', 'groupIds', []);
        $groups = \is_array($groups) ? $groups : [];

        return array_values(array_filter(
            array_map(static fn(mixed $group): int => is_numeric($group) ? (int) $group : 0, $groups),
            static fn(int $group): bool => $group > 0,
        ));
    }

    /**
     * A text argument
     *
     * @param string $name Name
     *
     * @return string
     */
    private function argument(string $name): string
    {
        $value = $this->request->hasArgument($name) ? $this->request->getArgument($name) : '';

        return \is_string($value) ? trim($value) : '';
    }

    /**
     * A uid argument
     *
     * @param string $name Name
     *
     * @return integer The uid; 0 if it is missing or not a number
     */
    private function uidArgument(string $name): int
    {
        $value = $this->argument($name);

        return ctype_digit($value) ? (int) $value : 0;
    }
}
