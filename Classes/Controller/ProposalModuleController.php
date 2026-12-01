<?php

/**
 * Backend module that lists the proposals in a folder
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
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Tollwerk\TwEvents\Backend\ProposalRows;
use Tollwerk\TwEvents\Call\Call;
use Tollwerk\TwEvents\Call\Calls;
use Tollwerk\TwEvents\Call\Proposal;
use Tollwerk\TwEvents\Call\Proposals;
use Tollwerk\TwEvents\Call\ProposalStatus;
use Tollwerk\TwEvents\Call\Selection;
use Tollwerk\TwEvents\Call\Takeover;
use Tollwerk\TwEvents\Domain\LocalTime;
use TYPO3\CMS\Backend\Attribute\AsController;
use TYPO3\CMS\Backend\Routing\Exception\RouteNotFoundException;
use TYPO3\CMS\Backend\Routing\UriBuilder;
use TYPO3\CMS\Backend\Template\ModuleTemplateFactory;
use TYPO3\CMS\Backend\Utility\BackendUtility;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Exception;
use TYPO3\CMS\Core\Http\RedirectResponse;
use TYPO3\CMS\Core\Localization\LanguageService;
use TYPO3\CMS\Core\Messaging\FlashMessage;
use TYPO3\CMS\Core\Messaging\FlashMessageService;
use TYPO3\CMS\Core\Page\PageRenderer;
use TYPO3\CMS\Core\Type\Bitmask\Permission;
use TYPO3\CMS\Core\Type\ContextualFeedbackSeverity;

/**
 * Backend module that lists the proposals in a folder, and where the editors select them
 *
 * Proposals lie in the folder of their event. The module lists those in the folder chosen in the page tree, grouped
 * by call, each with a link to its record; in an open call also its person and its further speakers. It needs read
 * access to the folder and to the table of proposals. Editors who may change the proposals and the content of the
 * folder select, pass over and turn down proposals, and close the selection of a call.
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwEvents
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-events
 *
 * @phpstan-type CallRow array{call: integer, proposals: list<array{
 *     uid: integer,
 *     status: string,
 *     person: integer,
 *     session: integer,
 *     speakers: list<array{person: integer, name: string}>
 * }>}
 */
