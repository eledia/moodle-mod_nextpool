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

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/backup/util/includes/backup_includes.php');
require_once($CFG->dirroot . '/backup/util/includes/restore_includes.php');

use local_eledia_lrs\local\statement_store;
use local_nextpool\local\placement_manager;
use mod_nextpool\local\launcher;
use mod_nextpool\local\results;
use mod_nextpool\local\rules;

/**
 * Tests for backup and restore of Nextpool activities (task46, M01.AC07).
 *
 * @package   mod_nextpool
 * @copyright 2026 eLeDia GmbH
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(\backup_nextpool_activity_structure_step::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\restore_nextpool_activity_structure_step::class)]
final class backup_restore_test extends \advanced_testcase {
    /**
     * Copy a course the way "Import" and course copy do: backup in import mode, restore into a new course.
     *
     * @param int $courseid Course id.
     * @return int New course id.
     */
    private function copy_course(int $courseid): int {
        return $this->restore($this->backup($courseid));
    }

    /**
     * Back up a course in import mode.
     *
     * @param int $courseid Course id.
     * @return string Backup id.
     */
    private function backup(int $courseid): string {
        global $CFG, $USER;
        $CFG->backup_file_logger_level = \backup::LOG_NONE;
        $bc = new \backup_controller(
            \backup::TYPE_1COURSE,
            $courseid,
            \backup::FORMAT_MOODLE,
            \backup::INTERACTIVE_NO,
            \backup::MODE_IMPORT,
            $USER->id
        );
        $backupid = $bc->get_backupid();
        $bc->execute_plan();
        $bc->destroy();
        return $backupid;
    }

    /**
     * Restore a backup into a new course.
     *
     * @param string $backupid Backup id.
     * @return int New course id.
     */
    private function restore(string $backupid): int {
        global $CFG, $USER;
        $CFG->backup_file_logger_level = \backup::LOG_NONE;
        $course = $this->getDataGenerator()->create_course(['enablecompletion' => 1]);
        $rc = new \restore_controller(
            $backupid,
            $course->id,
            \backup::INTERACTIVE_NO,
            \backup::MODE_IMPORT,
            $USER->id,
            \backup::TARGET_CURRENT_ADDING
        );
        $this->assertTrue($rc->execute_precheck());
        $rc->execute_plan();
        $rc->destroy();
        return (int) $course->id;
    }

    /**
     * A course copy keeps item, version and rules of the activity, but no learning records (M01.AC07).
     */
    public function test_copy_keeps_placement_and_rules_without_learning_records(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        /** @var \mod_nextpool_generator $generator */
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_nextpool');
        $course = $this->getDataGenerator()->create_course(['enablecompletion' => 1]);
        $item = $generator->create_xapi_item();
        $placement = $generator->place($item, $course, 'notify', [
            'display' => rules::DISPLAY_WINDOW,
            'completionstatus' => rules::COMPLETION_PASSED,
            'grademethod' => rules::GRADE_FIRST,
        ]);
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $cm = get_fast_modinfo($course)->get_cm((int) $placement->cmid);
        $generator->send_launch_statement(launcher::start($cm, (int) $student->id)->url, 'passed', [
            'score' => ['scaled' => 0.5],
        ]);

        $newcourseid = $this->copy_course((int) $course->id);

        $restored = array_values(placement_manager::get_for_course($newcourseid));
        $this->assertCount(1, $restored);
        $this->assertEquals($item->id, $restored[0]->itemid);
        $this->assertEquals($placement->appliedversionid, $restored[0]->appliedversionid);
        $newcm = get_fast_modinfo($newcourseid)->get_cm((int) $restored[0]->cmid);
        $this->assertSame('nextpool', $newcm->modname);
        $instance = $DB->get_record('nextpool', ['id' => $newcm->instance], '*', MUST_EXIST);
        $this->assertSame(rules::DISPLAY_WINDOW, $instance->display);
        $this->assertSame(rules::COMPLETION_PASSED, $instance->completionstatus);
        $this->assertSame(rules::GRADE_FIRST, $instance->grademethod);
        $this->assertEquals(rules::DEFAULT_GRADE, $instance->grade);
        $this->assertSame(0, $DB->count_records(statement_store::TABLE, ['cmid' => $newcm->id]));
        $this->assertNotNull(launcher::get_target((int) $newcm->id), 'The copy can be started.');
    }

    /**
     * A restore keeps the times of the instance (bug62).
     */
    public function test_restore_keeps_timemodified(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        /** @var \mod_nextpool_generator $generator */
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_nextpool');
        $course = $this->getDataGenerator()->create_course();
        $placement = $generator->place($generator->create_xapi_item(), $course);
        $cm = get_fast_modinfo($course)->get_cm((int) $placement->cmid);
        $DB->update_record('nextpool', (object) ['id' => $cm->instance, 'timecreated' => 1000000000, 'timemodified' => 1100000000]);

        $newcourseid = $this->copy_course((int) $course->id);

        $restored = array_values(placement_manager::get_for_course($newcourseid));
        $newcm = get_fast_modinfo($newcourseid)->get_cm((int) $restored[0]->cmid);
        $instance = $DB->get_record('nextpool', ['id' => $newcm->instance], '*', MUST_EXIST);
        $this->assertEquals(1000000000, $instance->timecreated);
        $this->assertEquals(1100000000, $instance->timemodified);
    }

    /**
     * Restored without the item, the activity exists but says the content is not available.
     */
    public function test_restore_without_item(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        /** @var \mod_nextpool_generator $generator */
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_nextpool');
        $course = $this->getDataGenerator()->create_course();
        $item = $generator->create_xapi_item();
        $generator->place($item, $course);
        $backupid = $this->backup((int) $course->id);
        // The item is not on the target site.
        $DB->set_field('local_nextpool_item', 'uuid', \core\uuid::generate(), ['id' => $item->id]);

        $newcourseid = $this->restore($backupid);

        $cms = get_fast_modinfo($newcourseid)->get_instances_of('nextpool');
        $this->assertCount(1, $cms);
        $this->assertNull(launcher::get_target((int) reset($cms)->id));
    }

    /**
     * Restored with user data into a course without the statements, completion and grade stay, also when they
     * are recalculated (bug143, q130).
     */
    public function test_restore_with_user_data_keeps_completion_and_grade(): void {
        global $CFG, $DB, $USER;
        require_once($CFG->libdir . '/completionlib.php');
        require_once($CFG->libdir . '/gradelib.php');
        $this->resetAfterTest();
        // Grade and completion follow the LRS through external observers, which wait for the outermost transaction.
        $this->preventResetByRollback();
        $this->setAdminUser();
        $CFG->backup_file_logger_level = \backup::LOG_NONE;
        // A general backup is packed into a file and its folder removed; the restore below reads the folder.
        $CFG->keeptempdirectoriesonbackup = true;
        /** @var \mod_nextpool_generator $generator */
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_nextpool');
        $course = $this->getDataGenerator()->create_course(['enablecompletion' => 1]);
        $placement = $generator->place($generator->create_xapi_item(), $course, 'auto', [
            'completionstatus' => rules::COMPLETION_PASSED,
        ]);
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $cm = get_fast_modinfo($course)->get_cm((int) $placement->cmid);
        $generator->send_launch_statement(launcher::start($cm, (int) $student->id)->url, 'passed', [
            'score' => ['scaled' => 0.8], 'success' => true,
        ]);

        $bc = new \backup_controller(
            \backup::TYPE_1COURSE,
            $course->id,
            \backup::FORMAT_MOODLE,
            \backup::INTERACTIVE_NO,
            \backup::MODE_GENERAL,
            $USER->id
        );
        $bc->get_plan()->get_setting('users')->set_value(true);
        $backupid = $bc->get_backupid();
        $bc->execute_plan();
        $bc->destroy();
        $newcourseid = \restore_dbops::create_new_course('Restored course', 'RC1', (int) $course->category);
        $rc = new \restore_controller(
            $backupid,
            $newcourseid,
            \backup::INTERACTIVE_NO,
            \backup::MODE_GENERAL,
            $USER->id,
            \backup::TARGET_NEW_COURSE
        );
        $this->assertTrue($rc->execute_precheck());
        $rc->execute_plan();
        $rc->destroy();

        $newcourse = get_course($newcourseid);
        $cms = get_fast_modinfo($newcourse)->get_instances_of('nextpool');
        $newcm = reset($cms);
        $this->assertSame(0, $DB->count_records(statement_store::TABLE, ['cmid' => $newcm->id]));
        $state = fn() => (int) (new \completion_info($newcourse))->get_data($newcm, false, (int) $student->id)->completionstate;
        $grade = function () use ($newcourse, $newcm, $student): ?float {
            $grades = grade_get_grades($newcourse->id, 'mod', 'nextpool', $newcm->instance, $student->id);
            $value = $grades->items[0]->grades[$student->id]->grade ?? null;
            return $value === null ? null : (float) $value;
        };
        $this->assertSame(COMPLETION_COMPLETE, $state());
        $this->assertSame(80.0, $grade());

        // Recalculating after a statement in the restored course, and for everyone as core does, keeps both.
        results::update((int) $student->id, $newcm);
        nextpool_update_grades($DB->get_record('nextpool', ['id' => $newcm->instance]));

        $this->assertSame(COMPLETION_COMPLETE, $state());
        $this->assertSame(80.0, $grade());
    }
}
