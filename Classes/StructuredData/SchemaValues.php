<?php

/**
 * Values of properties of schema.org
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwEvents
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-events
 */

declare(strict_types=1);

namespace Tollwerk\TwEvents\StructuredData;

use DateTimeImmutable;
use Tollwerk\TwEvents\Domain\Model\Organization;

/**
 * Values of properties of schema.org, for the graph of a page and for the feed of events
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwEvents
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-events
 */
final readonly class SchemaValues
{
    /**
     * Plain text of a text that may hold markup
     *
     * @param string $text Text
     *
     * @return string
     */
    public function text(string $text): string
    {
        // Line breaks and paragraphs separate words
        $text = strip_tags(str_replace(['<br', '</p>'], [' <br', ' </p>'], $text));
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5);

        return trim((string) preg_replace('/\s+/u', ' ', $text));
    }

    /**
     * Date in the format of schema.org
     *
     * @param DateTimeImmutable|null $date Date
     *
     * @return string|null Date, or NULL without one
     */
    public function date(?DateTimeImmutable $date): ?string
    {
        return $date?->format('c');
    }

    /**
     * Postal address of an organisation
     *
     * @param Organization $organization Organisation
     *
     * @return array<string, string>|null Address, or NULL without one
     */
    public function address(Organization $organization): ?array
    {
        $address = array_filter([
            '@type' => 'PostalAddress',
            'streetAddress' => $organization->getStreetAddress(),
            'postalCode' => $organization->getPostalCode(),
            'addressLocality' => $organization->getLocality(),
            'addressRegion' => $organization->getRegion(),
            'addressCountry' => $organization->getCountry(),
        ], $this->filled(...));

        return (\count($address) > 1) ? $address : null;
    }

    /**
     * Whether a property has a value
     *
     * @param mixed $value Value
     *
     * @return boolean
     */
    public function filled(mixed $value): bool
    {
        return !in_array($value, [null, '', []], true);
    }
}
