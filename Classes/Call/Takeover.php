<?php

/**
 * Take over a confirmed proposal as a hidden session of its event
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
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\DataHandling\Model\RecordStateFactory;
use TYPO3\CMS\Core\DataHandling\SlugHelper;
use TYPO3\CMS\Core\Exception\SiteNotFoundException;
use TYPO3\CMS\Core\Schema\Exception\UndefinedSchemaException;
use TYPO3\CMS\Core\Schema\TcaSchemaFactory;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Take over a confirmed proposal as a hidden session of its event
 *
 * The session has the kind of the call as its type, the title, the texts, the duration and the attendance mode of the
 * proposal, and all its people as speakers, the person who submitted it first. It has no start yet and stays hidden:
 * the editors give it its place in the schedule and show it, and only then do its speakers become public. The
 * proposal remembers its session, so that nothing is taken over twice. The person who confirms is no editor, so the
 * session is written directly, not through the DataHandler; a hidden session leaves no page to clear from the cache.
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwEvents
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-events
 */
final readonly class Takeover
{
    /**
     * Table of the sessions
     *
     * @var string
     */
    private const string SESSIONS = 'tx_twevents_session';

    /**
     * Speakers of the sessions
     *
     * @var string
     */
    private const string SPEAKERS = 'tx_twevents_session_speaker_mm';

    /**
     * Constructor
     *
     * @param Proposals        $proposals        Proposals, for their people
     * @param ConnectionPool   $connectionPool   Database
     * @param TcaSchemaFactory $tcaSchemaFactory Schemas of the tables, for the address of a session
     */
    public function __construct(
        private Proposals $proposals,
        private ConnectionPool $connectionPool,
        private TcaSchemaFactory $tcaSchemaFactory,
    ) {}

    /**
     * Take over a confirmed proposal as a hidden session, unless it has one already
     *
     * @param Call              $call     Call of the proposal
     * @param Proposal          $proposal Confirmed proposal
     * @param DateTimeImmutable $now      Time
     *
     * @return integer Uid of the session; 0 if the proposal is not confirmed
     *
     * @throws DBALException If the session cannot be written
     */
    public function session(Call $call, Proposal $proposal, DateTimeImmutable $now): int
    {
        if ($proposal->status !== ProposalStatus::Confirmed || $proposal->call !== $call->uid) {
            return 0;
        }

        $existing = $this->existing($proposal->uid);
        if ($existing > 0) {
            return $existing;
        }

        $people = $this->proposals->people($proposal->uid);
        $connection = $this->connectionPool->getConnectionForTable(self::SESSIONS);

        return $connection->transactional(function (Connection $connection) use ($call, $proposal, $people, $now): int {
            $time = $now->getTimestamp();
            $session = [
                'pid' => $call->pid,
                'event' => $call->event,
                'hidden' => 1,
                'title' => $proposal->data->title,
                'type' => $call->kind->value,
                'duration' => $proposal->data->duration,
                'attendance_mode' => $proposal->data->attendanceMode === ProposalData::MIXED
                    ? ProposalData::MIXED
                    : ProposalData::IN_PERSON,
                'summary' => $proposal->data->summary,
                'description' => $proposal->data->description,
                'speakers' => \count($people),
                'crdate' => $time,
                'tstamp' => $time,
            ];
            $connection->insert(self::SESSIONS, [...$session, 'slug' => $this->slug($session)]);
            $uid = (int) $connection->lastInsertId();
            foreach ($people as $sorting => $person) {
                $connection->insert(self::SPEAKERS, [
                    'uid_local' => $uid,
                    'uid_foreign' => $person,
                    'sorting' => $sorting + 1,
                    'sorting_foreign' => 0,
                ]);
            }

            $connection->update('tx_twevents_proposal', ['session' => $uid, 'tstamp' => $time], [
                'uid' => $proposal->uid,
            ]);
            // The inline field of the event counts its sessions
            $events = $connection->createQueryBuilder();
            $events->update('tx_twevents_event')
                ->set('sessions', $events->quoteIdentifier('sessions') . ' + 1', false)
                ->where($events->expr()->eq('uid', $events->createNamedParameter($call->event, Connection::PARAM_INT)))
                ->executeStatement();

            return $uid;
        });
    }

    /**
     * The session a proposal was taken over as
     *
     * @param integer $proposal Uid of the proposal
     *
     * @return integer Uid of the session; 0 if it has none
     *
     * @throws DBALException If the proposal cannot be read
     */
    public function existing(int $proposal): int
    {
        $session = $this->connectionPool->getConnectionForTable('tx_twevents_proposal')
            ->select(['session'], 'tx_twevents_proposal', ['uid' => $proposal])
            ->fetchOne();

        return is_numeric($session) ? (int) $session : 0;
    }

    /**
     * A unique address segment for a new session, from its title
     *
     * @param array<string, mixed> $session Session
     *
     * @return string Segment; empty if none can be made, which the editors then make in the form of the session
     */
    private function slug(array $session): string
    {
        try {
            $config = $this->tcaSchemaFactory->get(self::SESSIONS)->getField('slug')->getConfiguration();
            $helper = GeneralUtility::makeInstance(SlugHelper::class, self::SESSIONS, 'slug', $config);
            $pid = \is_int($session['pid'] ?? null) ? $session['pid'] : 0;
            $state = RecordStateFactory::forName(self::SESSIONS)->fromArray($session, $pid, 'NEW');

            return $helper->buildSlugForUniqueInTable($helper->generate($session, $pid), $state);
        } catch (SiteNotFoundException|InvalidArgumentException|UndefinedSchemaException) {
            return '';
        }
    }
}
