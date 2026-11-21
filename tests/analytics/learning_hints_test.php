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

namespace mod_nextpool\analytics;

use local_eledia_lrs\api;
use mod_nextpool\analytics\indicator\failed_attempts;
use mod_nextpool\analytics\target\content_not_passed;
use mod_nextpool\analytics\target\content_stalled;
use mod_nextpool\local\launcher;
use mod_nextpool\local\learner_state;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Learning hints for LernHive Care from the learning data of Nextpool activities (L07, task125, plan 21 §3).
 *
 * Covers test120 (L07.AC01, FR-L07-02), test121 (L07.AC02, AC03, FR-L07-04 without the Care display), test122
 * (L07.AC04, FR-L07-05), test123 (L07.AC05, FR-L07-06) and test124 (L07.AC08, AC09, FR-L07-10).
 *
 * @package   mod_nextpool
 * @copyright 2026 eLeDia GmbH
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(course_states::class)]
#[CoversClass(content_stalled::class)]
#[CoversClass(content_not_passed::class)]
#[CoversClass(target\learning_content::class)]
#[CoversClass(indicator\learning_content::class)]
#[CoversClass(indicator\content_stalled::class)]
#[CoversClass(indicator\content_not_passed::class)]
#[CoversClass(failed_attempts::class)]
final class learning_hints_test extends \advanced_testcase {
    /** @var \mod_nextpool_generator */
    private \mod_nextpool_generator $generator;

