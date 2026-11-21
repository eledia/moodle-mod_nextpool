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

use local_eledia_lrs\api;
use local_eledia_lrs\local\iri;
use mod_nextpool\local\launcher;
use mod_nextpool\local\learner_state;
use mod_nextpool\local\results;
use mod_nextpool\local\rules;

/**
 * Tests for the shared state of learners in an activity (task123, plan 21 pall-a-c, pall-f).
 *
 * Covers FR-ALL-02, FR-ALL-03, FR-M07-09 (test126 part, test130, test139 basis).
 *
 * @package   mod_nextpool
 * @copyright 2026 eLeDia GmbH
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(learner_state::class)]
final class learner_state_test extends \advanced_testcase {
    /** @var \mod_nextpool_generator */
    private \mod_nextpool_generator $generator;

    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        // Grade and completion follow progress_updated after the outermost transaction (see results_test).
        $this->preventResetByRollback();
        $this->generator = $this->getDataGenerator()->get_plugin_generator('mod_nextpool');
    }

    /**
     * A placed package in a course with completion.
     *
     * @param array $options Rules for the placement.
     * @return array course, cm
     */
    private function placed(array $options = []): array {
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course(['enablecompletion' => 1]);
        $item = $this->generator->create_xapi_item();
        $placement = $this->generator->place($item, $course, 'auto', $options);
        $cm = get_fast_modinfo($course)->get_cm((int) $placement->cmid);
        return ['course' => $course, 'cm' => $cm];
    }

    /**
     * Statements of several learners and the classification they lead to.
     *
     * @return array
     */
    public static function state_provider(): array {
        return [
            'nothing' => [[], false, false, learner_state::RESULT_NONE, 0, null],
            'only steps' => [[['experienced', []], ['progressed', []]], true, false, learner_state::RESULT_NONE, 0, null],
            'completed' => [[['completed', []]], true, true, learner_state::RESULT_NONE, 0, null],
            'passed with score' => [
                [['passed', ['score' => ['scaled' => 0.8], 'success' => true]]],
                true, false, learner_state::RESULT_PASSED, 0, 80.0,
            ],
            'failed twice' => [
                [['failed', ['score' => ['scaled' => 0.3]]], ['answered', ['success' => false, 'score' => ['scaled' => 0.4]]]],
                true, false, learner_state::RESULT_FAILED, 2, 40.0,
            ],
            'failed verb without result' => [[['failed', []]], true, false, learner_state::RESULT_FAILED, 1, null],
            // Passed once stays passed (q121): a later failure gives no failed result.
            'passed, then failed' => [
                [['passed', ['score' => ['scaled' => 0.9]]], ['failed', ['score' => ['scaled' => 0.2]]]],
                true, false, learner_state::RESULT_PASSED, 1, 20.0,
            ],
            'failed, then passed' => [
                [['failed', ['score' => ['scaled' => 0.2]]], ['passed', ['score' => ['scaled' => 0.7], 'completion' => true]]],
                true, true, learner_state::RESULT_PASSED, 0, 70.0,
            ],
        ];
    }

    /**
     * The state follows the rules of completion and grade, with the values of results::get() (FR-M07-09, FR-ALL-02).
     *
     * @param array[] $statements Verb and result of each statement, oldest first.
     * @param bool $started Expected started.
     * @param bool $completed Expected completed.
     * @param string $result Expected result.
     * @param int $failedattempts Expected failed attempts.
     * @param float|null $score Expected score by the grade rule latest.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('state_provider')]
    public function test_state_matches_results(
        array $statements,
        bool $started,
        bool $completed,
        string $result,
        int $failedattempts,
        ?float $score
    ): void {
        ['course' => $course, 'cm' => $cm] = $this->placed(['grademethod' => rules::GRADE_LATEST]);
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        if ($statements) {
            $url = launcher::start($cm, (int) $student->id)->url;
            foreach ($statements as $i => [$verb, $data]) {
                $this->generator->send_launch_statement($url, $verb, $data, '2026-10-0' . ($i + 1) . 'T10:00:00Z');
            }
        }

        $state = learner_state::for_cm($cm, [(int) $student->id])[(int) $student->id];

        $this->assertSame($started, $state->started);
        $this->assertSame($completed, $state->completed);
        $this->assertSame($result, $state->result);
        $this->assertSame($failedattempts, $state->failedattempts);
        $this->assertSame($score, $state->score);
        $evaluation = results::get((int) $student->id, (int) $cm->id, rules::GRADE_LATEST);
        $this->assertSame($evaluation->started, $state->started);
        $this->assertSame($evaluation->completed, $state->completed);
        $this->assertSame($evaluation->passed, $state->result === learner_state::RESULT_PASSED);
        $this->assertSame($evaluation->failed, $state->result === learner_state::RESULT_FAILED);
        $this->assertSame($evaluation->score, $state->score);
    }

    /**
     * Several learners in one call: one entry each, keyed by user id, with launch times and aggregate values.
     */
    public function test_batch_with_times_and_aggregate(): void {
        ['course' => $course, 'cm' => $cm] = $this->placed();
        $first = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $second = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $url = launcher::start($cm, (int) $first->id)->url;
        $this->generator->send_launch_statement($url, 'launched', [], '2026-10-01T10:00:00Z');
        $this->generator->send_launch_statement($url, 'passed', ['score' => ['scaled' => 0.6]], '2026-10-03T10:00:00Z');
        $this->generator->send_launch_statement($url, 'progressed', [], '2026-10-02T10:00:00Z');

        $states = learner_state::for_cm($cm, [(int) $second->id, (int) $first->id, (int) $first->id]);

        $this->assertSame([(int) $first->id, (int) $second->id], array_keys($states));
        $state = $states[(int) $first->id];
        $this->assertSame((int) $first->id, $state->userid);
        $this->assertSame(strtotime('2026-10-01T10:00:00Z'), $state->firstlaunch);
        $this->assertSame(strtotime('2026-10-03T10:00:00Z'), $state->laststep);
        $aggregate = api::get_progress_for_cm((int) $cm->id, [(int) $first->id])[(int) $first->id];
        $this->assertSame($aggregate->progress, $state->progress);
        $this->assertSame($aggregate->attempts, $state->attempts);
        $this->assertSame($aggregate->duration, $state->duration);
        $this->assertSame($aggregate->versionnr, $state->versionnr);
        $this->assertSame($aggregate->lastaccess, $state->lastaccess);
        $this->assertSame(1, $state->attempts);

        $empty = $states[(int) $second->id];
        $this->assertFalse($empty->started);
        $this->assertNull($empty->firstlaunch);
        $this->assertNull($empty->laststep);
        $this->assertSame(learner_state::RESULT_NONE, $empty->result);
        $this->assertNull($empty->score);
        $this->assertNull($empty->progress);
        $this->assertSame(0, $empty->attempts);
        $this->assertSame(0, $empty->duration);
        $this->assertNull($empty->versionnr);
        $this->assertNull($empty->lastaccess);
        $this->assertSame([], learner_state::for_cm($cm, []));
    }

    /**
     * Opening the activity page, translated by the LRS, does not make the content started (pall-b).
     */
    public function test_translated_view_is_not_started(): void {
        ['course' => $course, 'cm' => $cm] = $this->placed();
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        api::store_statements([[
            'actor' => iri::actor((int) $student->id),
            'verb' => ['id' => 'http://id.tincanapi.com/verb/viewed'],
            'object' => ['objectType' => 'Activity', 'id' => iri::cm((int) $cm->id)],
        ]], 'translated');

        $state = learner_state::for_cm($cm, [(int) $student->id])[(int) $student->id];

        $this->assertFalse($state->started);
        $this->assertNull($state->laststep);
        $this->assertFalse($state->completed);
        $this->assertSame(learner_state::RESULT_NONE, $state->result);
        // The aggregate counts every origin: the access is the last access, nothing more (pall-b).
        $this->assertNotNull($state->lastaccess);
    }

    /**
     * Learners are active students with the recorded capability; trial launches of teachers, objections by a role
     * override and ended enrolments do not count (pall-c, FR-ALL-03, M07.AC05, test130).
     */
    public function test_learners(): void {
        ['course' => $course, 'cm' => $cm] = $this->placed();
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $grouped = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $objected = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $suspended = $this->getDataGenerator()->create_and_enrol($course, 'student', null, 'manual', 0, 0, ENROL_USER_SUSPENDED);
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        // Objection (D8): a role that prohibits recording, given to one person in the activity.
        $objection = $this->getDataGenerator()->create_role(['shortname' => 'objection']);
        assign_capability(learner_state::CAPABILITY, CAP_PROHIBIT, $objection, \context_system::instance());
        role_assign($objection, (int) $objected->id, $cm->context);
        $group = $this->getDataGenerator()->create_group(['courseid' => $course->id]);
        $this->getDataGenerator()->create_group_member(['groupid' => $group->id, 'userid' => $grouped->id]);
        // A trial launch of the teacher leaves launch statements, but no learner.
        $this->generator->send_launch_statement(launcher::start($cm, (int) $teacher->id)->url, 'passed');

        $learners = learner_state::learners($cm);

        $this->assertSame([(int) $student->id, (int) $grouped->id], $learners);
        $this->assertSame([(int) $grouped->id], learner_state::learners($cm, (int) $group->id));
        $this->assertNotContains((int) $teacher->id, array_keys(learner_state::for_cm($cm, $learners)));
        $this->assertTrue(api::has_launch_statements((int) $teacher->id, (int) $cm->id));
    }

    /**
     * An activity with the SCORM 2004 player has no learning data in the LRS (pall-f).
     */
    public function test_scorm_activity_has_no_state(): void {
        global $DB;
        ['course' => $course, 'cm' => $cm] = $this->placed();
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $this->assertTrue(learner_state::applies($cm));

        $DB->set_field('nextpool', 'playertype', 'scorm2004', ['id' => $cm->instance]);

        $this->assertFalse(learner_state::applies($cm));
        $this->assertSame([], learner_state::for_cm($cm, [(int) $student->id]));
    }
}
