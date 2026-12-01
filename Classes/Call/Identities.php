<?php

/**
 * Who submitted or joined a proposal, hidden in anonymous calls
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

use SodiumException;
use TYPO3\CMS\Core\Crypto\Cipher\CipherException;
use TYPO3\CMS\Core\Crypto\Cipher\CipherService;
use TYPO3\CMS\Core\Crypto\Cipher\CipherValue;
use TYPO3\CMS\Core\Crypto\Cipher\KeyFactory;
use TYPO3\CMS\Core\Crypto\Cipher\SharedKey;
use TYPO3\CMS\Core\Crypto\HashAlgo;
use TYPO3\CMS\Core\Crypto\HashService;

/**
 * Who submitted or joined a proposal, hidden in anonymous calls
 *
 * In an anonymous call, the record that connects a proposal with a person holds the person encrypted, bound to the
 * proposal, so a copied identity does not decrypt at another proposal. The key derives from the encryption key of the
 * installation, which lies in the configuration of the server, not in the database: the identities are safe from the
 * jury, the editors, the backend and copies of the database, not from someone with access to the server. If the
 * encryption key is lost, so are the identities of open anonymous calls.
 *
 * A keyed hash of the person finds their own proposals in every call without decrypting any.
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwEvents
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-events
 */
final readonly class Identities
{
    /**
     * Constructor
     *
     * @param CipherService $cipherService Encryption
     * @param KeyFactory    $keyFactory    Keys
     * @param HashService   $hashService   Keyed hashes
     */
    public function __construct(
        private CipherService $cipherService,
        private KeyFactory $keyFactory,
        private HashService $hashService,
    ) {}

    /**
     * Encrypted person of a proposal
     *
     * @param integer $person   Uid of the person
     * @param integer $proposal Uid of the proposal, which the encryption authenticates
     *
     * @return string
     *
     * @throws CipherException If the key cannot be derived
     * @throws SodiumException If the key cannot be derived
     */
    public function encrypt(int $person, int $proposal): string
    {
        return $this->cipherService->encrypt((string) $person, $this->key(), $this->context($proposal))->encode();
    }

    /**
     * Person of a proposal from its encrypted identity
     *
     * @param string  $identity Encrypted identity
     * @param integer $proposal Uid of the proposal
     *
     * @return integer|null Uid of the person, or NULL if the identity does not decrypt
     */
    public function decrypt(string $identity, int $proposal): ?int
    {
        try {
            $person = $this->cipherService->decrypt(
                CipherValue::fromSerialized($identity),
                $this->key(),
                $this->context($proposal),
            );
        } catch (CipherException|SodiumException) {
            return null;
        }

        return ctype_digit($person) ? (int) $person : null;
    }

    /**
     * Keyed hash of a person, the same in every call
     *
     * @param integer $person Uid of the person
     *
     * @return string
     */
    public function lookup(int $person): string
    {
        return $this->hashService->hmac((string) $person, self::class, HashAlgo::SHA3_256);
    }

    /**
     * Key of the encryption, derived from the encryption key of the installation
     *
     * @return SharedKey
     *
     * @throws CipherException If the key cannot be derived
     * @throws SodiumException If the key cannot be derived
     */
    private function key(): SharedKey
    {
        return $this->keyFactory->deriveSharedKeyFromEncryptionKey(self::class);
    }

    /**
     * Data that the encryption authenticates
     *
     * @param integer $proposal Uid of the proposal
     *
     * @return string
     */
    private function context(int $proposal): string
    {
        return 'tx_twevents_proposal:' . $proposal;
    }
}
