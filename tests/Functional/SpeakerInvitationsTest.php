<?php

/**
 * Further speakers join a proposal by accepting an invitation
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwEvents
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-events
 */

declare(strict_types=1);

namespace Tollwerk\TwEvents\Tests\Functional;

use DateTimeImmutable;
use Doctrine\DBAL\Exception as DBALException;
use InvalidArgumentException;
use LogicException;
use Override;
use Psr\Container\ContainerExceptionInterface;
use Psr\Http\Message\ServerRequestInterface;
use SodiumException;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Tollwerk\TwAccounts\Invitation\Invitation;
use Tollwerk\TwAccounts\Invitation\Invitations;
use Tollwerk\TwAccounts\Person\Accounts;
use Tollwerk\TwEvents\Call\Call;
use Tollwerk\TwEvents\Call\Calls;
use Tollwerk\TwEvents\Call\ProposalData;
use Tollwerk\TwEvents\Call\Proposals;
use Tollwerk\TwEvents\Call\SpeakerInvitations;
use TYPO3\CMS\Core\Core\SystemEnvironmentBuilder;
use TYPO3\CMS\Core\Crypto\Cipher\CipherException;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Http\Uri;
use TYPO3\CMS\Core\Routing\InvalidRouteArgumentsException;
use TYPO3\CMS\Core\Site\Entity\SiteLanguage;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;
use UnexpectedValueException;

/**
 * Further speakers join a proposal by accepting an invitation
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwEvents
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-events
 */
final class SpeakerInvitationsTest extends FunctionalTestCase
{
    /**
     * Extensions of the core to load
     *
     * @var array<non-empty-string>
     */
    #[Override]
    protected array $coreExtensionsToLoad = ['filemetadata', 'felogin', 'rte_ckeditor'];

    /**
     * Extensions to load
     *
     * @var array<non-empty-string>
     */
    #[Override]
    protected array $testExtensionsToLoad = [
        'tollwerk/tw-base',
        'tollwerk/tw-fields',
        'tollwerk/tw-antibot',
        'tollwerk/tw-accounts',
        'tollwerk/tw-events',
    ];

    /**
     * Mails go nowhere
     *
     * @var array<string, mixed>
     */
    #[Override]
    protected array $configurationToUseInTestInstance = [
        'MAIL' => ['transport' => 'null', 'defaultMailFromAddress' => 'hello@example.org'],
    ];

    /**
     * Import the calls and the people
     *
     * @return void
     */
    #[Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/Fixtures/Proposals.csv');
    }

    /**
     * An invitation names the proposal; accepting joins the person if the profile is complete and the proposal has
     * room, and a withdrawn proposal closes its invitations
     *
     * @return void
     *
     * @throws CipherException If the reference or the person cannot be encrypted
     * @throws ContainerExceptionInterface If a service is missing
     * @throws DBALException If the proposals or the invitations cannot be read or written
     * @throws InvalidArgumentException If an address is invalid
     * @throws InvalidRouteArgumentsException If the address of a page cannot be made
     * @throws LogicException If the hash of a reference cannot be made
     * @throws SodiumException If a key cannot be derived
     * @throws TransportExceptionInterface If a mail cannot be sent
     * @throws UnexpectedValueException If the page of the legal notice cannot be read
     */
    public function testInvitedPeopleJoinProposals(): void
    {
        $request = $this->request();
        $call = $this->get(Calls::class)->find(1);
        self::assertInstanceOf(Call::class, $call);
        $proposals = $this->get(Proposals::class);
        $now = new DateTimeImmutable('2026-12-01 12:00:00');
        $uid = $proposals->submit($call, 42, new ProposalData('Forms for everyone', '', ''), $now);
        $invitations = $this->get(Invitations::class);
        $invite = static fn(string $email): Invitation => $invitations->invite(
            $request,
            SpeakerInvitations::KIND,
            $email,
            (string) $uid,
            42,
            true,
        );

        $grace = $invite('grace@example.org');
        self::assertSame((string) $uid, $grace->reference);
        $handler = $this->get(SpeakerInvitations::class);
        self::assertSame(
            'Speaking along in “Forms for everyone”, Call for Presentations of Summit',
            $handler->describe($grace, $request),
        );

        // Grace lacks a biography and a photo, so the invitation stays open
        $reason = $this->answer($grace, 43);
        self::assertStringContainsString('Biography', $reason);
        self::assertSame([], $proposals->speakers($uid));

        $alan = $invite('alan@example.org');
        $katherine = $invite('katherine@example.org');
        self::assertSame('', $this->answer($alan, 44));
        self::assertSame('', $this->answer($katherine, 45));
        self::assertSame([44, 45], $proposals->speakers($uid));

        // Two further speakers are the most
        $edsger = $invite('edsger@example.org');
        $full = $this->answer($edsger, 46);
        self::assertSame('The proposal has all its speakers already.', $full);

        $submitted = $proposals->find($uid, 42);
        self::assertNotNull($submitted);
        $proposals->withdraw($call, $submitted, $now);
        self::assertSame('', $handler->describe($edsger, $request));
        $closed = $handler->accept($edsger, $this->person(46), $request);
        self::assertSame('The proposal was withdrawn or decided meanwhile.', $closed);
    }

    /**
     * Accept an invitation in the account of a person, which first takes the invitations to its address
     *
     * @param Invitation $invitation Invitation
     * @param integer    $person     Uid of the person
     *
     * @return string Why the person cannot accept; '' once accepted
     *
     * @throws ContainerExceptionInterface If a service is missing
     * @throws DBALException If the invitation cannot be read or written
     * @throws InvalidArgumentException If the address of the request is invalid
     * @throws CipherException If a secret invitation cannot be encrypted again
     * @throws LogicException If a hash cannot be made
     * @throws SodiumException If the key of the invitations cannot be derived
     */
    private function answer(Invitation $invitation, int $person): string
    {
        $invitations = $this->get(Invitations::class);
        $invitations->open($this->request(), $this->person($person));

        return $invitations->answer($this->request(), $this->person($person), $invitation->uid, true);
    }

    /**
     * Record of a person
     *
     * @param integer $uid Uid
     *
     * @return array<string, mixed>
     *
     * @throws ContainerExceptionInterface If a service is missing
     * @throws DBALException If the person cannot be read
     */
    private function person(int $uid): array
    {
        return $this->get(Accounts::class)->person($uid);
    }

    /**
     * Request of the frontend in English
     *
     * @return ServerRequestInterface
     *
     * @throws InvalidArgumentException If the address is invalid
     */
    private function request(): ServerRequestInterface
    {
        $language = new SiteLanguage(0, 'en_US.UTF-8', new Uri('/'), ['websiteTitle' => 'Example Website']);

        return new ServerRequest('https://example.org/')
            ->withAttribute('language', $language)
            ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_FE);
    }
}
