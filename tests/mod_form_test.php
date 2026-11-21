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
 * Tests for the completion rule in the activity form (bug142).
 *
 * @package   mod_nextpool
 * @copyright 2026 eLeDia GmbH
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_nextpool_mod_form::class)]
final class mod_form_test extends \advanced_testcase {
    #[\Override]
    public static function setUpBeforeClass(): void {
        global $CFG;
        require_once($CFG->dirroot . '/course/modlib.php');
        require_once($CFG->dirroot . '/mod/nextpool/mod_form.php');
        require_once($CFG->libdir . '/completionlib.php');
        parent::setUpBeforeClass();
    }

    /**
     * An activity with the completion rule "passed" in a course with completion tracking.
     *
     * @return array course, cm (cm_info)
     */
    private function activity(): array {
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course(['enablecompletion' => 1]);
        $module = $this->getDataGenerator()->create_module('nextpool', [
            'course' => $course->id,
            'name' => 'Fire safety basics',
            'completion' => COMPLETION_TRACKING_AUTOMATIC,
            'completionstatus' => rules::COMPLETION_PASSED,
        ]);
        $cm = get_fast_modinfo($course)->get_cm((int) $module->cmid);
        return [$course, $cm];
    }

    /**
     * Submit the edit form of an activity as the browser does and return the data the form hands to modlib.
     *
     * @param \stdClass $course Course.
     * @param \cm_info $cm Course module.
     * @param array $submitted Submitted fields besides the ones the browser always sends.
     * @return \stdClass|null
     */
    private function submit(\stdClass $course, \cm_info $cm, array $submitted): ?\stdClass {
        global $PAGE;
        if ((int) $PAGE->course->id !== (int) $course->id) {
            // Only before the first form: once a form was built, the page has its theme and keeps its course.
            $PAGE->set_course($course);
        }
        [$cmrecord, , , $data, $cw] = get_moduleinfo_data(get_coursemodule_from_id('nextpool', $cm->id), $course);
        \mod_nextpool_mod_form::mock_submit($submitted + [
            'name' => 'Renamed',
            'introeditor' => ['text' => '', 'format' => FORMAT_HTML, 'itemid' => 0],
            'course' => $course->id,
            'coursemodule' => $cm->id,
            'section' => $cw->section,
            'module' => $cmrecord->module,
            'modulename' => 'nextpool',
            'instance' => $cm->instance,
            'add' => '',
            'update' => $cm->id,
            'grade' => rules::DEFAULT_GRADE,
            'grademethod' => rules::GRADE_HIGHEST,
            'display' => rules::DISPLAY_EMBED,
            'visible' => 1,
            // Sent empty by the browser when the site allows access restrictions and none is set.
            'availabilityconditionsjson' => '',
        ]);
        $form = new \mod_nextpool_mod_form($data, $cw->section, $cmrecord, $course);
        $form->set_data($data);
        return $form->get_data();
    }

    /**
     * Saving with locked completion keeps the completion rule, for example after renaming (bug142).
     */
    public function test_locked_completion_keeps_rule(): void {
        global $DB;
        [$course, $cm] = $this->activity();
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        // Someone completed the activity: core locks the completion settings and freezes them in the form.
        $DB->insert_record('course_modules_completion', [
            'coursemoduleid' => $cm->id,
            'userid' => $student->id,
            'completionstate' => COMPLETION_COMPLETE,
            'timemodified' => time(),
        ]);

        // A frozen field is not sent by the browser.
        $data = $this->submit($course, $cm, []);

        $this->assertNotNull($data);
        $this->assertTrue(empty($data->completionunlocked));
        $this->assertSame(rules::COMPLETION_PASSED, $data->completionstatus);
        update_moduleinfo(get_coursemodule_from_id('nextpool', $cm->id), $data, $course);
        $this->assertSame(rules::COMPLETION_PASSED, $DB->get_field('nextpool', 'completionstatus', ['id' => $cm->instance]));
        $this->assertSame(
            rules::COMPLETION_PASSED,
            get_fast_modinfo($course)->get_cm($cm->id)->customdata['customcompletionrules']['completionstatus'] ?? null
        );
    }

    /**
     * Without locked completion the submitted rule is saved, and switching the rule off empties it.
     */
    public function test_unlocked_completion_takes_submitted_rule(): void {
        [$course, $cm] = $this->activity();

        $data = $this->submit($course, $cm, [
            'completion' => COMPLETION_TRACKING_AUTOMATIC,
            'completionstatusenabled' => 1,
            'completionstatus' => rules::COMPLETION_COMPLETED,
        ]);
        $this->assertNotNull($data);
        $this->assertSame(rules::COMPLETION_COMPLETED, $data->completionstatus);

        $data = $this->submit($course, $cm, ['completion' => COMPLETION_TRACKING_MANUAL]);
        $this->assertNotNull($data);
        $this->assertSame('', $data->completionstatus);
    }
}
