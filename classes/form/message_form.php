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

namespace mod_moodlereader\form;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');

/**
 * Compose a teacher-to-student message.
 *
 * @package    mod_moodlereader
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class message_form extends \moodleform {
    /**
     * Define the form.
     *
     * @return void
     */
    public function definition() {
        $mform = $this->_form;
        $recipients = $this->_customdata['recipients'];

        $mform->addElement('hidden', 'id', $this->_customdata['cmid']);
        $mform->setType('id', PARAM_INT);

        // Type to find a student in a long list. Option texts are printed as they are, so names get s(). Nobody is
        // chosen at first: a name typed but not picked must not send the message to everyone.
        $mform->addElement(
            'autocomplete',
            'target',
            get_string('messagetarget', 'mod_moodlereader'),
            ['' => get_string('choosedots')] + array_map('s', $recipients)
        );
        $mform->addRule('target', null, 'required');

        $mform->addElement(
            'editor',
            'messagetext',
            get_string('message', 'mod_moodlereader'),
            null,
            ['maxfiles' => 0, 'noclean' => false]
        );
        $mform->setType('messagetext', PARAM_RAW);
        $mform->addRule('messagetext', null, 'required', null, 'client');

        $this->add_action_buttons(false, get_string('sendmessage', 'mod_moodlereader'));
    }
}
