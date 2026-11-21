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
use mod_moodlereader\local\reader;
use mod_moodlereader\local\seb;

/**
 * Check the keys from Safe Exam Browser's JS API, for SEB versions that send no headers.
 *
 * Called by mod_moodlereader/sebcheck with the page's URL and the two hashes SEB computed for it. When they
 * match, the activity's quizzes are open for this session, as core's quizaccess_seb validate_quiz_keys does.
 *
 * @package    mod_moodlereader
 * @copyright  2021 Catalyst IT
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class check_seb_keys extends external_api {
    /**
     * The parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => new external_value(PARAM_INT, 'Course module id of the reading activity'),
            'url' => new external_value(PARAM_URL, 'The page SEB computed the hashes for'),
            'configkey' => new external_value(PARAM_ALPHANUM, 'SEB config key hash', VALUE_DEFAULT, ''),
            'browserexamkey' => new external_value(PARAM_ALPHANUM, 'SEB browser exam key hash', VALUE_DEFAULT, ''),
        ]);
    }

    /**
     * Compare the hashes and record the outcome for this session.
     *
     * @param int $cmid
     * @param string $url
     * @param string $configkey
     * @param string $browserexamkey
     * @return array allowed
     */
    public static function execute(int $cmid, string $url, string $configkey = '', string $browserexamkey = ''): array {
        [
            'cmid' => $cmid,
            'url' => $url,
            'configkey' => $configkey,
            'browserexamkey' => $browserexamkey,
        ] = self::validate_parameters(self::execute_parameters(), [
            'cmid' => $cmid,
            'url' => $url,
            'configkey' => $configkey,
            'browserexamkey' => $browserexamkey,
        ]);

        $reader = reader::from_cmid($cmid);
        self::validate_context($reader->get_context());
        $reader->require_cap('viewbooks');

        $rule = seb::rule($reader->get_instance());
        // Only this plugin's own pages are hashed; SEB hashes the URL without its fragment.
        $url = preg_replace('/#.*$/', '', $url);
        $ownpages = (new \moodle_url('/mod/moodlereader/'))->out(false);
        $hash = fn(string $value) => preg_match('/^[a-fA-F0-9]{64}$/', $value) ? strtolower($value) : null;
        $allowed = $rule === null || (
            strpos($url, $ownpages) === 0
                && seb::check_keys($cmid, $rule, $url, $hash($configkey), $hash($browserexamkey), seb::is_seb())
        );
        if ($rule !== null) {
            seb::set_session_access($cmid, $allowed);
        }
        return ['allowed' => $allowed];
    }

    /**
     * The result.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'allowed' => new external_value(PARAM_BOOL, 'Whether the quizzes are open for this session'),
        ]);
    }
}
