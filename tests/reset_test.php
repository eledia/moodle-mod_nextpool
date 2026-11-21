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

namespace mod_nextpool;

use mod_nextpool\local\launcher;
use mod_nextpool\local\scorm\attempt;

/**
 * Tests for the course reset: deleting the grades deletes the learning data, so grades do not come back (q37, bug31).
 *
 * @package   mod_nextpool
 * @copyright 2026 eLeDia GmbH
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversFunction('nextpool_reset_userdata')]
#[\PHPUnit\Framework\Attributes\CoversFunction('nextpool_delete_learning_data')]
final class reset_test extends \advanced_testcase {
    #[\Override]
    public static function setUpBeforeClass(): void {
        global $CFG;
        require_once($CFG->dirroot . '/course/lib.php');
        require_once($CFG->libdir . '/gradelib.php');
        require_once($CFG->dirroot . '/mod/nextpool/lib.php');
        parent::setUpBeforeClass();
    }

    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        // Grades follow progress_updated through an observer that waits for the outermost transaction.
        $this->preventResetByRollback();
    }

    /**
     * Grade of a user in an activity, null if none.
     *
     * @param int $courseid Course id.
     * @param int $instance Activity id.
     * @param int $userid User id.
     * @return float|null
     */
    private function grade(int $courseid, int $instance, int $userid): ?float {
        $grades = grade_get_grades($courseid, 'mod', 'nextpool', $instance, $userid);
        $grade = $grades->items[0]->grades[$userid]->grade ?? null;
        return $grade === null ? null : (float) $grade;
    }

    /**
     * Reset the course through core, as the reset page does.
     *
     * @param int $courseid Course id.
     * @param bool $grades Whether to delete all grades.
     * @return array Status of reset_course_userdata().
     */
    private function reset(int $courseid, bool $grades): array {
        $data = (object) ['id' => $courseid, 'courseid' => $courseid, 'reset_gradebook_grades' => $grades ? 1 : 0];
        return reset_course_userdata($data);
    }

    /**
     * xAPI package: the reset deletes launch statements, registration, credentials and states; the grade stays gone.
     */
    public function test_reset_xapi(): void {
        global $DB;
        /** @var \mod_nextpool_generator $generator */
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_nextpool');
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $item = $generator->create_xapi_item();
        $placement = $generator->place($item, $course, 'auto');
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $cm = get_fast_modinfo($course)->get_cm((int) $placement->cmid);
        $generator->send_launch_statement(
            launcher::start($cm, (int) $student->id)->url,
            'passed',
            ['score' => ['scaled' => 0.8], 'success' => true]
        );
        $this->assertEquals(80, $this->grade((int) $course->id, (int) $cm->instance, (int) $student->id));

        // A reset without deleting grades keeps everything.
        $this->reset((int) $course->id, false);
        $this->assertEquals(80, $this->grade((int) $course->id, (int) $cm->instance, (int) $student->id));
        $this->assertNotEmpty(\local_eledia_lrs\api::get_launch_results((int) $student->id, (int) $cm->id));

        $status = $this->reset((int) $course->id, true);

        $this->assertNull($this->grade((int) $course->id, (int) $cm->instance, (int) $student->id));
        $this->assertSame([], \local_eledia_lrs\api::get_launch_results((int) $student->id, (int) $cm->id));
        $this->assertFalse($DB->record_exists('local_eledia_lrs_reg', ['cmid' => $cm->id]));
        $this->assertFalse($DB->record_exists('local_eledia_lrs_credential', ['cmid' => $cm->id]));
        $this->assertContains(get_string('resetlearningdata', 'mod_nextpool'), array_column($status, 'item'));
        // Recalculating all grades, as core and the gradebook do, brings nothing back.
        nextpool_update_grades($DB->get_record('nextpool', ['id' => $cm->instance]));
        grade_regrade_final_grades($course->id);
        $this->assertNull($this->grade((int) $course->id, (int) $cm->instance, (int) $student->id));
    }

    /**
     * SCORM package: the reset deletes the attempts; the grade stays gone.
     */
    public function test_reset_scorm(): void {
        global $DB;
        set_config('scormenabled', 1, 'mod_nextpool');
        set_config('scormorigin', 'https://{launch}.nextpool-content.invalid', 'mod_nextpool');
        $g = $this->getDataGenerator();
        $course = $g->create_course();
        $teacher = $g->create_and_enrol($course, 'editingteacher');
        $learner = $g->create_and_enrol($course, 'student');
        $this->setUser($teacher);
        $module = $g->create_module('nextpool', ['course' => $course->id, 'playertype' => 'scorm2004']);
        $g->get_plugin_generator('mod_nextpool')->create_scorm_package($module->id);
        $this->setUser($learner);
        $launch = attempt::launch($module->id);
        $state = $launch['checkpoint'];
        $state->status = 'terminated';
        $state->result = (object) ['completionStatus' => 'completed', 'successStatus' => 'passed', 'score' => 0.7];
        attempt::commit($launch['launchid'], $launch['token'], (object) ['packageid' => $launch['packageid'],
            'revision' => 0, 'requestid' => '11111111-1111-4111-8111-111111111111', 'checkpoint' => $state]);
        \mod_nextpool\local\scorm\results::sync((int) $module->id, (int) $learner->id);
        $this->assertEquals(70, $this->grade((int) $course->id, (int) $module->id, (int) $learner->id));
        $this->assertTrue($DB->record_exists('nextpool_scorm_receipt', []));
        $this->setAdminUser();

        $this->reset((int) $course->id, true);

        $this->assertFalse($DB->record_exists('nextpool_scorm_attempt', ['nextpoolid' => $module->id]));
        $this->assertFalse($DB->record_exists('nextpool_scorm_receipt', []));
        $this->assertTrue($DB->record_exists('nextpool_scorm_package', ['nextpoolid' => $module->id]));
        nextpool_update_grades($DB->get_record('nextpool', ['id' => $module->id]));
        $this->assertNull($this->grade((int) $course->id, (int) $module->id, (int) $learner->id));
    }
}