    /** @var \moodle_url[] Launch URLs per course module and user. */
    private array $launches = [];

    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        // Grade and completion follow the statements after the outermost transaction (see results_test).
        $this->preventResetByRollback();
        $this->setAdminUser();
        set_config('enableanalytics', 1);
        set_config('onlycli', 0, 'analytics');
        course_states::reset();
        $this->generator = $this->getDataGenerator()->get_plugin_generator('mod_nextpool');
    }

    #[\Override]
    protected function tearDown(): void {
        course_states::reset();
        parent::tearDown();
    }

    /**
     * The model of a Nextpool target as installed from db/analytics.php.
     *
     * @param string $target Target class.
     * @return \core_analytics\model
     */
    private function model(string $target): \core_analytics\model {
        foreach (\core_analytics\manager::get_all_models(false, false) as $model) {
            if ($model->get_target() instanceof $target) {
                return $model;
            }
        }
        $this->fail('db/analytics.php installs a model for ' . $target);
    }

    /**
     * A started course with a placed xAPI package.
     *
     * @return array course, cm
     */
    private function course(): array {
        $course = $this->getDataGenerator()->create_course(['startdate' => time() - 30 * DAYSECS, 'enablecompletion' => 1]);
        return ['course' => $course, 'cm' => $this->activity($course)];
    }

    /**
     * Place another xAPI package in the course.
     *
     * @param \stdClass $course Course.
     * @return \cm_info
     */
    private function activity(\stdClass $course): \cm_info {
        $placement = $this->generator->place($this->generator->create_xapi_item(), $course);
        return get_fast_modinfo($course->id)->get_cm((int) $placement->cmid);
    }

    /**
     * A student whose enrolment started before the analysed week (core discards later ones).
     *
     * @param \stdClass $course Course.
     * @param string $role Role short name.
     * @param int $timeend End of the enrolment, 0 for none.
     * @return \stdClass
     */
    private function enrol(\stdClass $course, string $role = 'student', int $timeend = 0): \stdClass {
        return $this->getDataGenerator()->create_and_enrol($course, $role, null, 'manual', time() - 20 * DAYSECS, $timeend);
    }

    /**
     * Send a launch statement of a person in an activity with the time of the learning step.
     *
     * @param \cm_info $cm Activity.
     * @param \stdClass $user Person.
     * @param string $verb Verb.
     * @param int $time Time of the learning step (statement timestamp; it arrives now).
     * @param array $result xAPI result.
     */
    private function step(\cm_info $cm, \stdClass $user, string $verb, int $time, array $result = []): void {
        $key = $cm->id . '-' . $user->id;
        $this->launches[$key] ??= launcher::start($cm, (int) $user->id)->url;
        $this->generator->send_launch_statement($this->launches[$key], $verb, $result, gmdate('Y-m-d\TH:i:s\Z', $time));
    }

    /**
     * Run the model and return the learners with a hint in the course.
     *
     * @param \core_analytics\model $model Enabled model.
     * @param \stdClass $course Course.
     * @return array<int, \core_analytics\prediction> Predictions keyed by user id, ascending.
     */
    private function hints(\core_analytics\model $model, \stdClass $course): array {
        $model->predict();
        $result = $model->get_predictions(\core\context\course::instance($course->id), false);
        $hints = [];
        if ($result) {
            [, $predictions] = $result;
            foreach ($predictions as $prediction) {
                $hints[(int) $prediction->get_sample_data()['user']->id] = $prediction;
            }
        }
        ksort($hints);
        return $hints;
    }

    /**
     * Forget what the last calculation stored, so the next predict() is the calculation of a new week.
     */
    private function next_calculation(): void {
        global $DB;
        $DB->delete_records('analytics_predictions');
        $DB->delete_records('analytics_predict_samples');
        $DB->delete_records('analytics_indicator_calc');
        $DB->delete_records('analytics_used_analysables');
    }

    /**
     * Both models are installed, disabled, static and calculated for the past week (test120, L07.AC01, FR-L07-02).
     */
    public function test_shipped_models_are_disabled(): void {
        foreach ([content_stalled::class, content_not_passed::class] as $target) {
            $model = $this->model($target);
            $this->assertFalse((bool) $model->is_enabled(), $target . ' is shipped disabled');
            $this->assertTrue($model->is_static());
            $this->assertSame('\\core\\analytics\\time_splitting\\past_week', $model->get_model_obj()->timesplitting);
            $this->assertInstanceOf(\core_course\analytics\target\course_enrolments::class, $model->get_target());
        }
        $indicators = array_map('get_class', $this->model(content_not_passed::class)->get_indicators());
        $this->assertEqualsCanonicalizing([indicator\content_not_passed::class, failed_attempts::class], array_values($indicators));
        $enabled = array_map(fn($model) => get_class($model->get_target()), \core_analytics\manager::get_all_models(true));
        $this->assertNotContains(content_stalled::class, $enabled);
        $this->assertNotContains(content_not_passed::class, $enabled);
    }

    /**
     * "Stalled": started, not completed, no learning step for more than a week; the time of the step counts, not its
     * arrival; hidden activities give no hint (test121, L07.AC02, AC03, FR-L07-04).
     */
    public function test_stalled(): void {
        ['course' => $course, 'cm' => $cm] = $this->course();
        $hiddencm = $this->activity($course);
        $stalled = $this->enrol($course);
        $recent = $this->enrol($course);
        $completed = $this->enrol($course);
        $justbefore = $this->enrol($course);
        $hidden = $this->enrol($course);
        $notstarted = $this->enrol($course);
        $passed = $this->enrol($course);
        // Only a start ten days ago, sent now (offline, late): the timestamp counts.
        $this->step($cm, $stalled, 'launched', time() - 10 * DAYSECS);
        $this->step($cm, $recent, 'launched', time() - 10 * DAYSECS);
        $this->step($cm, $recent, 'progressed', time() - 2 * DAYSECS);
        $this->step($cm, $completed, 'launched', time() - 10 * DAYSECS);
        $this->step($cm, $completed, 'completed', time() - 9 * DAYSECS);
        $this->step($cm, $justbefore, 'launched', time() - WEEKSECS + HOURSECS);
        $this->step($hiddencm, $hidden, 'launched', time() - 10 * DAYSECS);
        set_coursemodule_visible($hiddencm->id, 0);
        $this->step($cm, $passed, 'passed', time() - 10 * DAYSECS, ['success' => true]);
        $model = $this->model(content_stalled::class);
        $model->enable('\\core\\analytics\\time_splitting\\past_week');

        $hints = $this->hints($model, $course);

        $this->assertSame([(int) $stalled->id], array_keys($hints));
        $this->assertSame([(int) $cm->id], array_keys(course_states::affected(
            (int) $course->id,
            (int) $stalled->id,
            course_states::STALLED,
            time()
        )));
        $this->assertSame([], course_states::affected((int) $course->id, (int) $hidden->id, course_states::STALLED, time()));
        $this->assertSame([], course_states::affected((int) $course->id, (int) $notstarted->id, course_states::STALLED, time()));
    }

    /**
     * The boundary of seven days, on the classification itself (q101, p108-c).
     */
    public function test_stall_boundary(): void {
        $timeend = 1800000000;
        $state = (object) [
            'started' => true, 'completed' => false, 'result' => learner_state::RESULT_NONE,
            'laststep' => $timeend - course_states::STALL_PERIOD,
        ];
        $this->assertTrue(course_states::matches($state, course_states::STALLED, $timeend));
        $state->laststep++;
        $this->assertFalse(course_states::matches($state, course_states::STALLED, $timeend));
        $state->laststep = $timeend - 30 * DAYSECS;
        $state->result = learner_state::RESULT_FAILED;
        $this->assertTrue(course_states::matches($state, course_states::STALLED, $timeend), 'failed is not completed');
        $state->completed = true;
        $this->assertFalse(course_states::matches($state, course_states::STALLED, $timeend));
        $this->assertTrue(course_states::matches($state, course_states::NOT_PASSED, $timeend));
        $state->result = learner_state::RESULT_PASSED;
        $state->completed = false;
        $this->assertFalse(course_states::matches($state, course_states::STALLED, $timeend));
        $this->assertFalse(course_states::matches($state, course_states::NOT_PASSED, $timeend));
    }

    /**
     * "Not passed": the latest result is failed and never passed; passing later removes the hint at the next
     * calculation; the number of failed attempts is a separate indicator (test122, L07.AC04, FR-L07-05, q121).
     */
    public function test_not_passed(): void {
        ['course' => $course, 'cm' => $cm] = $this->course();
        $failed = $this->enrol($course);
        $passedlater = $this->enrol($course);
        $passedbefore = $this->enrol($course);
        $this->step($cm, $failed, 'failed', time() - 3 * DAYSECS, ['score' => ['scaled' => 0.2]]);
        $this->step($cm, $failed, 'failed', time() - 2 * DAYSECS, ['score' => ['scaled' => 0.3]]);
        $this->step($cm, $failed, 'answered', time() - DAYSECS, ['success' => false]);
        $this->step($cm, $passedlater, 'failed', time() - 3 * DAYSECS);
        $this->step($cm, $passedlater, 'passed', time() - 2 * DAYSECS, ['success' => true]);
        // Passed once stays passed (q121).
        $this->step($cm, $passedbefore, 'passed', time() - 3 * DAYSECS, ['success' => true]);
        $this->step($cm, $passedbefore, 'failed', time() - 2 * DAYSECS);
        $model = $this->model(content_not_passed::class);
        $model->enable('\\core\\analytics\\time_splitting\\past_week');

        $hints = $this->hints($model, $course);

        $this->assertSame([(int) $failed->id], array_keys($hints));
        $calculations = $hints[(int) $failed->id]->get_calculations();
        $feature = '\\' . failed_attempts::class;
        $this->assertArrayHasKey($feature, $calculations);
        $this->assertSame(3, failed_attempts::to_count((float) $calculations[$feature]->value));
        $this->assertSame('3', $calculations[$feature]->indicator->get_display_value($calculations[$feature]->value));

        // The learner passes; the next calculation gives no hint any more.
        $this->step($cm, $failed, 'passed', time() - HOURSECS, ['success' => true]);
        $this->next_calculation();
        $this->assertSame([], $this->hints($model, $course));
    }

    /**
     * The number of failed attempts is told apart up to 10 and shown as "10+" above.
     */
    public function test_failed_attempts_value(): void {
        $indicator = new failed_attempts();
        foreach ([0, 1, 3, 9] as $count) {
            $value = failed_attempts::to_value($count);
            $this->assertGreaterThanOrEqual(failed_attempts::get_min_value(), $value);
            $this->assertLessThanOrEqual(failed_attempts::get_max_value(), $value);
            $this->assertSame($count, failed_attempts::to_count($value));
            $this->assertSame((string) $count, $indicator->get_display_value($value));
        }
        $this->assertSame((float) failed_attempts::get_max_value(), failed_attempts::to_value(25));
        $this->assertSame('10+', $indicator->get_display_value(failed_attempts::to_value(10)));
        $this->assertSame(
            \core_analytics\calculable::OUTCOME_OK,
            $indicator->get_calculation_outcome(failed_attempts::to_value(0))
        );
        $this->assertSame(
            \core_analytics\calculable::OUTCOME_NEGATIVE,
            $indicator->get_calculation_outcome(failed_attempts::to_value(2))
        );
    }

    /**
     * Only learners: trial launches of trainers, an objection by a role override and an ended enrolment give no hint
     * (test123, L07.AC05, FR-L07-06, p108-e).
     */
    public function test_only_learners(): void {
        ['course' => $course, 'cm' => $cm] = $this->course();
        $learner = $this->enrol($course);
        $teacher = $this->enrol($course, 'editingteacher');
        $objected = $this->enrol($course);
        $ended = $this->enrol($course, 'student', time() - 8 * DAYSECS);
        $objection = $this->getDataGenerator()->create_role(['shortname' => 'objection']);
        assign_capability(learner_state::CAPABILITY, CAP_PROHIBIT, $objection, \context_system::instance());
        role_assign($objection, (int) $objected->id, $cm->context);
        foreach ([$learner, $teacher, $objected, $ended] as $user) {
            $this->step($cm, $user, 'launched', time() - 12 * DAYSECS);
            $this->step($cm, $user, 'failed', time() - 11 * DAYSECS);
        }
        $stalled = $this->model(content_stalled::class);
        $stalled->enable('\\core\\analytics\\time_splitting\\past_week');
        $notpassed = $this->model(content_not_passed::class);
        $notpassed->enable('\\core\\analytics\\time_splitting\\past_week');

        $this->assertSame([(int) $learner->id], array_keys($this->hints($stalled, $course)));
        $this->assertSame([(int) $learner->id], array_keys($this->hints($notpassed, $course)));
        $this->assertTrue(api::has_launch_statements((int) $teacher->id, (int) $cm->id));
        $this->assertSame([], course_states::affected((int) $course->id, (int) $teacher->id, course_states::STALLED, time()));
        $this->assertSame([], course_states::affected((int) $course->id, (int) $objected->id, course_states::NOT_PASSED, time()));
    }

    /**
     * Deleted learning data, a disabled model, disabled analytics and activities without learning data give no hint
     * (test124, L07.AC08, AC09, FR-L07-10, pall-f).
     */
    public function test_no_hint_without_data_or_model(): void {
        global $DB;
        ['course' => $course, 'cm' => $cm] = $this->course();
        $learner = $this->enrol($course);
        $this->step($cm, $learner, 'failed', time() - 3 * DAYSECS);
        $model = $this->model(content_not_passed::class);
        $model->enable('\\core\\analytics\\time_splitting\\past_week');
        $this->assertSame([(int) $learner->id], array_keys($this->hints($model, $course)));

        // Learning data deleted (course reset, retention, request): no hint at the next calculation.
        api::delete_launch_data((int) $cm->id);
        $this->launches = [];
        $this->next_calculation();
        $this->assertSame([], $this->hints($model, $course));

        // An activity with the SCORM 2004 player has no learning data in the LRS.
        $this->step($cm, $learner, 'failed', time() - 2 * DAYSECS);
        $DB->set_field('nextpool', 'playertype', 'scorm2004', ['id' => $cm->instance]);
        $this->assertFalse(course_states::has_content((int) $course->id));
        $this->next_calculation();
        $this->assertSame([], $this->hints($model, $course));
        $DB->set_field('nextpool', 'playertype', 'xapi', ['id' => $cm->instance]);

        // Disabled model: Care only reads enabled models; the analytics task runs none.
        $model->update(0, false, false);
        $enabled = array_map(fn($model) => get_class($model->get_target()), \core_analytics\manager::get_all_models(true));
        $this->assertNotContains(content_not_passed::class, $enabled);

        // Analytics switched off: the prediction task stops before any model.
        $model->enable('\\core\\analytics\\time_splitting\\past_week');
        set_config('enableanalytics', 0);
        $this->next_calculation();
        ob_start();
        (new \tool_analytics\task\predict_models())->execute();
        ob_end_clean();
        $this->assertSame(0, $DB->count_records('analytics_predictions', ['modelid' => $model->get_id()]));
    }
}
