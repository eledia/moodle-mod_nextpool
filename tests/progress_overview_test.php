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
use mod_nextpool\local\progress_overview;
use mod_nextpool\local\results;
use mod_nextpool\local\rules;
use mod_nextpool\output\progress_summary;
use mod_nextpool\table\progress_table;

/**
 * Tests for the progress overview of an activity (M07, task124, plan 21 §4).
 *
 * Covers test126 (AC01), test127 (AC02), test128 (AC03), test129 (AC04), test130 (AC05), test131 (AC06),
 * test132 (AC07), test133 (AC08) and test135 (drilldown).
 *
 * @package   mod_nextpool
 * @copyright 2026 eLeDia GmbH
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(progress_overview::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(progress_table::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(progress_summary::class)]
final class progress_overview_test extends \advanced_testcase {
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
     * @param array $course Course fields.
     * @return array course, cm, item, placement
     */
    private function placed(array $course = []): array {
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course(['enablecompletion' => 1] + $course);
        $item = $this->generator->create_xapi_item();
        $placement = $this->generator->place($item, $course, 'notify', ['grademethod' => rules::GRADE_HIGHEST]);
        $cm = get_fast_modinfo($course)->get_cm((int) $placement->cmid);
        return ['course' => $course, 'cm' => $cm, 'item' => $item, 'placement' => $placement];
    }

    /**
     * Send launch statements of a learner, oldest first.
     *
     * @param \cm_info $cm Course module.
     * @param int $userid Learner.
     * @param array[] $statements Verb and result of each statement.
     * @return \moodle_url Launch URL.
     */
    private function learn(\cm_info $cm, int $userid, array $statements): \moodle_url {
        $url = launcher::start($cm, $userid)->url;
        foreach ($statements as $i => [$verb, $result]) {
            $this->generator->send_launch_statement($url, $verb, $result, '2026-10-0' . ($i + 1) . 'T10:00:00Z');
        }
        return $url;
    }

    /**
     * Rows of the activity as the current user sees them, keyed by user id.
     *
     * @param \cm_info $cm Course module.
     * @return \stdClass[]
     */
    private function rows(\cm_info $cm): array {
        $rows = progress_overview::rows($cm, progress_overview::visible_group($cm), progress_overview::applied_versionnr($cm));
        return array_column($rows, null, 'id');
    }

    /**
     * Three learners: not started, started with 40 %, passed with 90 (M07.AC01, test126); values as results::get()
     * (FR-M07-09); every column shows a value, "–" without score (spec addendum 3).
     */
    public function test_summary_and_columns(): void {
        global $PAGE;
        ['course' => $course, 'cm' => $cm] = $this->placed();
        $none = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $started = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $passed = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $this->learn($cm, (int) $started->id, [
            ['launched', []],
            ['progressed', ['extensions' => [iri::EXT_PROGRESS => 40], 'duration' => 'PT1H5M']],
        ]);
        $this->learn($cm, (int) $passed->id, [
            ['launched', []],
            ['passed', ['score' => ['scaled' => 0.9], 'success' => true, 'completion' => true]],
        ]);
        $this->setUser($teacher);

        $rows = $this->rows($cm);
        $summary = progress_overview::summary($rows);

        $this->assertSame([(int) $none->id, (int) $started->id, (int) $passed->id], array_keys($rows));
        $this->assertSame(
            '2 of 3 started · 1 completed · 1 passed',
            get_string('progress_summary', 'mod_nextpool', $summary)
        );
        $this->assertSame(progress_overview::STATUS_NOTSTARTED, $rows[$none->id]->status);
        $this->assertSame(progress_overview::STATUS_STARTED, $rows[$started->id]->status);
        $this->assertSame(progress_overview::STATUS_COMPLETED, $rows[$passed->id]->status);
        $this->assertSame(learner_state::RESULT_PASSED, $rows[$passed->id]->result);
        foreach ([$none, $started, $passed] as $user) {
            $evaluation = results::get((int) $user->id, (int) $cm->id, rules::GRADE_HIGHEST);
            $this->assertSame($evaluation->score, $rows[$user->id]->score);
            $this->assertSame($evaluation->passed, $rows[$user->id]->result === learner_state::RESULT_PASSED);
        }

        $table = new progress_table($cm, new \moodle_url('/mod/nextpool/progress.php', ['id' => $cm->id]), true);
        $row = $rows[$started->id];
        $this->assertSame('Started', $table->col_status($row));
        $this->assertSame('40%', $table->col_progress($row));
        $this->assertSame('No result', $table->col_result($row));
        $this->assertStringContainsString('The content reports no score', $table->col_score($row));
        $this->assertStringContainsString('–', $table->col_score($row));
        $this->assertStringContainsString('1:05', $table->col_duration($row));
        $this->assertStringContainsString('Version 1', $table->col_version($row));
        $this->assertStringNotContainsString('older', $table->col_version($row));
        $this->assertStringContainsString('progress.php?id=' . $cm->id . '&amp;userid=' . $started->id, $table->col_attempts($row));
        $this->assertNotSame(get_string('never'), $table->col_lastaccess($row));
        $this->assertSame('90%', $table->col_score($rows[$passed->id]));
        $this->assertSame('Passed', $table->col_result($rows[$passed->id]));
        $this->assertSame('Not started', $table->col_status($rows[$none->id]));
        $this->assertSame(get_string('never'), $table->col_lastaccess($rows[$none->id]));
        $this->assertStringContainsString('No value', $table->col_score($rows[$none->id]));

        $summary = progress_summary::for_view($cm)->export_for_template($PAGE->get_renderer('core'));
        $this->assertSame('2 of 3 started · 1 completed · 1 passed', $summary['text']);
        $this->assertStringContainsString('/mod/nextpool/progress.php?id=' . $cm->id, $summary['url']);
    }

    /**
     * Learners and teachers without the capability see no progress; detail reporting plays no part
     * (M07.AC02, AC03, test127, test128); SCORM activities have none (pall-f).
     */
    public function test_access(): void {
        global $DB;
        ['course' => $course, 'cm' => $cm] = $this->placed();
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'teacher');
        $this->learn($cm, (int) $student->id, [['passed', ['score' => ['scaled' => 0.5]]]]);
        set_config('detailreporting', 0, 'local_eledia_lrs');
        set_config('detailpolicy', 0, 'local_eledia_lrs');

        $this->assertFalse(progress_overview::can_view($cm, (int) $student->id));
        $this->setUser($student);
        $this->assertNull(progress_summary::for_view($cm));

        $this->assertTrue(progress_overview::can_view($cm, (int) $teacher->id));
        $this->setUser($teacher);
        $row = $this->rows($cm)[$student->id];
        $this->assertSame(learner_state::RESULT_PASSED, $row->result);
        $this->assertSame(50.0, $row->score);

        $DB->set_field('nextpool', 'playertype', 'scorm2004', ['id' => $cm->instance]);
        $this->assertFalse(progress_overview::can_view($cm, (int) $teacher->id));
    }

    /**
     * Separate groups: a teacher without access to all groups sees only the learners of their group, in the table,
     * the summary and the drilldown (M07.AC04, test129).
     */
    public function test_separate_groups(): void {
        ['course' => $course, 'cm' => $cm] = $this->placed(['groupmode' => SEPARATEGROUPS, 'groupmodeforce' => 1]);
        $ina = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $inb = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'teacher');
        $nogroup = $this->getDataGenerator()->create_and_enrol($course, 'teacher');
        $groupa = $this->getDataGenerator()->create_group(['courseid' => $course->id]);
        $groupb = $this->getDataGenerator()->create_group(['courseid' => $course->id]);
        $this->getDataGenerator()->create_group_member(['groupid' => $groupa->id, 'userid' => $ina->id]);
        $this->getDataGenerator()->create_group_member(['groupid' => $groupa->id, 'userid' => $teacher->id]);
        $this->getDataGenerator()->create_group_member(['groupid' => $groupb->id, 'userid' => $inb->id]);
        $this->learn($cm, (int) $inb->id, [['completed', []]]);
        $cm = get_fast_modinfo($course)->get_cm((int) $cm->id);

        $this->setUser($teacher);
        $this->assertSame((int) $groupa->id, progress_overview::visible_group($cm));
        $rows = $this->rows($cm);
        $this->assertSame([(int) $ina->id], array_keys($rows));
        $this->assertSame(0, progress_overview::summary($rows)->started);
        $this->assertTrue(progress_overview::is_visible_learner($cm, (int) $ina->id));
        $this->assertFalse(progress_overview::is_visible_learner($cm, (int) $inb->id));
        $this->assertFalse(progress_overview::is_visible_learner($cm, (int) $teacher->id));

        $this->setUser($nogroup);
        $this->assertNull(progress_overview::visible_group($cm));
        $this->assertSame([], $this->rows($cm));

        $this->setAdminUser();
        $this->assertTrue(progress_overview::is_visible_learner($cm, (int) $inb->id));
    }

    /**
     * A teacher who started the activity does not appear (M07.AC05, test130).
     */
    public function test_teacher_trial_launch_does_not_count(): void {
        ['course' => $course, 'cm' => $cm] = $this->placed();
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $this->learn($cm, (int) $teacher->id, [['passed', ['score' => ['scaled' => 1]]]]);
        $this->setUser($teacher);

        $rows = $this->rows($cm);

        $this->assertSame([(int) $student->id], array_keys($rows));
        $summary = progress_overview::summary($rows);
        $this->assertSame(1, $summary->total);
        $this->assertSame(0, $summary->started);
        $this->assertFalse(progress_overview::is_visible_learner($cm, (int) $teacher->id));
    }

    /**
     * A learner with version 1 while version 2 is applied is marked as older (M07.AC06, test131, p109-f).
     */
    public function test_older_version(): void {
        ['course' => $course, 'cm' => $cm, 'item' => $item, 'placement' => $placement] = $this->placed();
        $old = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $this->learn($cm, (int) $old->id, [['launched', []]]);
        $version = $this->generator->publish_xapi_version((int) $item->id, ['assets/style.css' => 'body { margin: 0; }']);
        \local_nextpool\local\placement_manager::apply((int) $placement->id, (int) $version->id, (int) get_admin()->id);
        $cm = get_fast_modinfo($course)->get_cm((int) $cm->id);

        $this->assertSame(2, progress_overview::applied_versionnr($cm));
        $row = $this->rows($cm)[$old->id];

        $this->assertSame(1, $row->versionnr);
        $this->assertTrue($row->olderversion);
        $html = progress_table::version(1, true);
        $this->assertStringContainsString('Version 1', $html);
        $this->assertStringContainsString('older', $html);
        $this->assertStringContainsString('badge bg-secondary', $html);
    }

    /**
     * Deleted learning data: the row shows "not started"; the overview itself writes neither grade nor completion
     * (M07.AC07, test132, p109-g).
     */
    public function test_deleted_learning_data(): void {
        global $CFG;
        require_once($CFG->libdir . '/gradelib.php');
        ['course' => $course, 'cm' => $cm] = $this->placed();
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $this->learn($cm, (int) $student->id, [['passed', ['score' => ['scaled' => 0.8], 'completion' => true]]]);
        api::delete_launch_data((int) $cm->id);
        $grade = grade_get_grades($course->id, 'mod', 'nextpool', $cm->instance, (int) $student->id);
        $completion = (new \completion_info($course))->get_data($cm, false, (int) $student->id);

        $row = $this->rows($cm)[$student->id];
        progress_summary::for_view($cm);

        $this->assertSame(progress_overview::STATUS_NOTSTARTED, $row->status);
        $this->assertFalse($row->started);
        $this->assertEquals($grade, grade_get_grades($course->id, 'mod', 'nextpool', $cm->instance, (int) $student->id));
        $this->assertEquals(
            $completion->completionstate,
            (new \completion_info($course))->get_data($cm, false, (int) $student->id)->completionstate
        );
    }

    /**
     * Rows for the filters of the status menu (M07.AC08, test133).
     *
     * @return array
     */
    public static function filter_provider(): array {
        return [
            'all' => [progress_overview::FILTER_ALL, ['none', 'started', 'failed', 'passed']],
            'not started' => [progress_overview::STATUS_NOTSTARTED, ['none']],
            'started' => [progress_overview::STATUS_STARTED, ['started', 'failed']],
            'completed' => [progress_overview::STATUS_COMPLETED, ['passed']],
            'failed' => [progress_overview::FILTER_FAILED, ['failed']],
            'unknown filter shows all' => ['other', ['none', 'started', 'failed', 'passed']],
        ];
    }

    /**
     * Each filter returns exactly the matching rows (M07.AC08).
     *
     * @param string $filter Filter.
     * @param string[] $expected Names of the expected rows, in user id order.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('filter_provider')]
    public function test_filter(string $filter, array $expected): void {
        $rows = [
            self::row(1, 'none', progress_overview::STATUS_NOTSTARTED, learner_state::RESULT_NONE),
            self::row(2, 'started', progress_overview::STATUS_STARTED, learner_state::RESULT_NONE),
            self::row(3, 'failed', progress_overview::STATUS_STARTED, learner_state::RESULT_FAILED),
            self::row(4, 'passed', progress_overview::STATUS_COMPLETED, learner_state::RESULT_PASSED),
        ];

        $this->assertSame($expected, array_column(progress_overview::filter($rows, $filter), 'lastname'));
    }

    /**
     * Columns and the expected order of the rows a, b, c ascending (descending is the reverse).
     *
     * @return array
     */
    public static function sort_provider(): array {
        return [
            'last name' => ['lastname', ['a', 'b', 'c']],
            'first name' => ['firstname', ['c', 'b', 'a']],
            'status' => ['status', ['a', 'b', 'c']],
            'progress (missing first)' => ['progress', ['c', 'a', 'b']],
            'result' => ['result', ['b', 'a', 'c']],
            'score (missing first)' => ['score', ['a', 'c', 'b']],
            'attempts' => ['attempts', ['a', 'c', 'b']],
            'duration' => ['duration', ['b', 'a', 'c']],
            'version (missing first)' => ['version', ['a', 'c', 'b']],
            'last access (missing first)' => ['lastaccess', ['a', 'b', 'c']],
        ];
    }

    /**
     * Sorting by every column in both directions (M07.AC08, test133).
     *
     * @param string $column Column.
     * @param string[] $ascending Last names in ascending order.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('sort_provider')]
    public function test_sort(string $column, array $ascending): void {
        $a = self::row(1, 'a', progress_overview::STATUS_NOTSTARTED, learner_state::RESULT_FAILED, 'Zoe');
        $a->progress = 10.0;
        $a->attempts = 0;
        $a->duration = 60;
        $b = self::row(2, 'b', progress_overview::STATUS_STARTED, learner_state::RESULT_NONE, 'Max');
        $b->progress = 50.0;
        $b->score = 90.0;
        $b->attempts = 3;
        $b->duration = 0;
        $b->versionnr = 2;
        $b->lastaccess = 100;
        $c = self::row(3, 'c', progress_overview::STATUS_COMPLETED, learner_state::RESULT_PASSED, 'Ann');
        $c->score = 40.0;
        $c->attempts = 1;
        $c->duration = 120;
        $c->versionnr = 1;
        $c->lastaccess = 200;
        $rows = [$b, $c, $a];

        $this->assertSame($ascending, array_column(progress_overview::sort($rows, [$column => SORT_ASC]), 'lastname'));
        $this->assertSame(
            array_reverse($ascending),
            array_column(progress_overview::sort($rows, [$column => SORT_DESC]), 'lastname')
        );
    }

    /**
     * Equal values keep the order last name, first name, user id.
     */
    public function test_sort_ties(): void {
        $rows = [
            self::row(3, 'Brown', progress_overview::STATUS_STARTED, learner_state::RESULT_NONE, 'Ann'),
            self::row(2, 'adams', progress_overview::STATUS_STARTED, learner_state::RESULT_NONE, 'Bea'),
            self::row(1, 'Brown', progress_overview::STATUS_STARTED, learner_state::RESULT_NONE, 'Ann'),
        ];

        $this->assertSame([2, 1, 3], array_column(progress_overview::sort($rows, ['status' => SORT_DESC]), 'id'));
    }

    /**
     * Attempts of a learner with start, version, result and score (US-M07-4, q107, test135).
     */
    public function test_attempts(): void {
        ['course' => $course, 'cm' => $cm] = $this->placed();
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $this->learn($cm, (int) $student->id, [
            ['launched', []],
            ['failed', ['score' => ['scaled' => 0.4]]],
            ['launched', []],
            ['passed', ['score' => ['scaled' => 0.9]]],
        ]);

        $attempts = progress_overview::attempts($cm, (int) $student->id);

        $this->assertCount(2, $attempts);
        $this->assertSame(1, $attempts[0]->number);
        $this->assertSame(strtotime('2026-10-01T10:00:00Z'), $attempts[0]->start);
        $this->assertSame(1, $attempts[0]->versionnr);
        $this->assertSame('failed', $attempts[0]->result);
        $this->assertEquals(40, $attempts[0]->score);
        $this->assertSame('passed', $attempts[1]->result);
        $this->assertEquals(90, $attempts[1]->score);
        $this->assertSame(['number', 'start', 'versionnr', 'result', 'score'], array_keys((array) $attempts[0]));
    }

    /**
     * Learning time as h:mm with a written-out text for screen readers (ASSUMPTION-M07-2).
     */
    public function test_duration(): void {
        $this->assertStringContainsString('0:00', progress_table::duration(0));
        $html = progress_table::duration(3900);
        $this->assertStringContainsString('<span aria-hidden="true">1:05</span>', $html);
        $this->assertStringContainsString(format_time(3900), $html);
    }

    /**
     * 2000 learners stay usable: rows, summary, filter and sort of one page in a few seconds (p109-c, R5).
     *
     * Only with PHPUNIT_LONGTEST, because creating the learners takes long.
     */
    public function test_many_learners(): void {
        global $DB;
        if (!PHPUNIT_LONGTEST) {
            $this->markTestSkipped('PHPUNIT_LONGTEST is not defined');
        }
        ['course' => $course, 'cm' => $cm] = $this->placed();
        $enrol = enrol_get_plugin('manual');
        $instance = $DB->get_record('enrol', ['courseid' => $course->id, 'enrol' => 'manual'], '*', MUST_EXIST);
        $studentrole = (int) $DB->get_field('role', 'id', ['shortname' => 'student']);
        for ($i = 0; $i < 2000; $i++) {
            $user = $this->getDataGenerator()->create_user();
            $enrol->enrol_user($instance, (int) $user->id, $studentrole);
        }

        $start = microtime(true);
        $rows = $this->rows($cm);
        $summary = progress_overview::summary($rows);
        $sorted = progress_overview::sort(progress_overview::filter($rows, 'all'), ['lastaccess' => SORT_DESC]);
        $page = array_slice($sorted, 0, 50);
        $elapsed = microtime(true) - $start;

        $this->assertSame(2000, $summary->total);
        $this->assertCount(50, $page);
        $this->assertLessThan(10, $elapsed);
    }

    /**
     * A row as progress_overview::rows() returns it.
     *
     * @param int $id User id.
     * @param string $lastname Last name.
     * @param string $status Status.
     * @param string $result Result.
     * @param string $firstname First name.
     * @return \stdClass
     */
    private static function row(int $id, string $lastname, string $status, string $result, string $firstname = 'X'): \stdClass {
        return (object) [
            'id' => $id,
            'firstname' => $firstname,
            'lastname' => $lastname,
            'started' => $status !== progress_overview::STATUS_NOTSTARTED,
            'status' => $status,
            'result' => $result,
            'progress' => null,
            'score' => null,
            'attempts' => 0,
            'duration' => 0,
            'versionnr' => null,
            'lastaccess' => null,
            'olderversion' => false,
        ];
    }
}
