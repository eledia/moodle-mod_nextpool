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

use mod_nextpool\completion\custom_completion;
use mod_nextpool\local\launcher;
use mod_nextpool\local\results;
use mod_nextpool\local\rules;

/**
 * Tests for completion and grade from launch statements (task48, M03.AC01-04, M01.AC06, q13).
 *
 * @package   mod_nextpool
 * @copyright 2026 eLeDia GmbH
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(results::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(custom_completion::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(observer::class)]
final class results_test extends \advanced_testcase {
    /** @var \mod_nextpool_generator */
    private \mod_nextpool_generator $generator;

    #[\Override]
    public static function setUpBeforeClass(): void {
        global $CFG;
        require_once($CFG->libdir . '/completionlib.php');
        require_once($CFG->libdir . '/gradelib.php');
        parent::setUpBeforeClass();
    }

    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        // Grade and completion follow progress_updated through an external observer, which waits for the
        // outermost transaction: the tests must not run inside the rollback transaction (bug63, Q-16).
        $this->preventResetByRollback();
        $this->generator = $this->getDataGenerator()->get_plugin_generator('mod_nextpool');
    }

    /**
     * A placed package with the given rules and an enrolled student.
     *
     * @param array $options Rules for the placement.
     * @return array course, item, placement, cm, student
     */
    private function placed(array $options = []): array {
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course(['enablecompletion' => 1]);
        $item = $this->generator->create_xapi_item();
        $placement = $this->generator->place($item, $course, 'auto', $options);
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $cm = get_fast_modinfo($course)->get_cm((int) $placement->cmid);
        return ['course' => $course, 'item' => $item, 'placement' => $placement, 'cm' => $cm, 'student' => $student];
    }

    /**
     * Completion state of a user.
     *
     * @param \stdClass $course Course.
     * @param \cm_info $cm Course module.
     * @param int $userid User id.
     * @return int
     */
    private function completion(\stdClass $course, \cm_info $cm, int $userid): int {
        return (int) (new \completion_info($course))->get_data($cm, false, $userid)->completionstate;
    }

    /**
     * Grade of a user, null if none.
     *
     * @param \stdClass $course Course.
     * @param \cm_info $cm Course module.
     * @param int $userid User id.
     * @return float|null
     */
    private function grade(\stdClass $course, \cm_info $cm, int $userid): ?float {
        $grades = grade_get_grades($course->id, 'mod', 'nextpool', $cm->instance, $userid);
        $grade = $grades->items[0]->grades[$userid]->grade ?? null;
        return $grade === null ? null : (float) $grade;
    }

    /**
     * Results and whether each completion rule is met.
     *
     * @return array
     */
    public static function completion_provider(): array {
        return [
            'completed verb' => ['completed', [], [true, false, true]],
            'completion flag' => ['experienced', ['completion' => true], [true, false, true]],
            'passed verb' => ['passed', [], [false, true, true]],
            'success flag' => ['answered', ['success' => true], [false, true, true]],
            'failed' => ['failed', ['success' => false, 'completion' => false], [false, false, false]],
        ];
    }

    /**
     * Completion follows the rule chosen for the placement (M03.AC01).
     *
     * @param string $verb Verb sent by the package.
     * @param array $result Result sent by the package.
     * @param bool[] $expected Completion for completed, passed, completedorpassed.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('completion_provider')]
    public function test_completion_rules(string $verb, array $result, array $expected): void {
        $rules = [rules::COMPLETION_COMPLETED, rules::COMPLETION_PASSED, rules::COMPLETION_COMPLETEDORPASSED];
        foreach ($rules as $i => $rule) {
            ['course' => $course, 'cm' => $cm, 'student' => $student] = $this->placed(['completionstatus' => $rule]);
            $this->generator->send_launch_statement(launcher::start($cm, (int) $student->id)->url, $verb, $result);

            $state = $this->completion($course, $cm, (int) $student->id);
            $this->assertSame($expected[$i] ? COMPLETION_COMPLETE : COMPLETION_INCOMPLETE, $state, $rule);
            $completion = new custom_completion(get_fast_modinfo($course)->get_cm($cm->id), (int) $student->id);
            $this->assertSame($state, $completion->get_state('completionstatus'), $rule);
        }
    }

    /**
     * Scores of several statements and the grade by each grade rule (M03.AC02).
     *
     * @return array
     */
    public static function grade_provider(): array {
        $scores = [['scaled' => 0.5], ['raw' => 9, 'max' => 10], ['scaled' => 0.7]];
        return [
            'highest' => [rules::GRADE_HIGHEST, $scores, 90.0],
            'latest' => [rules::GRADE_LATEST, $scores, 70.0],
            'first' => [rules::GRADE_FIRST, $scores, 50.0],
            'full score' => [rules::GRADE_HIGHEST, [['scaled' => 1.0]], 100.0],
            'raw without max is no score' => [rules::GRADE_HIGHEST, [['raw' => 7]], null],
        ];
    }

    /**
     * The grade comes from the score selected by the grade rule, scaled to the maximum grade (M03.AC02).
     *
     * @param string $method Grade rule.
     * @param array[] $scores Scores of the statements, oldest first.
     * @param float|null $expected Grade out of 100.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('grade_provider')]
    public function test_grade_rules(string $method, array $scores, ?float $expected): void {
        ['course' => $course, 'cm' => $cm, 'student' => $student] = $this->placed(['grademethod' => $method]);
        $url = launcher::start($cm, (int) $student->id)->url;
        foreach ($scores as $i => $score) {
            $this->generator->send_launch_statement($url, 'scored', ['score' => $score], '2026-10-0' . ($i + 1) . 'T10:00:00Z');
        }
        $this->assertSame($expected, $this->grade($course, $cm, (int) $student->id));
    }

    /**
     * Results and the expected passed, failed and failed attempts (task123, q121, FR-L07-05).
     *
     * @return array
     */
    public static function failed_provider(): array {
        $passed = ['verb' => results::VERB_PASSED, 'success' => null];
        $failed = ['verb' => results::VERB_FAILED, 'success' => null];
        $unsuccessful = ['verb' => 'http://adlnet.gov/expapi/verbs/answered', 'success' => 0];
        $successful = ['verb' => 'http://adlnet.gov/expapi/verbs/answered', 'success' => 1];
        return [
            'nothing' => [[], false, false, 0],
            'passed' => [[$passed], true, false, 0],
            'failed verb' => [[$failed], false, true, 1],
            'success false' => [[$unsuccessful, $unsuccessful], false, true, 2],
            'failed verb with success false counts once' => [[['success' => 0] + $failed], false, true, 1],
            'failed, then passed' => [[$failed, $failed, $successful], true, false, 0],
            'passed, then failed' => [[$passed, $failed], true, false, 1],
            'failed, passed, failed twice' => [[$failed, $passed, $failed, $unsuccessful], true, false, 2],
        ];
    }

    /**
     * Failed means a failure without any pass; failed attempts count the failures after the latest pass.
     *
     * @param array[] $rows Verb and success of each statement, oldest first.
     * @param bool $passed Expected passed.
     * @param bool $failed Expected failed.
     * @param int $attempts Expected failed attempts.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('failed_provider')]
    public function test_evaluate_failed(array $rows, bool $passed, bool $failed, int $attempts): void {
        $statements = array_map(static fn(array $row) => (object) ($row + [
            'scoreraw' => null, 'scoremax' => null, 'scorescaled' => null, 'completion' => null, 'timestamp' => 0,
        ]), $rows);

        $evaluation = results::evaluate($statements, rules::GRADE_HIGHEST);

        $this->assertSame($passed, $evaluation->passed);
        $this->assertSame($failed, $evaluation->failed);
        $this->assertSame($attempts, $evaluation->failedattempts);
        $this->assertFalse($evaluation->completed);
        $this->assertNull($evaluation->score);
    }

    /**
     * A failed statement without a result is loaded for the evaluation, without changing completion and grade.
     */
    public function test_get_failed_without_result(): void {
        ['course' => $course, 'cm' => $cm, 'student' => $student] = $this->placed(['completionstatus' => rules::COMPLETION_PASSED]);
        $this->generator->send_launch_statement(launcher::start($cm, (int) $student->id)->url, 'failed');

        $evaluation = results::get((int) $student->id, (int) $cm->id, rules::GRADE_HIGHEST);

        $this->assertTrue($evaluation->failed);
        $this->assertSame(1, $evaluation->failedattempts);
        $this->assertSame(COMPLETION_INCOMPLETE, $this->completion($course, $cm, (int) $student->id));
        $this->assertNull($this->grade($course, $cm, (int) $student->id));
    }

    /**
     * Scores are clamped to 0-100; scaled wins over raw and max.
     */
    public function test_get_score(): void {
        $row = static fn(?float $scaled, ?float $raw, ?float $max) => (object) [
            'scorescaled' => $scaled, 'scoreraw' => $raw, 'scoremax' => $max,
        ];
        $this->assertSame(0.0, results::get_score($row(-0.5, null, null)));
        $this->assertSame(100.0, results::get_score($row(null, 15, 10)));
        $this->assertSame(40.0, results::get_score($row(0.4, 9, 10)));
        $this->assertNull(results::get_score($row(null, 5, 0)));
        $this->assertNull(results::get_score($row(null, null, 10)));
    }

    /**
     * Scores are scaled to another maximum grade, and a changed rule recalculates all grades.
     */
    public function test_maximum_grade_and_rule_change(): void {
        global $DB;
        ['course' => $course, 'cm' => $cm, 'student' => $student] = $this->placed();
        $url = launcher::start($cm, (int) $student->id)->url;
        $this->generator->send_launch_statement($url, 'scored', ['score' => ['scaled' => 0.9]], '2026-10-01T10:00:00Z');
        $this->generator->send_launch_statement($url, 'scored', ['score' => ['scaled' => 0.4]], '2026-10-02T10:00:00Z');
        $this->assertSame(90.0, $this->grade($course, $cm, (int) $student->id));

        $nextpool = $DB->get_record('nextpool', ['id' => $cm->instance]);
        $nextpool->instance = $nextpool->id;
        $nextpool->grade = 20;
        $nextpool->grademethod = rules::GRADE_LATEST;
        nextpool_update_instance($nextpool);

        $this->assertSame(8.0, $this->grade($course, $cm, (int) $student->id));
    }

    /**
     * Voiding the only passed statement takes completion and grade back (M03.AC03).
     */
    public function test_void_recalculates(): void {
        ['course' => $course, 'cm' => $cm, 'student' => $student] = $this->placed(['completionstatus' => rules::COMPLETION_PASSED]);
        $url = launcher::start($cm, (int) $student->id)->url;
        $id = $this->generator->send_launch_statement($url, 'passed', ['score' => ['scaled' => 0.8], 'success' => true]);
        $this->assertSame(COMPLETION_COMPLETE, $this->completion($course, $cm, (int) $student->id));
        $this->assertSame(80.0, $this->grade($course, $cm, (int) $student->id));

        $this->generator->void_launch_statement($url, $id);

        $this->assertSame(COMPLETION_INCOMPLETE, $this->completion($course, $cm, (int) $student->id));
        $this->assertNull($this->grade($course, $cm, (int) $student->id));
    }

    /**
     * A void without course module context, e.g. from an API client, takes completion and grade back too
     * (bug143 follow-up, q130).
     *
     * Before, only voiding statements stored in the course module context reached mod_nextpool.
     */
    public function test_void_without_course_module_context(): void {
        global $DB;
        ['course' => $course, 'cm' => $cm, 'student' => $student] = $this->placed(['completionstatus' => rules::COMPLETION_PASSED]);
        $url = launcher::start($cm, (int) $student->id)->url;
        $id = $this->generator->send_launch_statement($url, 'passed', ['score' => ['scaled' => 0.8], 'success' => true]);
        $this->assertSame(COMPLETION_COMPLETE, $this->completion($course, $cm, (int) $student->id));

        [$voidid] = \local_eledia_lrs\api::store_statements([[
            'actor' => ['objectType' => 'Agent', 'account' => ['homePage' => 'https://tool.example.com', 'name' => 'tutor']],
            'verb' => ['id' => results::VERB_VOIDED],
            'object' => ['objectType' => 'StatementRef', 'id' => $id],
        ]], 'native');
        $row = $DB->get_record(\local_eledia_lrs\local\statement_store::TABLE, ['statementid' => $voidid], '*', MUST_EXIST);
        $this->assertNull($row->cmid);

        $this->assertSame(COMPLETION_INCOMPLETE, $this->completion($course, $cm, (int) $student->id));
        $this->assertNull($this->grade($course, $cm, (int) $student->id));
    }

    /**
     * Delete all statements of the LRS through its retention period, as the scheduled task does.
     */
    private function run_retention(): void {
        set_config('retentiondays', 30, 'local_eledia_lrs');
        $this->mock_clock_with_frozen(time() + 40 * DAYSECS);
        ob_start();
        (new \local_eledia_lrs\task\cleanup())->execute();
        ob_end_clean();
    }

    /**
     * The retention period of the LRS deletes the statements, but completion and grade stay (bug143, q130).
     */
    public function test_retention_keeps_completion_and_grade(): void {
        global $DB;
        ['course' => $course, 'cm' => $cm, 'student' => $student] = $this->placed(['completionstatus' => rules::COMPLETION_PASSED]);
        $url = launcher::start($cm, (int) $student->id)->url;
        $this->generator->send_launch_statement($url, 'passed', ['score' => ['scaled' => 0.8], 'success' => true]);
        $this->assertSame(COMPLETION_COMPLETE, $this->completion($course, $cm, (int) $student->id));
        $this->assertSame(80.0, $this->grade($course, $cm, (int) $student->id));

        $this->run_retention();

        $this->assertFalse(results::get((int) $student->id, (int) $cm->id, rules::GRADE_HIGHEST)->started);
        $this->assertSame(COMPLETION_COMPLETE, $this->completion($course, $cm, (int) $student->id));
        $this->assertSame(80.0, $this->grade($course, $cm, (int) $student->id));
        // Recalculating everyone, as core and a change of the grade rules do, keeps the grade as well.
        nextpool_update_grades($DB->get_record('nextpool', ['id' => $cm->instance]));
        $this->assertSame(80.0, $this->grade($course, $cm, (int) $student->id));

        // A later, worse attempt neither takes completion back nor lowers the highest score.
        $this->generator->send_launch_statement(launcher::start($cm, (int) $student->id)->url, 'failed', [
            'score' => ['scaled' => 0.3], 'success' => false,
        ]);
        $this->assertSame(COMPLETION_COMPLETE, $this->completion($course, $cm, (int) $student->id));
        $this->assertSame(80.0, $this->grade($course, $cm, (int) $student->id));
    }

    /**
     * After the retention period a void still takes completion and grade back (M03.AC03, q130).
     */
    public function test_void_after_retention(): void {
        ['course' => $course, 'cm' => $cm, 'student' => $student] = $this->placed(['completionstatus' => rules::COMPLETION_PASSED]);
        $this->generator->send_launch_statement(launcher::start($cm, (int) $student->id)->url, 'experienced');
        $this->run_retention();
        $url = launcher::start($cm, (int) $student->id)->url;
        $id = $this->generator->send_launch_statement($url, 'passed', ['score' => ['scaled' => 0.9], 'success' => true]);
        $this->assertSame(90.0, $this->grade($course, $cm, (int) $student->id));

        $this->generator->void_launch_statement($url, $id);

        $this->assertSame(COMPLETION_INCOMPLETE, $this->completion($course, $cm, (int) $student->id));
        $this->assertNull($this->grade($course, $cm, (int) $student->id));
    }

    /**
     * The rule of someone who does not meet it reads the stored state once, not through completion_info::get_data(),
     * which computes the custom rules again: that was an endless recursion on every course page (regression from bug143).
     */
    public function test_unmet_rule_reads_stored_state(): void {
        global $DB;
        ['course' => $course, 'cm' => $cm, 'student' => $student] = $this->placed(['completionstatus' => rules::COMPLETION_PASSED]);
        $cm = get_fast_modinfo($course)->get_cm((int) $cm->id);
        $completion = new custom_completion($cm, (int) $student->id);

        $before = $DB->perf_get_reads();
        $state = $completion->get_state('completionstatus');
        $reads = $DB->perf_get_reads() - $before;

        $this->assertSame(COMPLETION_INCOMPLETE, $state);
        $this->assertLessThan(10, $reads);
        $this->assertSame(COMPLETION_INCOMPLETE, $this->completion($course, $cm, (int) $student->id));
        $this->setUser($student);
        $details = \core_completion\cm_completion_details::get_instance($cm, (int) $student->id);
        $this->assertSame(COMPLETION_INCOMPLETE, $details->get_details()['completionstatus']->status);
    }

    /**
     * Grades from the remaining statements and the current grade, by grade rule (q130).
     *
     * @return array
     */
    public static function merge_provider(): array {
        return [
            'no grade yet' => [null, 70.0, rules::GRADE_FIRST, false, 70.0],
            'statements gone' => [80.0, null, rules::GRADE_LATEST, false, 80.0],
            'highest never goes down' => [80.0, 30.0, rules::GRADE_HIGHEST, false, 80.0],
            'highest goes up' => [80.0, 90.0, rules::GRADE_HIGHEST, false, 90.0],
            'latest follows the newest score' => [80.0, 30.0, rules::GRADE_LATEST, false, 30.0],
            'first stays' => [80.0, 30.0, rules::GRADE_FIRST, false, 80.0],
            'first after a rule change' => [80.0, 30.0, rules::GRADE_FIRST, true, 30.0],
            'nothing' => [null, null, rules::GRADE_HIGHEST, true, null],
        ];
    }

    /**
     * The grade stays when statements are gone; only the rule "latest score" lets it go down (q130).
     *
     * @param float|null $current Current grade in percent.
     * @param float|null $score Score of the remaining statements.
     * @param string $method Grade rule.
     * @param bool $rulechanged Whether the grade rule changed.
     * @param float|null $expected Expected grade in percent.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('merge_provider')]
    public function test_merge_score(?float $current, ?float $score, string $method, bool $rulechanged, ?float $expected): void {
        $this->assertSame($expected, results::merge_score($current, $score, $method, $rulechanged));
    }

    /**
     * Statements a learner sends with a Moodle session or an API client do not count (M03.AC04).
     */
    public function test_only_launch_statements_count(): void {
        ['course' => $course, 'cm' => $cm, 'student' => $student] = $this->placed();
        $statement = [
            'actor' => \local_eledia_lrs\local\iri::actor((int) $student->id),
            'verb' => ['id' => results::VERB_PASSED],
            'object' => ['objectType' => 'Activity', 'id' => \local_eledia_lrs\local\iri::cm((int) $cm->id)],
            'result' => ['score' => ['scaled' => 1.0], 'success' => true],
        ];
        \local_eledia_lrs\api::store_statements([$statement], 'native');

        $this->assertSame(COMPLETION_INCOMPLETE, $this->completion($course, $cm, (int) $student->id));
        $this->assertNull($this->grade($course, $cm, (int) $student->id));
        $this->assertFalse(results::get((int) $student->id, (int) $cm->id, rules::GRADE_HIGHEST)->started);
    }

    /**
     * Results of one learner never change another learner's completion or grade.
     */
    public function test_results_are_per_learner(): void {
        ['course' => $course, 'cm' => $cm, 'student' => $student] = $this->placed();
        $other = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $this->generator->send_launch_statement(launcher::start($cm, (int) $student->id)->url, 'passed', [
            'score' => ['scaled' => 0.6],
        ]);
        $this->assertSame(60.0, $this->grade($course, $cm, (int) $student->id));
        $this->assertNull($this->grade($course, $cm, (int) $other->id));
        $this->assertSame(COMPLETION_INCOMPLETE, $this->completion($course, $cm, (int) $other->id));
    }

    /**
     * After an update an unfinished learner starts afresh once; a finished one keeps the state (q13, M01.AC06).
     */
    public function test_restart_after_update(): void {
        ['course' => $course, 'cm' => $cm, 'student' => $student, 'item' => $item] = $this->placed();
        $finished = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $url = launcher::start($cm, (int) $student->id)->url;
        $this->generator->send_launch_statement($url, 'experienced');
        $doneurl = launcher::start($cm, (int) $finished->id)->url;
        $this->generator->send_launch_statement($doneurl, 'passed', ['score' => ['scaled' => 0.9]]);
        $this->assertSame(COMPLETION_COMPLETE, $this->completion($course, $cm, (int) $finished->id));

        $this->generator->publish_xapi_version((int) $item->id, ['assets/style.css' => 'body { color: red; }']);
        $this->expectOutputRegex('/updated to version 2/');
        $this->runAdhocTasks(\local_nextpool\task\distribute_version::class);
        $this->runAdhocTasks();
        $cm = get_fast_modinfo($course)->get_cm((int) $cm->id);

        $this->assertTrue(launcher::start($cm, (int) $student->id)->restarted);
        $this->assertFalse(launcher::start($cm, (int) $student->id)->restarted, 'only once');
        $this->assertFalse(launcher::start($cm, (int) $finished->id)->restarted);
        // Completion, grade and statements of earlier attempts stay (M01.AC06).
        $this->assertSame(COMPLETION_COMPLETE, $this->completion($course, $cm, (int) $finished->id));
        $this->assertSame(90.0, $this->grade($course, $cm, (int) $finished->id));
        $this->assertTrue(results::get((int) $student->id, (int) $cm->id, rules::GRADE_HIGHEST)->started);
    }

    /**
     * The info page shows the own progress and grade.
     */
    public function test_status(): void {
        global $DB;
        ['cm' => $cm, 'student' => $student] = $this->placed();
        $nextpool = $DB->get_record('nextpool', ['id' => $cm->instance]);
        $this->assertNull(results::get_status((int) $student->id, $cm, $nextpool));

        $this->generator->send_launch_statement(launcher::start($cm, (int) $student->id)->url, 'passed', [
            'score' => ['scaled' => 0.75],
            'completion' => true,
        ]);

        $status = results::get_status((int) $student->id, $cm, $nextpool);
        $this->assertSame([
            ['label' => get_string('status_started', 'mod_nextpool'), 'done' => true],
            ['label' => get_string('status_passed', 'mod_nextpool'), 'done' => true],
        ], $status['steps']);
        $this->assertTrue($status['finished']);
        $this->assertSame('75.00', $status['grade']['text']);
        $this->assertSame(75, $status['grade']['percent']);
        $this->assertSame(get_string('status_grade', 'mod_nextpool', '75.00'), $status['grade']['label']);
    }

    /**
     * Statements without a result do not need to be loaded for the evaluation, but still mark the
     * content as started (bug63, Q-23).
     */
    public function test_started_without_results(): void {
        global $DB;
        ['cm' => $cm, 'student' => $student] = $this->placed();
        $nextpool = $DB->get_record('nextpool', ['id' => $cm->instance]);
        $url = launcher::start($cm, (int) $student->id)->url;
        $this->generator->send_launch_statement($url, 'experienced');
        $this->generator->send_launch_statement($url, 'progressed');

        $evaluation = results::get((int) $student->id, (int) $cm->id, rules::GRADE_HIGHEST);
        $this->assertTrue($evaluation->started);
        $this->assertFalse($evaluation->completed);
        $this->assertNull($evaluation->score);
        $status = results::get_status((int) $student->id, $cm, $nextpool);
        $this->assertSame([true, false], array_column($status['steps'], 'done'));
        $this->assertFalse($status['finished']);
        $this->assertNull($status['grade']);

        $this->generator->send_launch_statement($url, 'completed');
        $this->assertTrue(results::get((int) $student->id, (int) $cm->id, rules::GRADE_HIGHEST)->completed);
    }

    /**
     * A hidden grade does not show on the info page of the learner (bug43).
     */
    public function test_status_hides_hidden_grade(): void {
        global $DB;
        ['cm' => $cm, 'student' => $student, 'course' => $course] = $this->placed();
        $nextpool = $DB->get_record('nextpool', ['id' => $cm->instance]);
        $this->generator->send_launch_statement(launcher::start($cm, (int) $student->id)->url, 'passed', [
            'score' => ['scaled' => 0.75],
        ]);
        $gradeitem = \grade_item::fetch([
            'courseid' => $course->id, 'itemtype' => 'mod', 'itemmodule' => 'nextpool', 'iteminstance' => $cm->instance,
        ]);
        $gradeitem->set_hidden(1);

        $this->setUser($student);
        $status = results::get_status((int) $student->id, $cm, $nextpool);
        $this->assertSame(get_string('status_passed', 'mod_nextpool'), $status['steps'][1]['label']);
        $this->assertNull($status['grade']);
    }

    /**
     * Renaming the activity does not recalculate the grades; changing the grade rules does (bug49).
     */
    public function test_update_recalculates_only_on_rule_change(): void {
        global $DB;
        ['course' => $course, 'cm' => $cm, 'student' => $student] = $this->placed();
        $url = launcher::start($cm, (int) $student->id)->url;
        $this->generator->send_launch_statement($url, 'scored', ['score' => ['scaled' => 0.9]]);
        $this->assertSame(90.0, $this->grade($course, $cm, (int) $student->id));

        // An override in the gradebook stands for a changed grade from elsewhere: it must survive a rename.
        $DB->set_field('grade_grades', 'finalgrade', 50, ['userid' => $student->id]);
        $nextpool = $DB->get_record('nextpool', ['id' => $cm->instance]);
        $nextpool->instance = $nextpool->id;
        $nextpool->name = 'Renamed';
        nextpool_update_instance(clone $nextpool);
        $this->assertSame(50.0, $this->grade($course, $cm, (int) $student->id));

        $nextpool->grademethod = rules::GRADE_LATEST;
        nextpool_update_instance(clone $nextpool);
        $this->assertSame(90.0, $this->grade($course, $cm, (int) $student->id));
    }

    /**
     * Grades follow the learning records only after the LRS transaction is committed (bug63, Q-16).
     */
    public function test_grade_follows_commit(): void {
        global $DB;
        ['course' => $course, 'cm' => $cm, 'student' => $student] = $this->placed();
        $url = launcher::start($cm, (int) $student->id)->url;

        $transaction = $DB->start_delegated_transaction();
        $this->generator->send_launch_statement($url, 'scored', ['score' => ['scaled' => 0.9]]);
        $this->assertNull($this->grade($course, $cm, (int) $student->id));
        $transaction->allow_commit();

        $this->assertSame(90.0, $this->grade($course, $cm, (int) $student->id));
    }
}
