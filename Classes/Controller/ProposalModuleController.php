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

use Doctrine\DBAL\Exception as DBALException;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Tollwerk\TwEvents\Backend\ProposalRows;
use TYPO3\CMS\Backend\Attribute\AsController;
use TYPO3\CMS\Backend\Routing\Exception\RouteNotFoundException;
use TYPO3\CMS\Backend\Routing\UriBuilder;
use TYPO3\CMS\Backend\Template\ModuleTemplateFactory;
use TYPO3\CMS\Backend\Utility\BackendUtility;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Localization\LanguageService;
use TYPO3\CMS\Core\Type\Bitmask\Permission;

/**
 * Backend module that lists the proposals in a folder
 *
 * Proposals lie in the folder of their event. The module lists those in the folder chosen in the page tree, grouped
 * by call, each with a link to its record; in an open call also its person and its further speakers. It needs read
 * access to the folder and to the table of proposals.
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwEvents
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-events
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
     * Constructor
     *
     * @param ModuleTemplateFactory $moduleTemplateFactory Factory of module templates
     * @param ProposalRows          $proposalRows          Proposals in a folder
     * @param UriBuilder            $uriBuilder            Addresses in the backend
     */
    public function __construct(
        private ModuleTemplateFactory $moduleTemplateFactory,
        private ProposalRows $proposalRows,
        private UriBuilder $uriBuilder,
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

        $calls = $allowed ? $this->proposalRows->onPage($id) : [];
        $return = (string) $this->uriBuilder->buildUriFromRoute(self::MODULE, ['id' => $id]);
        foreach ($calls as $index => $call) {
            foreach ($call['proposals'] as $number => $proposal) {
                $calls[$index]['proposals'][$number] = [
                    ...$proposal,
                    'edit' => $this->edit('tx_twevents_proposal', $proposal['uid'], $return),
                    'personEdit' => $proposal['person'] > 0
                        ? $this->edit('fe_users', $proposal['person'], $return)
                        : '',
                    'speakers' => array_map(fn(array $speaker): array => [
                        ...$speaker,
                        'edit' => $this->edit('fe_users', $speaker['person'], $return),
                    ], $proposal['speakers']),
                ];
            }
        }

        $view->assignMultiple(['page' => $id, 'allowed' => $allowed, 'calls' => $calls]);

        return $view->renderResponse('ProposalModule/Index');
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
