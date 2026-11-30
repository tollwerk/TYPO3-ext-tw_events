<?php

/**
 * Tests of the kinds of named points in time
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwEvents
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-events
 */

declare(strict_types=1);

namespace Tollwerk\TwEvents\Tests\Unit\Domain;

use Tollwerk\TwEvents\Domain\MilestoneKind;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

/**
 * Kinds of named points in time
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwEvents
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-events
 */
final class MilestoneKindTest extends UnitTestCase
{
    /**
     * An announcement only happens; every other kind lasts until an end
     *
     * @return void
     */
    public function testOnlyTheAnnouncementHasNoEnd(): void
    {
        foreach (MilestoneKind::cases() as $kind) {
            self::assertSame($kind !== MilestoneKind::Announcement, $kind->hasEnd(), $kind->value);
        }
    }

    /**
     * Each kind has a label of its own among the labels of the database
     *
     * @return void
     */
    public function testLabelsNameTheKind(): void
    {
        self::assertSame('tw_events.db:tx_twevents_milestone.kind.tickets', MilestoneKind::Tickets->label());
    }
}
