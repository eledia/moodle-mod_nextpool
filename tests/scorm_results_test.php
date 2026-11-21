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

/**
 * Durable root results, retry and completion policy (M05.AC03/04).
 * @package mod_nextpool
 * @copyright 2026 eLeDia GmbH
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(results::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_nextpool\completion\custom_completion::class)]
final class scorm_results_test extends \advanced_testcase {
    /** @var object Activity. */
    private $module;
    /** @var object Learner. */
    private $learner;

    /**
     * Create an enrolled learner and imported package.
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
        $this->learner = $g->create_and_enrol($course, 'student');
        $this->setUser($teacher);
        $this->module = $g->create_module('nextpool', ['course' => $course->id,
            'playertype' => 'scorm2004', 'completion' => COMPLETION_TRACKING_AUTOMATIC]);
        $g->get_plugin_generator('mod_nextpool')->create_scorm_package($this->module->id);
        $this->setUser($this->learner);
    }

    /**
     * Persist a terminated root result through the real attempt API.
     * @param float|null $score Normalised root measure.
     * @param string $completion Completion state.
     * @return array Lease.
     */
    private function finish(?float $score, string $completion = 'completed'): array {
        $launch = attempt::launch($this->module->id);
        $state = $launch['checkpoint'];
        $state->status = 'terminated';
        $state->result = (object) ['completionStatus' => $completion, 'successStatus' => 'failed', 'score' => $score];
        attempt::commit($launch['launchid'], $launch['token'], (object) ['packageid' => $launch['packageid'],
            'revision' => 0, 'requestid' => '11111111-1111-4111-8111-111111111111', 'checkpoint' => $state]);
        return $launch;
    }

    /**
     * A negative scaled score counts as 0 (q41) and repeated reconciliation is idempotent.
     * @return void
     */
    public function test_negative_root_score_and_reconciliation(): void {
        global $DB;
        $this->finish(-0.4);
        results::sync($this->module->id, $this->learner->id);
        results::sync($this->module->id, $this->learner->id);
        $item = $DB->get_record('grade_items', ['itemmodule' => 'nextpool', 'iteminstance' => $this->module->id], '*', MUST_EXIST);
        $grade = $DB->get_record('grade_grades', ['itemid' => $item->id, 'userid' => $this->learner->id], '*', MUST_EXIST);
        $this->assertEquals(0, $grade->rawgrade);
        $this->assertEquals(0, $item->grademin);
        $this->assertEquals(100, $item->grademax);
        // The attempt keeps the reported score; only the grade is clamped.
        $this->assertEquals(-0.4, results::latest($this->module->id, $this->learner->id)->score);
    }

    /**
     * Undefined scores clear the previous grade; an active attempt does not replace results.
     * @return void
     */
    public function test_latest_terminated_attempt_with_undefined_score(): void {
        global $DB;
        $this->finish(0.8);
        results::sync($this->module->id, $this->learner->id);
        $this->finish(null, 'incomplete');
        attempt::launch($this->module->id);
        results::sync($this->module->id, $this->learner->id);
        $this->assertNull(results::latest($this->module->id, $this->learner->id)->score);
        $item = $DB->get_record('grade_items', ['itemmodule' => 'nextpool', 'iteminstance' => $this->module->id]);
        $grade = $DB->get_record('grade_grades', ['itemid' => $item->id, 'userid' => $this->learner->id]);
        $this->assertNull($grade->rawgrade);
    }

    /**
     * Completed and failed remains complete under the explicit lab policy.
     * @return void
     */
    public function test_completion_does_not_require_passed(): void {
        $this->finish(null);
        results::sync($this->module->id, $this->learner->id);
        $cm = get_fast_modinfo($this->module->course)->get_cm($this->module->cmid);
        $completion = new \mod_nextpool\completion\custom_completion($cm, $this->learner->id);
        $this->assertSame(COMPLETION_COMPLETE, $completion->get_state('scormcompleted'));
        $this->assertSame('failed', results::latest($this->module->id, $this->learner->id)->successStatus);
    }

    /**
     * An ended attempt cannot be silently overwritten by another commit.
     * @return void
     */
    public function test_terminated_attempt_is_immutable(): void {
        $launch = $this->finish(0.5);
        $this->expectException(\moodle_exception::class);
        $this->expectExceptionMessage('terminated');
        attempt::commit($launch['launchid'], $launch['token'], (object) ['packageid' => $launch['packageid'],
            'revision' => 1, 'requestid' => '22222222-2222-4222-8222-222222222222', 'checkpoint' => $launch['checkpoint']]);
    }

    /**
     * Out-of-range grades are rejected before durable storage.
     * @return void
     */
    public function test_out_of_range_root_score_is_rejected(): void {
        $this->expectException(\moodle_exception::class);
        $this->expectExceptionMessage('result');
        $this->finish(1.1);
    }
    /**
     * A locked gradebook cannot undo the checkpoint; reconciliation can be retried.
     * @return void
     */
    public function test_failed_gradebook_update_is_recoverable(): void {
        $this->finish(0.2);
        results::sync($this->module->id, $this->learner->id);
        grade_regrade_final_grades($this->module->course);
        $item = \grade_item::fetch(['itemmodule' => 'nextpool', 'iteminstance' => $this->module->id]);
        $item->set_locked(1);
        $this->finish(0.9);
        try {
            results::sync($this->module->id, $this->learner->id);
            $this->fail('Locked gradebook must report a pending result.');
        } catch (\moodle_exception $e) {
            $this->assertSame('scormerror', $e->errorcode);
        }
        $this->assertEquals(0.9, results::latest($this->module->id, $this->learner->id)->score);
        $item = \grade_item::fetch(['id' => $item->id]);
        $item->set_locked(0);
        results::sync($this->module->id, $this->learner->id);
        $grade = \grade_grade::fetch(['itemid' => $item->id, 'userid' => $this->learner->id]);
        $this->assertEquals(90, $grade->rawgrade);
    }
    /**
     * LRS events must not replace a SCORM grade with an unrelated xAPI result.
     */
    public function test_xapi_reconciliation_does_not_overwrite_scorm(): void {
        global $DB;
        $this->finish(-0.4);
        results::sync($this->module->id, $this->learner->id);
        $module = $DB->get_record('nextpool', ['id' => $this->module->id], '*', MUST_EXIST);
        $cm = get_fast_modinfo($module->course)->get_cm($this->module->cmid);
        \mod_nextpool\local\results::update_grades($module, $this->learner->id);
        \mod_nextpool\local\results::update($this->learner->id, $cm);
        $item = \grade_item::fetch(['itemmodule' => 'nextpool', 'iteminstance' => $module->id]);
        $grade = \grade_grade::fetch(['itemid' => $item->id, 'userid' => $this->learner->id]);
        $this->assertEquals(0, $grade->rawgrade);
    }

    /**
     * The separate cron task retries durable results after an interrupted response.
     */
    public function test_reconciliation_task_updates_grade(): void {
        $this->finish(0.7);
        (new \mod_nextpool\task\reconcile_scorm_results())->execute();
        $item = \grade_item::fetch(['itemmodule' => 'nextpool', 'iteminstance' => $this->module->id]);
        $grade = \grade_grade::fetch(['itemid' => $item->id, 'userid' => $this->learner->id]);
        $this->assertEquals(70, $grade->rawgrade);
    }

    /**
     * Raw grade of the learner in the gradebook.
     * @return float|null
     */
    private function rawgrade(): ?float {
        $item = \grade_item::fetch(['itemmodule' => 'nextpool', 'iteminstance' => $this->module->id]);
        $grade = \grade_grade::fetch(['itemid' => $item->id, 'userid' => $this->learner->id]);
        return $grade && $grade->rawgrade !== null ? (float) $grade->rawgrade : null;
    }

    /**
     * Change the grading settings of the activity through the regular update path.
     * @param array $settings Fields such as grade and scormgrademethod.
     * @return void
     */
    private function update_settings(array $settings): void {
        global $DB, $CFG;
        require_once($CFG->dirroot . '/mod/nextpool/lib.php');
        $record = $DB->get_record('nextpool', ['id' => $this->module->id], '*', MUST_EXIST);
        $data = (object) array_merge((array) $record, $settings, ['instance' => $record->id]);
        unset($data->id);
        nextpool_update_instance($data);
    }

    /**
     * New SCORM activities grade the last finished attempt; unknown rules fall back to it.
     * @return void
     */
    public function test_default_rule_is_last_finished_attempt(): void {
        global $DB;
        $this->assertSame(results::GRADE_LATEST, $DB->get_field('nextpool', 'scormgrademethod', ['id' => $this->module->id]));
        $this->assertSame(results::GRADE_LATEST, results::normalise_method('highest'));
        $this->assertSame(results::GRADE_BEST, results::normalise_method('best'));
        $this->assertSame([results::GRADE_LATEST, results::GRADE_BEST], array_keys(results::get_grade_menu()));
    }

    /**
     * Last finished attempt counts by default; switching to best attempt regrades (q41a, unlimited retries q41b).
     * @return void
     */
    public function test_last_or_best_attempt_per_activity(): void {
        foreach ([0.6, 0.9, 0.3] as $score) {
            $this->finish($score);
        }
        results::sync($this->module->id, $this->learner->id);
        $this->assertEqualsWithDelta(30, $this->rawgrade(), 0.0001);

        $this->setAdminUser();
        $this->update_settings(['scormgrademethod' => results::GRADE_BEST]);
        $this->assertEqualsWithDelta(90, $this->rawgrade(), 0.0001);

        $this->update_settings(['scormgrademethod' => results::GRADE_LATEST]);
        $this->assertEqualsWithDelta(30, $this->rawgrade(), 0.0001);

        // A fourth attempt is possible: retries are unlimited.
        $this->setUser($this->learner);
        $this->finish(0.5);
        results::sync($this->module->id, $this->learner->id);
        $this->assertEqualsWithDelta(50, $this->rawgrade(), 0.0001);
    }

    /**
     * Best attempt ignores attempts without a score and negative scores count as 0.
     * @return void
     */
    public function test_best_attempt_with_missing_and_negative_scores(): void {
        global $DB;
        $DB->set_field('nextpool', 'scormgrademethod', results::GRADE_BEST, ['id' => $this->module->id]);
        $this->finish(null, 'incomplete');
        results::sync($this->module->id, $this->learner->id);
        $this->assertNull($this->rawgrade());

        $this->finish(-0.5);
        results::sync($this->module->id, $this->learner->id);
        $this->assertEquals(0, $this->rawgrade());

        $this->finish(0.4);
        $this->finish(null);
        results::sync($this->module->id, $this->learner->id);
        $this->assertEqualsWithDelta(40, $this->rawgrade(), 0.0001);
        $this->assertNull(results::select($this->module->id, $this->learner->id, results::GRADE_LATEST)->score);
    }

    /**
     * Grade = score.scaled x maximum grade of the activity (q41c).
     * @return void
     */
    public function test_grade_scales_with_maximum_grade(): void {
        global $DB;
        $this->setAdminUser();
        $this->update_settings(['grade' => 20]);
        $item = \grade_item::fetch(['itemmodule' => 'nextpool', 'iteminstance' => $this->module->id]);
        $this->assertEquals(20, $item->grademax);
        $this->assertEquals(0, $item->grademin);
        $this->setUser($this->learner);
        $this->finish(0.75);
        results::sync($this->module->id, $this->learner->id);
        $this->assertEqualsWithDelta(15, $this->rawgrade(), 0.0001);

        $this->assertNull(results::grade_from_score(null, 20));
        $this->assertSame(0.0, results::grade_from_score(-1, 20));
        $this->assertSame(20.0, results::grade_from_score(1, 20));
        $this->assertSame(0.0, results::grade_from_score('-0.25', 80));

        // Maximum grade 0: no grade, completion still follows the attempts.
        $DB->set_field('nextpool', 'grade', 0, ['id' => $this->module->id]);
        $this->finish(0.1);
        results::sync($this->module->id, $this->learner->id);
        $this->assertEqualsWithDelta(15, $this->rawgrade(), 0.0001);
    }

    /**
     * A reached completion stays after a later, worse attempt (q41c).
     * @return void
     */
    public function test_completion_stays_after_worse_attempt(): void {
        $this->finish(0.8, 'completed');
        results::sync($this->module->id, $this->learner->id);
        $this->finish(0.1, 'incomplete');
        results::sync($this->module->id, $this->learner->id);
        $this->assertSame('incomplete', results::latest($this->module->id, $this->learner->id)->completionStatus);
        $cm = get_fast_modinfo($this->module->course)->get_cm($this->module->cmid);
        $completion = new \mod_nextpool\completion\custom_completion($cm, $this->learner->id);
        $this->assertSame(COMPLETION_COMPLETE, $completion->get_state('scormcompleted'));
        $data = (new \completion_info(get_course($this->module->course)))->get_data($cm, false, $this->learner->id);
        $this->assertEquals(COMPLETION_COMPLETE, $data->completionstate);
        $this->assertEqualsWithDelta(10, $this->rawgrade(), 0.0001);
    }

    /**
     * Without completed attempts the activity stays incomplete.
     * @return void
     */
    public function test_incomplete_attempts_do_not_complete(): void {
        $this->finish(0.9, 'incomplete');
        $this->assertFalse(results::completed($this->module->id, $this->learner->id));
        attempt::launch($this->module->id);
        $this->assertFalse(results::completed($this->module->id, $this->learner->id));
        $cm = get_fast_modinfo($this->module->course)->get_cm($this->module->cmid);
        $completion = new \mod_nextpool\completion\custom_completion($cm, $this->learner->id);
        $this->assertSame(COMPLETION_INCOMPLETE, $completion->get_state('scormcompleted'));
    }
}