#[AsController]
final readonly class ProposalModuleController
{
    /**
     * Identifier of the module
     *
     * @var string
     */
    public const string MODULE = 'content_proposals';

    /**
     * Translations of the module
     *
     * @var string
     */
    private const string LABELS = 'tw_events.modules.proposals:';

    /**
     * Decisions on a proposal, by the value of their button
     *
     * @var list<string>
     */
    private const array DECISIONS = ['select', 'skip', 'reject', 'takeover'];

    /**
     * Constructor
     *
     * @param ModuleTemplateFactory $moduleTemplateFactory Factory of module templates
     * @param ProposalRows          $proposalRows          Proposals in a folder
     * @param UriBuilder            $uriBuilder            Addresses in the backend
     * @param Calls                 $calls                 Calls
     * @param Proposals             $proposals             Proposals
     * @param Selection             $selection             Selection of the proposals
     * @param FlashMessageService   $flashMessageService   Messages for the next page
     * @param PageRenderer          $pageRenderer          Page, for the confirmations
     * @param Takeover              $takeover              Takeover of confirmed proposals as sessions
     */
    public function __construct(
        private ModuleTemplateFactory $moduleTemplateFactory,
        private ProposalRows $proposalRows,
        private UriBuilder $uriBuilder,
        private Calls $calls,
        private Proposals $proposals,
        private Selection $selection,
        private FlashMessageService $flashMessageService,
        private PageRenderer $pageRenderer,
        private Takeover $takeover,
    ) {}

    /**
     * List the proposals in the chosen folder
     *
     * @param ServerRequestInterface $request Request
     *
     * @return ResponseInterface
     *
     * @throws DBALException If the proposals cannot be read
     * @throws RouteNotFoundException If the form of a record has no route
     */
    public function index(ServerRequestInterface $request): ResponseInterface
    {
        $query = $request->getQueryParams();
        $id = is_numeric($query['id'] ?? null) ? (int) $query['id'] : 0;
        $user = $this->backendUser();
        $clause = $user?->getPagePermsClause(Permission::PAGE_SHOW) ?? '';
        $page = $id > 0 ? BackendUtility::readPageAccess($id, $clause) : false;
        $allowed = \is_array($page) && $user?->check('tables_select', 'tx_twevents_proposal') === true;

        $view = $this->moduleTemplateFactory->create($request);
        $view->setTitle($this->languageService()?->sL(self::LABELS . 'title') ?? '');
        if (\is_array($page)) {
            $view->getDocHeaderComponent()->setPageBreadcrumb($page);
        }

        $return = (string) $this->uriBuilder->buildUriFromRoute(self::MODULE, ['id' => $id]);
        $editor = \is_array($page) && $this->isEditor($page);
        $calls = array_map(
            fn(array $call): array => $this->call($call, $editor, $return),
            $allowed ? $this->proposalRows->onPage($id) : [],
        );
        $this->pageRenderer->loadJavaScriptModule('@typo3/backend/modal.js');
        $view->assignMultiple([
            'page' => $id,
            'allowed' => $allowed,
            'calls' => $calls,
            'decide' => (string) $this->uriBuilder->buildUriFromRoute(self::MODULE . '.decide', ['id' => $id]),
        ]);

        return $view->renderResponse('ProposalModule/Index');
    }

    /**
     * Decide on a proposal, or close the selection of a call, and return to the list
     *
     * @param ServerRequestInterface $request Request
     *
     * @return ResponseInterface Redirect to the list
     *
     * @throws DBALException If the call or the proposal cannot be read or written
     * @throws RouteNotFoundException If the route of the module is missing
     * @throws Exception If the message cannot be queued
     * @throws InvalidArgumentException If the redirect cannot be built
     */
    public function decide(ServerRequestInterface $request): ResponseInterface
    {
        $query = $request->getQueryParams();
        $id = is_numeric($query['id'] ?? null) ? (int) $query['id'] : 0;
        $body = $request->getParsedBody();
        $body = \is_array($body) ? $body : [];
        $call = $this->calls->find(is_numeric($body['call'] ?? null) ? (int) $body['call'] : 0);
        $user = $this->backendUser();
        $clause = $user?->getPagePermsClause(Permission::PAGE_SHOW) ?? '';
        $page = $id > 0 ? BackendUtility::readPageAccess($id, $clause) : false;
        $decision = \is_string($body['decision'] ?? null) ? $body['decision'] : '';
        $done = $call instanceof Call && $call->pid === $id && \is_array($page) && $this->isEditor($page)
            ? $this->apply($call, $decision, is_numeric($body['proposal'] ?? null) ? (int) $body['proposal'] : 0)
            : null;
        $message = $done === null ? 'failed' : $decision;
        $this->flashMessageService->getMessageQueueByIdentifier()->enqueue(new FlashMessage(
            \sprintf($this->languageService()?->sL(self::LABELS . 'flash.' . $message) ?? '', $done ?? ''),
            '',
            $done === null ? ContextualFeedbackSeverity::ERROR : ContextualFeedbackSeverity::OK,
            true,
        ));

        // "See other", so that reloading the page does not send the form again
        return new RedirectResponse($this->uriBuilder->buildUriFromRoute(self::MODULE, ['id' => $id]), 303);
    }

    /**
     * A call of the list with the links of its proposals and, for an editor, the decisions on them
     *
     * @param CallRow $call   Call with its proposals
     * @param boolean $editor Whether the user decides on the proposals
     * @param string  $return Address of the list
     *
     * @return array<string, mixed>
     *
     * @throws DBALException If the call or its proposals cannot be read
     * @throws RouteNotFoundException If the form of a record has no route
     */
    private function call(array $call, bool $editor, string $return): array
    {
        $now = LocalTime::now();
        $object = $editor ? $this->calls->find($call['call']) : null;
        $deciding = $object instanceof Call && $this->selection->isDeciding($object, $now);
        $alternative = $object?->isAnonymous() === true ? 'skip' : 'reject';
        $proposals = array_map(fn(array $proposal): array => [
            ...$proposal,
            'decisions' => $deciding && $proposal['status'] === ProposalStatus::Submitted->value
                ? ['select', $alternative]
                : [],
            'takeover' => $editor
                && $proposal['status'] === ProposalStatus::Confirmed->value
                && $proposal['session'] === 0,
            'sessionEdit' => $proposal['session'] > 0
                ? $this->edit('tx_twevents_session', $proposal['session'], $return)
                : '',
            'edit' => $this->edit('tx_twevents_proposal', $proposal['uid'], $return),
            'personEdit' => $proposal['person'] > 0 ? $this->edit('fe_users', $proposal['person'], $return) : '',
            'speakers' => array_map(fn(array $speaker): array => [
                ...$speaker,
                'edit' => $this->edit('fe_users', $speaker['person'], $return),
            ], $proposal['speakers']),
        ], $call['proposals']);

        return [
            ...$call,
            'proposals' => $proposals,
            'deciding' => $deciding,
            'closable' => $deciding && $this->selection->canClose($object, $now),
            'closed' => $object?->selectionClosed,
        ];
    }

    /**
     * Apply a decision
     *
     * @param Call    $call     Call
     * @param string  $decision "select", "skip", "reject", "takeover" or "close"
     * @param integer $uid      Uid of the proposal; 0 to close the selection
     *
     * @return string|null Title of the proposal, or how many proposals were not selected; NULL if it failed
     *
     * @throws DBALException If the call or the proposal cannot be read or written
     */
    private function apply(Call $call, string $decision, int $uid): ?string
    {
        $now = new DateTimeImmutable();
        if ($decision === 'close') {
            $closed = $this->selection->close($call, $now);

            return $closed === null ? null : (string) $closed;
        }

        $proposal = $this->proposals->get($uid);
        if (!$proposal instanceof Proposal || !\in_array($decision, self::DECISIONS, true)) {
            return null;
        }

        if ($decision === 'takeover') {
            return $this->takeover->session($call, $proposal, $now) > 0 ? $proposal->data->title : null;
        }

        $done = match ($decision) {
            'select' => $this->selection->select($call, $proposal, $now),
            'skip' => $this->selection->skip($call, $proposal, $now),
            default => $this->selection->reject($call, $proposal, $now),
        };

        return $done ? $proposal->data->title : null;
    }

    /**
     * Whether the user may decide on the proposals in a folder: change the proposals and the content of the folder
     *
     * @param array<mixed> $page Folder
     *
     * @return boolean
     */
    private function isEditor(array $page): bool
    {
        $user = $this->backendUser();

        return $user instanceof BackendUserAuthentication
            && $user->check('tables_modify', 'tx_twevents_proposal')
            && $user->doesUserHaveAccess($page, Permission::CONTENT_EDIT);
    }

    /**
     * Address of the form of a record
     *
     * @param string  $table  Table
     * @param integer $uid    Uid of the record
     * @param string  $return Address to return to
     *
     * @return string
     *
     * @throws RouteNotFoundException If the form has no route
     */
    private function edit(string $table, int $uid, string $return): string
    {
        return (string) $this->uriBuilder->buildUriFromRoute('record_edit', [
            'edit' => [$table => [$uid => 'edit']],
            'returnUrl' => $return,
        ]);
    }

    /**
     * Backend user of the request
     *
     * @return BackendUserAuthentication|null User, or NULL outside the backend
     */
    private function backendUser(): ?BackendUserAuthentication
    {
        $user = $GLOBALS['BE_USER'] ?? null;

        return $user instanceof BackendUserAuthentication ? $user : null;
    }

    /**
     * Language of the backend user
     *
     * @return LanguageService|null Language, or NULL outside the backend
     */
    private function languageService(): ?LanguageService
    {
        $language = $GLOBALS['LANG'] ?? null;

        return $language instanceof LanguageService ? $language : null;
    }
}
