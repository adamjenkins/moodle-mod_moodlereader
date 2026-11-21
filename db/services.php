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

/**
 * External functions of mod_moodlereader, called from its pages through core/ajax.
 *
 * @package    mod_moodlereader
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$functions = [
    'mod_moodlereader_check_seb_keys' => [
        'classname' => 'mod_moodlereader\external\check_seb_keys',
        'description' => 'Check the Safe Exam Browser keys of a reading activity page, for SEB versions that send no headers.',
        'type' => 'write',
        'ajax' => true,
        'capabilities' => 'mod/moodlereader:viewbooks',
    ],
    'mod_moodlereader_quiz_heartbeat' => [
        'classname' => 'mod_moodlereader\external\quiz_heartbeat',
        'description' => 'Tell the server that a book quiz question page is still open, and get the time left.',
        'type' => 'write',
        'ajax' => true,
        'capabilities' => 'mod/moodlereader:viewbooks',
    ],
];
