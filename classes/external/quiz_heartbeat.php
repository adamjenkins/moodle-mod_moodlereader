<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

namespace mod_moodlereader\external;

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_single_structure;
use core_external\external_value;
use mod_moodlereader\local\quizsession;
use mod_moodlereader\local\reader;

/**
 * The question page is still open: keep its share of the Moodle-run clock counting.
 *
 * Called by mod_moodlereader/quizrender every few seconds. A page that stops calling (closed, lost connection)
 * stops counting shortly after its last call.
 *
 * @package    mod_moodlereader
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class quiz_heartbeat extends external_api {
    /**
     * The parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'attemptid' => new external_value(PARAM_INT, 'The attempt whose question page is open'),
        ]);
    }

    /**
     * Note that the page is open, and say how much time is left.
     *
     * @param int $attemptid
     * @return array timeleft
     */
    public static function execute(int $attemptid): array {
        global $DB, $USER;
        ['attemptid' => $attemptid] = self::validate_parameters(self::execute_parameters(), ['attemptid' => $attemptid]);

        $attempt = $DB->get_record('moodlereader_attempts', ['id' => $attemptid], '*', MUST_EXIST);
        $reader = reader::from_instanceid((int) $attempt->readerid);
        self::validate_context($reader->get_context());
        $reader->require_quiz_taker();
        // Only the student's own attempt, shown in Moodle's pages.
        if ((int) $attempt->userid !== (int) $USER->id || $attempt->delivery !== quizsession::DELIVERY_MOODLE) {
            throw new \moodle_exception('notyourattempt', 'mod_moodlereader');
        }

        $timeleft = $attempt->state === 'inprogress' ? quizsession::heartbeat($attempt) : 0;
        return ['timeleft' => max(0, $timeleft)];
    }

    /**
     * The result.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'timeleft' => new external_value(PARAM_INT, 'Seconds left on the quiz clock'),
        ]);
    }
}
