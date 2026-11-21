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

use mod_nextpool\local\scorm\attempt;
use mod_nextpool\local\scorm\results;
use mod_nextpool\task\cleanup_scorm_attempts;

/**
 * Retention of SCORM attempts like the LRS (q41c, PO 2026-11-09).
 * @package mod_nextpool
 * @copyright 2026 eLeDia GmbH
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(cleanup_scorm_attempts::class)]
final class scorm_retention_test extends \advanced_testcase {
    /** @var object Activity. */
    private $module;
    /** @var object[] Learners. */
    private $learners = [];

    /**
     * Create two enrolled learners and an imported package.
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        set_config('enablecompletion', 1);
        set_config('scormenabled', 1, 'mod_nextpool');
        set_config('scormorigin', 'https://{launch}.nextpool-content.invalid', 'mod_nextpool');
        $g = $this->getDataGenerator();
        $course = $g->create_course(['enablecompletion' => 1]);
        $teacher = $g->create_and_enrol($course, 'editingteacher');
        $this->learners = [$g->create_and_enrol($course, 'student'), $g->create_and_enrol($course, 'student')];
        $this->setUser($teacher);
        $this->module = $g->create_module('nextpool', ['course' => $course->id,
            'playertype' => 'scorm2004', 'completion' => COMPLETION_TRACKING_AUTOMATIC]);
        $g->get_plugin_generator('mod_nextpool')->create_scorm_package($this->module->id);
    }

    /**
     * Finish an attempt as a learner and move it back in time.
     * @param object $learner Learner.
     * @param float $score Scaled score.
     * @param int $age Age of the attempt in days.
     * @return void
     */
    private function finish(object $learner, float $score, int $age): void {
        global $DB;
        $this->setUser($learner);
        $launch = attempt::launch($this->module->id);
        $state = $launch['checkpoint'];
        $state->status = 'terminated';
        $state->result = (object) ['completionStatus' => 'completed', 'successStatus' => 'passed', 'score' => $score];
        attempt::commit($launch['launchid'], $launch['token'], (object) ['packageid' => $launch['packageid'],
            'revision' => 0, 'requestid' => '11111111-1111-4111-8111-111111111111', 'checkpoint' => $state]);
        results::sync($this->module->id, $learner->id);
        $time = time() - $age * DAYSECS;
        $DB->set_field('nextpool_scorm_attempt', 'timemodified', $time, ['launchid' => $launch['launchid']]);
        $DB->set_field('nextpool_scorm_attempt', 'expires', $time, ['launchid' => $launch['launchid']]);
    }

    /**
     * Number of attempts of a learner.
     * @param object $learner Learner.
     * @return int
     */
    private function attempts(object $learner): int {
        global $DB;
        return $DB->count_records('nextpool_scorm_attempt', ['nextpoolid' => $this->module->id, 'userid' => $learner->id]);
    }

    /**
     * Without a maximum age (retentiondays = 0) nothing is deleted.
     * @return void
     */
    public function test_no_maximum_age_keeps_attempts(): void {
        set_config('retentiondays', 0, 'local_eledia_lrs');
        $this->finish($this->learners[0], 0.5, 1000);
        $this->expectOutputRegex('/no SCORM attempts deleted/');
        (new cleanup_scorm_attempts())->execute();
        $this->assertSame(1, $this->attempts($this->learners[0]));
    }

    /**
     * Attempts older than the maximum age of the LRS go with their receipts; grade and completion stay in Moodle.
     * Attempts of a learner who changed one of them recently stay together.
     * @return void
     */
    public function test_old_attempts_are_deleted_with_lrs_retention(): void {
        global $DB;
        set_config('retentiondays', 30, 'local_eledia_lrs');
        $this->finish($this->learners[0], 0.9, 40);
        $this->finish($this->learners[0], 0.2, 35);
        $this->finish($this->learners[1], 0.7, 40);
        $this->finish($this->learners[1], 0.4, 5);

        $this->expectOutputRegex('/Deleted the SCORM attempts of 1 learner/');
        (new cleanup_scorm_attempts())->execute();

        $this->assertSame(0, $this->attempts($this->learners[0]));
        $this->assertSame(2, $this->attempts($this->learners[1]));
        $this->assertSame(2, $DB->count_records('nextpool_scorm_receipt'));

        // Grade and completion of the first learner stay, also after reconciliation and a full regrade.
        (new \mod_nextpool\task\reconcile_scorm_results())->execute();
        nextpool_update_grades($DB->get_record('nextpool', ['id' => $this->module->id]));
        $item = \grade_item::fetch(['itemmodule' => 'nextpool', 'iteminstance' => $this->module->id]);
        $grade = \grade_grade::fetch(['itemid' => $item->id, 'userid' => $this->learners[0]->id]);
        $this->assertEqualsWithDelta(20, $grade->rawgrade, 0.0001);
        $cm = get_fast_modinfo($this->module->course)->get_cm($this->module->cmid);
        $data = (new \completion_info(get_course($this->module->course)))->get_data($cm, false, $this->learners[0]->id);
        $this->assertEquals(COMPLETION_COMPLETE, $data->completionstate);
    }
}
