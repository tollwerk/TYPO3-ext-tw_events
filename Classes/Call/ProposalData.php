<?php

/**
 * What a person enters for a proposal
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

/**
 * What a person enters for a proposal
 *
 * Title, summary, description and duration are those of a session, so an accepted proposal becomes one unchanged.
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwEvents
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-events
 */
final readonly class ProposalData
{
    /**
     * Attendance mode of a session in person only
     *
     * @var string
     */
    public const string IN_PERSON = 'offline';

    /**
     * Attendance mode of a session in person and remotely
     *
     * @var string
     */
    public const string MIXED = 'mixed';

    /**
     * Constructor
     *
     * @param string  $title          Title
     * @param string  $summary        Summary
     * @param string  $description    Description as HTML
     * @param integer $duration       Duration in minutes, or 0 if the call offers none
     * @param string  $attendanceMode How people take part: IN_PERSON or MIXED
     * @param string  $note           Note to the jury or the editors, not published
     * @param boolean $revenue        Whether the person wants the ticket revenue of a workshop
     * @param boolean $invoice        Whether the person can issue a proper invoice for it
     */
    public function __construct(
        public string $title,
        public string $summary,
        public string $description,
        public int $duration = 0,
        public string $attendanceMode = self::IN_PERSON,
        public string $note = '',
        public bool $revenue = false,
        public bool $invoice = false,
    ) {}

    /**
     * Columns of a proposal
     *
     * @return array<string, integer|string>
     */
    public function columns(): array
    {
        return [
            'title' => $this->title,
            'summary' => $this->summary,
            'description' => $this->description,
            'duration' => $this->duration,
            'attendance_mode' => $this->attendanceMode === self::MIXED ? self::MIXED : self::IN_PERSON,
            'note' => $this->note,
            'revenue' => (int) $this->revenue,
            'invoice' => (int) $this->invoice,
        ];
    }
}
