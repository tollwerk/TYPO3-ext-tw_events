<?php

/**
 * Tests of the link to register during the ticket sales of an event
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwEvents
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-events
 */

declare(strict_types=1);

namespace Tollwerk\TwEvents\Tests\Unit\Domain\Model;

use DateMalformedStringException;
use DateTime;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use Tollwerk\TwEvents\Domain\Model\Event;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

/**
 * The link to register shows while the ticket sales of an event run, which its named points in time give
 *
 * The event starts on 1 June 2099 at 9:00 in Berlin. Its ticket sales run from 1 February to 1 May 2099, or, without
 * them, until it starts.
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwEvents
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-events
 */
final class EventTicketSalesTest extends UnitTestCase
{
    /**
     * Times and what the tickets say then
     *
     * @return iterable<string, array{string, boolean, boolean, string}> Time, whether the event has ticket sales,
     *                                                                    whether the link shows, and why it does not
     */
    public static function times(): iterable
    {
        yield 'before the ticket sales' => ['2099-01-15T12:00:00+01:00', true, false, 'upcoming'];
        yield 'during the ticket sales' => ['2099-03-15T12:00:00+01:00', true, true, ''];
        yield 'after the ticket sales' => ['2099-05-15T12:00:00+02:00', true, false, 'ended'];
        yield 'after the start' => ['2099-06-01T10:00:00+02:00', true, false, 'started'];
        yield 'without ticket sales' => ['2099-01-15T12:00:00+01:00', false, true, ''];
    }

    /**
     * The link shows during the ticket sales and before the event starts; else the tickets say why not
     *
     * @param string  $now    Time
     * @param boolean $sales  Whether the event has ticket sales
     * @param boolean $open   Whether the link shows
     * @param string  $reason Why it does not show
     *
     * @return void
     *
     * @throws DateMalformedStringException If a date is invalid
     */
    #[DataProvider('times')]
    public function testLinkShowsWhileTheTicketSalesRun(string $now, bool $sales, bool $open, string $reason): void
    {
        $event = $this->event($sales);
        $time = new DateTimeImmutable($now);

        self::assertSame($open, $event->getIsRegistrationOpen($time));
        self::assertSame($reason, $event->getRegistrationClosedReason($time));
    }

    /**
     * The ticket sales are in the time zone of the event, and the page changes when they start and end
     *
     * @return void
     *
     * @throws DateMalformedStringException If a date is invalid
     */
    public function testTicketSalesChangeThePage(): void
    {
        $event = $this->event(true);

        $start = $event->getTicketSalesStart();
        $end = $event->getTicketSalesEnd();
        self::assertNotNull($start);
        self::assertNotNull($end);
        self::assertSame('2099-02-01 10:00 Europe/Berlin', $start->format('Y-m-d H:i e'));

        $change = $event->getNextChange(new DateTimeImmutable('2099-01-15T12:00:00+01:00'));
        self::assertSame($start->getTimestamp(), $change?->getTimestamp());
        $change = $event->getNextChange(new DateTimeImmutable('2099-03-15T12:00:00+01:00'));
        self::assertSame($end->getTimestamp(), $change?->getTimestamp());
    }

    /**
     * An event on 1 June 2099 with a link to register, with or without ticket sales from 1 February to 1 May 2099
     *
     * @param boolean $sales Whether the event has ticket sales
     *
     * @return Event Event with its start, time zone and link
     *
     * @throws DateMalformedStringException If a date is invalid
     */
    private function event(bool $sales): Event
    {
        $event = new Event();
        $event->_setProperty('start', new DateTime('2099-06-01 09:00:00'));
        $event->_setProperty('timezone', 'Europe/Berlin');
        $event->_setProperty('ticketUrl', 'https://tickets.example.org');
        if ($sales) {
            $event->_setProperty('salesStartAt', new DateTimeImmutable('2099-02-01T10:00:00+01:00')->getTimestamp());
            $event->_setProperty('salesEndAt', new DateTimeImmutable('2099-05-01T10:00:00+02:00')->getTimestamp());
        }

        return $event;
    }
}
