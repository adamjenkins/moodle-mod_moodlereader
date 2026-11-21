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

namespace mod_moodlereader;

use core_external\external_api;
use mod_moodlereader\external\check_seb_keys;
use mod_moodlereader\external\quiz_heartbeat;
use mod_moodlereader\local\attempt;
use mod_moodlereader\local\quizsession;
use mod_moodlereader\local\reader;
use mod_moodlereader\local\seb;

/**
 * The external functions the plugin's pages call through core/ajax (GitHub issue #5).
 *
 * @package    mod_moodlereader
 * @category   test
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_moodlereader\external\check_seb_keys::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_moodlereader\external\quiz_heartbeat::class)]
final class external_test extends \advanced_testcase {
    /**
     * Reset the test clock.
     *
     * @return void
     */
    protected function tearDown(): void {
        quizsession::$now = null;
        parent::tearDown();
    }

    /**
     * A course with a reading activity and a student.
     *
     * @return array [reader, course, student]
     */
    protected function setup_activity(): array {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course(['summary' => '']);
        $instance = $this->getDataGenerator()->get_plugin_generator('mod_moodlereader')
            ->create_instance(['course' => $course->id, 'goal' => 5000]);
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        return [reader::from_instanceid($instance->id), $course, $student];
    }

    /**
     * The heartbeat answers the student's own quiz with the time left, and refuses anyone else's.
     *
     * @return void
     */
    public function test_quiz_heartbeat(): void {
        global $DB;
        [$reader, $course, $student] = $this->setup_activity();
        $book = $this->getDataGenerator()->get_plugin_generator('mod_moodlereader')->create_book();
        $record = attempt::start($reader, (int) $student->id, (int) $book->id);
        quizsession::$now = 1000000;
        $DB->update_record('moodlereader_attempts', (object) [
            'id' => $record->id, 'delivery' => quizsession::DELIVERY_MOODLE, 'timelimit' => 600,
            'secondsused' => 100, 'timeserved' => 1000000 - 20,
        ]);

        $this->setUser($student);
        $result = external_api::clean_returnvalue(
            quiz_heartbeat::execute_returns(),
            quiz_heartbeat::execute((int) $record->id)
        );
        $this->assertSame(600 - 100 - 20, $result['timeleft']);
        $this->assertEquals(1000000, $DB->get_field('moodlereader_attempts', 'timeheartbeat', ['id' => $record->id]));

        // Another student of the course may not beat for it.
        $other = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $this->setUser($other);
        $this->expectException(\moodle_exception::class);
        quiz_heartbeat::execute((int) $record->id);
    }

    /**
     * The key check opens the activity's quizzes for the session when SEB's hash matches one of its pages.
     *
     * @return void
     */
    public function test_check_seb_keys(): void {
        global $DB;
        [$reader, , $student] = $this->setup_activity();
        if (!seb::available()) {
            $this->markTestSkipped('quizaccess_seb is not installed.');
        }
        $cmid = (int) $reader->get_cm()->id;
        $this->setUser($student);

        // No Safe Exam Browser rule: nothing to check.
        $result = check_seb_keys::execute($cmid, 'https://example.com/elsewhere', '', '');
        $this->assertTrue($result['allowed']);

        $DB->update_record('moodlereader', (object) ['id' => $reader->get_instance()->id, 'seb' => seb::ACTIVITY_YES,
            'sebmethod' => seb::METHOD_CONFIG, 'sebkeys' => '', 'sebquitpassword' => '']);
        $reader = reader::from_instanceid((int) $reader->get_instance()->id);
        $rule = seb::rule($reader->get_instance());
        $url = (new \moodle_url('/mod/moodlereader/startquiz.php', ['id' => $cmid]))->out(false);
        $good = hash('sha256', $url . seb::config_key($cmid, $rule));

        // A hash made for a page outside the plugin, or a wrong hash, opens nothing.
        $elsewhere = 'https://example.com/course/view.php';
        $this->assertFalse(check_seb_keys::execute($cmid, $elsewhere, hash('sha256', $elsewhere . 'x'), '')['allowed']);
        $this->assertFalse(check_seb_keys::execute($cmid, $url, str_repeat('a', 64), '')['allowed']);
        $this->assertFalse(seb::allows($reader));

        // The right hash, with a fragment SEB leaves out of the hash: the quizzes are open for this session.
        $result = external_api::clean_returnvalue(
            check_seb_keys::execute_returns(),
            check_seb_keys::execute($cmid, $url . '#top', strtoupper($good), '')
        );
        $this->assertTrue($result['allowed']);
        $this->assertTrue(seb::allows($reader));
    }

    /**
     * Both functions are declared for core/ajax.
     *
     * @return void
     */
    public function test_services_declared(): void {
        $this->resetAfterTest();
        foreach (['mod_moodlereader_check_seb_keys', 'mod_moodlereader_quiz_heartbeat'] as $name) {
            $info = external_api::external_function_info($name);
            $this->assertTrue((bool) $info->allowed_from_ajax, $name);
            $this->assertTrue((bool) $info->loginrequired, $name);
        }
    }
}
