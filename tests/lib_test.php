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

use mod_nextpool\local\rules;

/**
 * Tests for the activity entry points in lib.php (task46).
 *
 * @package   mod_nextpool
 * @copyright 2026 eLeDia GmbH
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversFunction('nextpool_add_instance')]
#[\PHPUnit\Framework\Attributes\CoversFunction('nextpool_update_instance')]
#[\PHPUnit\Framework\Attributes\CoversFunction('nextpool_grade_item_update')]
#[\PHPUnit\Framework\Attributes\CoversFunction('nextpool_delete_instance')]
#[\PHPUnit\Framework\Attributes\CoversFunction('nextpool_get_coursemodule_info')]
#[\PHPUnit\Framework\Attributes\CoversFunction('nextpool_reset_userdata')]
#[\PHPUnit\Framework\Attributes\CoversFunction('nextpool_supports')]
final class lib_test extends \advanced_testcase {
    #[\Override]
    public static function setUpBeforeClass(): void {
        global $CFG;
        require_once($CFG->dirroot . '/mod/nextpool/lib.php');
        require_once($CFG->libdir . '/gradelib.php');
        parent::setUpBeforeClass();
    }

    /**
     * New instances get valid rules and a grade item with the maximum grade.
     */
    public function test_add_instance_normalises_rules_and_creates_grade_item(): void {
        global $DB;
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $cm = $this->getDataGenerator()->create_module('nextpool', [
            'course' => $course->id,
            'display' => 'popup',
            'completionstatus' => 'bogus',
            'grademethod' => 'average',
            'grade' => 50,
        ]);

        $record = $DB->get_record('nextpool', ['id' => $cm->id], '*', MUST_EXIST);
        $this->assertSame(rules::DISPLAY_EMBED, $record->display);
        $this->assertSame(rules::COMPLETION_COMPLETEDORPASSED, $record->completionstatus);
        $this->assertSame(rules::GRADE_HIGHEST, $record->grademethod);
        $this->assertEquals(50, $record->grade);

        $item = \grade_item::fetch(['itemtype' => 'mod', 'itemmodule' => 'nextpool', 'iteminstance' => $cm->id]);
        $this->assertEquals(GRADE_TYPE_VALUE, $item->gradetype);
        $this->assertEquals(50, $item->grademax);
    }

    /**
     * Maximum grade 0 means no grading; an empty completion rule stays switched off.
     */
    public function test_update_instance_without_grade_and_rule(): void {
        global $DB;
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $cm = $this->getDataGenerator()->create_module('nextpool', ['course' => $course->id]);
        $record = $DB->get_record('nextpool', ['id' => $cm->id], '*', MUST_EXIST);

        $record->instance = $record->id;
        $record->grade = 0;
        $record->completionstatus = '';
        $record->display = rules::DISPLAY_WINDOW;
        nextpool_update_instance($record);

        $record = $DB->get_record('nextpool', ['id' => $cm->id], '*', MUST_EXIST);
        $this->assertSame('', $record->completionstatus);
        $this->assertSame(rules::DISPLAY_WINDOW, $record->display);
        $item = \grade_item::fetch(['itemtype' => 'mod', 'itemmodule' => 'nextpool', 'iteminstance' => $cm->id]);
        $this->assertEquals(GRADE_TYPE_NONE, $item->gradetype);
    }

    /**
     * Deleting removes the instance and its grade item.
     */
    public function test_delete_instance(): void {
        global $DB;
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $cm = $this->getDataGenerator()->create_module('nextpool', ['course' => $course->id]);

        $cmactions = \core_courseformat\formatactions::cm((int) $course->id);
        if (method_exists($cmactions, 'delete')) {
            $cmactions->delete((int) $cm->cmid);
        } else {
            course_delete_module((int) $cm->cmid);
        }

        $this->assertFalse($DB->record_exists('nextpool', ['id' => $cm->id]));
        $this->assertFalse(\grade_item::fetch(['itemtype' => 'mod', 'itemmodule' => 'nextpool', 'iteminstance' => $cm->id]));
        $this->assertFalse(nextpool_delete_instance($cm->id));
    }

    /**
     * The completion rule reaches the course module info only with automatic completion.
     */
    public function test_coursemodule_info_carries_completion_rule(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course(['enablecompletion' => 1]);
        $automatic = $this->getDataGenerator()->create_module('nextpool', [
            'course' => $course->id,
            'completion' => COMPLETION_TRACKING_AUTOMATIC,
            'completionstatus' => rules::COMPLETION_PASSED,
        ]);
        $manual = $this->getDataGenerator()->create_module('nextpool', [
            'course' => $course->id,
            'completion' => COMPLETION_TRACKING_MANUAL,
        ]);

        $modinfo = get_fast_modinfo($course);
        $this->assertSame(
            ['completionstatus' => rules::COMPLETION_PASSED],
            $modinfo->get_cm($automatic->cmid)->customdata['customcompletionrules']
        );
        $this->assertArrayNotHasKey('customcompletionrules', (array) $modinfo->get_cm($manual->cmid)->customdata);
    }

    /**
     * Course reset with the gradebook removes the grades.
     */
    public function test_reset_userdata_resets_grades(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $user = $this->getDataGenerator()->create_and_enrol($course);
        $cm = $this->getDataGenerator()->create_module('nextpool', ['course' => $course->id]);
        $nextpool = $GLOBALS['DB']->get_record('nextpool', ['id' => $cm->id]);
        nextpool_grade_item_update($nextpool, [$user->id => (object) ['userid' => $user->id, 'rawgrade' => 80]]);
        $grades = grade_get_grades($course->id, 'mod', 'nextpool', $cm->id, $user->id);
        $this->assertEquals(80, $grades->items[0]->grades[$user->id]->grade);

        $status = nextpool_reset_userdata((object) ['courseid' => $course->id, 'reset_gradebook_grades' => 1]);

        $this->assertSame([[
            'component' => get_string('modulenameplural', 'mod_nextpool'),
            'item' => get_string('resetlearningdata', 'mod_nextpool'),
            'error' => false,
        ]], $status);
        $this->assertNull(grade_get_grades($course->id, 'mod', 'nextpool', $cm->id, $user->id)->items[0]->grades[$user->id]->grade);
    }

    /**
     * Supported features: activity archetype (M06: created from the form as well), completion rules and grades.
     */
    public function test_supports(): void {
        $this->assertSame(MOD_ARCHETYPE_OTHER, nextpool_supports(FEATURE_MOD_ARCHETYPE));
        $this->assertTrue(nextpool_supports(FEATURE_COMPLETION_HAS_RULES));
        $this->assertTrue(nextpool_supports(FEATURE_GRADE_HAS_GRADE));
        $this->assertTrue(nextpool_supports(FEATURE_BACKUP_MOODLE2));
        $this->assertSame(MOD_PURPOSE_CONTENT, nextpool_supports(FEATURE_MOD_PURPOSE));
        $this->assertTrue(nextpool_supports(FEATURE_GROUPS));
    }
}
