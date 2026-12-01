<?php

/**
 * Further speakers of a proposal, as the person who submitted it manages them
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
use LogicException;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Log\LoggerInterface;
use Throwable;
use Tollwerk\TwAccounts\Invitation\Invitation;
use Tollwerk\TwAccounts\Invitation\Invitations;
use Tollwerk\TwAccounts\Invitation\Status;
use Tollwerk\TwAccounts\Person\Accounts;

/**
 * Further speakers of a proposal, as the person who submitted it manages them
 *
 * A proposal has room for SpeakerInvitations::FURTHER further speakers; open invitations take room like the people
 * who accepted. The person who submitted the proposal invites addresses, withdraws open invitations and removes
 * people who accepted, until the editors decide; further speakers step back themselves.
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwEvents
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-events
 */
final readonly class ProposalSpeakers
{
    /**
     * Constructor
     *
     * @param Proposals       $proposals   Proposals
     * @param Invitations     $invitations Invitations of tw_accounts
     * @param Accounts        $accounts    Accounts of people
     * @param LoggerInterface $logger      Logger, for invitations that cannot be sent
     */
    public function __construct(
        private Proposals $proposals,
        private Invitations $invitations,
        private Accounts $accounts,
        private LoggerInterface $logger,
    ) {}

    /**
     * Further speakers of a proposal and the invitations that are open or declined, the oldest first
     *
     * @param integer $proposal Uid of the proposal
     *
     * @return list<array{state: 'speaker'|'open'|'declined', uid: integer, label: string}> The uid of the person for a
     *     speaker, of the invitation otherwise; the label is the name of a speaker or the invited address
     *
     * @throws DBALException If they cannot be read
     * @throws LogicException If the hash of the reference cannot be made
     */
    public function of(int $proposal): array
    {
        $speakers = [];
        foreach ($this->proposals->speakers($proposal) as $person) {
            $speakers[] = [
                'state' => 'speaker',
                'uid' => $person,
                'label' => Accounts::name($this->accounts->person($person)),
            ];
        }

        foreach ($this->invitations($proposal) as $invitation) {
            if ($invitation->status !== Status::Open && $invitation->status !== Status::Declined) {
                continue;
            }

            $speakers[] = [
                'state' => $invitation->status === Status::Open ? 'open' : 'declined',
                'uid' => $invitation->uid,
                'label' => $invitation->email,
            ];
        }

        return $speakers;
    }

    /**
     * How many further speakers a proposal can still invite
     *
     * @param integer $proposal Uid of the proposal; 0 for a new one
     *
     * @return integer
     *
     * @throws DBALException If the speakers or the invitations cannot be read
     * @throws LogicException If the hash of the reference cannot be made
     */
    public function room(int $proposal): int
    {
        if ($proposal === 0) {
            return SpeakerInvitations::FURTHER;
        }

        $taken = \count(array_filter(
            $this->of($proposal),
            static fn(array $speaker): bool => $speaker['state'] !== 'declined',
        ));

        return max(0, SpeakerInvitations::FURTHER - $taken);
    }

    /**
     * Addresses a proposal cannot invite again: of its people and of its open invitations
     *
     * @param integer $proposal Uid of the proposal; 0 for a new one
     *
     * @return list<string> Addresses in lower case
     *
     * @throws DBALException If the speakers or the invitations cannot be read
     * @throws LogicException If the hash of the reference cannot be made
     */
    public function taken(int $proposal): array
    {
        if ($proposal === 0) {
            return [];
        }

        $taken = [];
        foreach ($this->proposals->speakers($proposal) as $person) {
            $taken[] = mb_strtolower(trim(Accounts::text($this->accounts->person($person)['email'] ?? null)));
        }

        foreach ($this->invitations($proposal) as $invitation) {
            if ($invitation->status !== Status::Open) {
                continue;
            }

            $taken[] = $invitation->email;
        }

        return $taken;
    }

    /**
     * Invite addresses to speak along in a proposal; an invitation whose mail fails is logged and left out
     *
     * @param ServerRequestInterface $request   Request, for the site and the language of the mails
     * @param Call                   $call      Call of the proposal
     * @param integer                $proposal  Uid of the proposal
     * @param integer                $inviter   Uid of the person who submitted it
     * @param list<string>           $addresses Addresses to invite
     *
     * @return void
     */
    public function invite(
        ServerRequestInterface $request,
        Call $call,
        int $proposal,
        int $inviter,
        array $addresses,
    ): void {
        foreach ($addresses as $address) {
            try {
                $this->invitations->invite(
                    $request,
                    SpeakerInvitations::KIND,
                    $address,
                    (string) $proposal,
                    $inviter,
                    $call->isAnonymous(),
                );
            } catch (Throwable $exception) {
                $this->logger->error('An invitation to speak along could not be sent', [
                    'proposal' => $proposal,
                    'exception' => $exception,
                ]);
            }
        }
    }

    /**
     * Withdraw an open invitation of a proposal
     *
     * @param integer $proposal   Uid of the proposal
     * @param integer $invitation Uid of the invitation
     *
     * @return boolean Whether it was withdrawn; false if it is no longer open or belongs to another proposal
     *
     * @throws DBALException If it cannot be read or written
     * @throws LogicException If the hash of the reference cannot be made
     */
    public function revoke(int $proposal, int $invitation): bool
    {
        $found = array_find(
            $this->invitations($proposal),
            static fn(Invitation $open): bool => $open->uid === $invitation && $open->status === Status::Open,
        );

        return $found instanceof Invitation && $this->invitations->withdraw($found);
    }

    /**
     * Withdraw all open invitations of a proposal, such as when it is withdrawn
     *
     * @param integer $proposal Uid of the proposal
     *
     * @return void
     *
     * @throws DBALException If they cannot be read or written
     * @throws LogicException If the hash of the reference cannot be made
     */
    public function close(int $proposal): void
    {
        foreach ($this->invitations($proposal) as $invitation) {
            if ($invitation->status !== Status::Open) {
                continue;
            }

            $this->invitations->withdraw($invitation);
        }
    }

    /**
     * Invitations of a proposal in any state, the oldest first
     *
     * @param integer $proposal Uid of the proposal
     *
     * @return list<Invitation>
     *
     * @throws DBALException If they cannot be read
     * @throws LogicException If the hash of the reference cannot be made
     */
    private function invitations(int $proposal): array
    {
        return $this->invitations->forReference(SpeakerInvitations::KIND, (string) $proposal);
    }
}
