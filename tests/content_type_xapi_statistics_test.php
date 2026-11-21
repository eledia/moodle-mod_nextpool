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
use local_nextpool\local\item_statistics;
use local_nextpool\local\placement_manager;
use mod_nextpool\content_type\xapi;
use mod_nextpool\content_type\xapi_statistics;
use mod_nextpool\local\launcher;
use mod_nextpool\local\learner_state;

/**
 * Tests for the anonymous statistics of xAPI items (F15, plan 21 §5.3, task126).
 *
 * Covers F15.AC01 (test136), AC02 (test137 end to end), AC04 (test139), AC05 (test140), AC07 (test142), p110-c,
 * p110-d, q122, q123.
 *
 * @package   mod_nextpool
 * @copyright 2026 eLeDia GmbH
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(xapi_statistics::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(xapi::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(item_statistics::class)]
final class content_type_xapi_statistics_test extends \advanced_testcase {
    /** @var \mod_nextpool_generator */
    private \mod_nextpool_generator $generator;

    /** @var array[] Statements of a learner who completed and passed. */
    private const PASSED = [
        ['launched', []],
        ['completed', ['duration' => 'PT10M']],
        ['passed', ['score' => ['scaled' => 0.8], 'success' => true]],
    ];

    /** @var array[] Statements of a learner who completed and failed. */
    private const FAILED = [
        ['launched', []],
        ['completed', ['duration' => 'PT20M']],
        ['failed', ['score' => ['scaled' => 0.3], 'success' => false]],
    ];

    /** @var array[] Statements of a learner who only started. */
    private const STARTED = [['launched', []]];

    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        // Grade and completion follow progress_updated after the outermost transaction (see results_test).
        $this->preventResetByRollback();
        $this->generator = $this->getDataGenerator()->get_plugin_generator('mod_nextpool');
        $this->setAdminUser();
    }

    /**
     * Place an item in a new course.
     *
     * @param \stdClass $item Item.
     * @param string $policy Update policy.
     * @return array course, placement, cm
     */
    private function place(\stdClass $item, string $policy = 'pinned'): array {
        $course = $this->getDataGenerator()->create_course(['enablecompletion' => 1, 'fullname' => 'Secret course']);
        $placement = $this->generator->place($item, $course, $policy);
        return ['course' => $course, 'placement' => $placement, 'cm' => $this->cm($placement)];
    }

    /**
     * Fresh course module of a placement.
     *
     * @param \stdClass $placement Placement.
     * @return \cm_info
     */
    private function cm(\stdClass $placement): \cm_info {
        return get_fast_modinfo((int) $placement->courseid)->get_cm((int) $placement->cmid);
    }

    /**
     * Enrol new students and let them learn.
     *
     * @param \stdClass $course Course.
     * @param \cm_info $cm Course module.
     * @param int $count Number of students.
     * @param array[] $statements Verb and result of each statement.
     * @param string $day Day in October 2026, two digits.
     * @return int[] User ids.
     */
    private function learners(\stdClass $course, \cm_info $cm, int $count, array $statements, string $day = '01'): array {
        $userids = [];
        for ($i = 0; $i < $count; $i++) {
            $user = $this->getDataGenerator()->create_and_enrol($course, 'student');
            $this->learn($cm, (int) $user->id, $statements, $day);
            $userids[] = (int) $user->id;
        }
        return $userids;
    }

    /**
     * Statements of one person in an activity.
     *
     * @param \cm_info $cm Course module.
     * @param int $userid User id.
     * @param array[] $statements Verb and result of each statement.
     * @param string $day Day in October 2026, two digits.
     */
    private function learn(\cm_info $cm, int $userid, array $statements, string $day = '01'): void {
        $url = launcher::start($cm, $userid)->url;
        foreach ($statements as $i => [$verb, $result]) {
            $this->generator->send_launch_statement($url, $verb, $result, '2026-10-' . $day . 'T10:0' . $i . ':00Z');
        }
    }

    /**
     * Two courses, 12 learners: 10 started, 8 completed, 6 passed (F15.AC01, test136, FR-F15-01, FR-F15-05).
     */
    public function test_figures_over_two_courses(): void {
        $item = $this->generator->create_xapi_item(['duration' => 900]);
        ['course' => $first, 'cm' => $firstcm] = $this->place($item);
        ['course' => $second, 'cm' => $secondcm] = $this->place($item);
        $this->learners($first, $firstcm, 4, self::PASSED);
        $this->learners($first, $firstcm, 1, self::FAILED);
        $this->learners($first, $firstcm, 1, self::STARTED);
        $this->learners($first, $firstcm, 1, []);
        $this->learners($second, $secondcm, 2, self::PASSED);
        $this->learners($second, $secondcm, 1, self::FAILED);
        $this->learners($second, $secondcm, 1, self::STARTED);
        $this->learners($second, $secondcm, 1, []);

        $figures = (new xapi())->get_learning_statistics($item, [(int) $firstcm->id, (int) $secondcm->id]);

        $this->assertSame(['coursecount', 'total', 'versions'], array_keys($figures));
        $this->assertSame(2, $figures['coursecount']);
        $this->assertSame([1], array_keys($figures['versions']));
        $this->assertSame([
            'started' => 10,
            'completed' => 8,
            'passed' => 6,
            'completionrate' => 80.0,
            'passrate' => 75.0,
            'scoremedian' => 80.0,
            'scorelow' => 67.5,
            'scorehigh' => 80.0,
            'durationmedian' => 600,
            'attemptsmedian' => 1,
        ], $figures['total']['values']);
        $this->assertSame([], $figures['total']['flags']);
        $this->assertSame($figures['total'], $figures['versions'][1]);
        $this->assertStringNotContainsString('Secret course', json_encode($figures));

        $this->assertTrue(item_statistics::compute((int) $item->id, 5000));
        $statistics = item_statistics::get((int) $item->id);
        $this->assertTrue($statistics->supported);
        $this->assertSame(2, $statistics->courses);
        $this->assertSame(2, $statistics->activities);
        $this->assertSame(900, $statistics->expectedduration);
        $this->assertSame(5000, $statistics->timecalculated);
        $this->assertSame(2, $statistics->coursecount);
        $this->assertSame(10, $statistics->total->started);
        $this->assertSame(80.0, $statistics->total->completionrate);
        $this->assertSame(67.5, $statistics->total->scorelow);
        $this->assertTrue($statistics->versions[0]->used);
        $this->assertSame(6, $statistics->versions[0]->figures->passed);
    }

    /**
     * Version 1 with 9 and version 2 with 3 learners: version 2 is too small and the total would give it away
     * (F15.AC02, test137, FR-F15-02 to FR-F15-04).
     */
    public function test_small_version_and_derivation(): void {
        $item = $this->generator->create_xapi_item();
        ['course' => $course, 'placement' => $placement, 'cm' => $cm] = $this->place($item);
        $this->learners($course, $cm, 9, self::PASSED);
        $version = $this->generator->publish_xapi_version((int) $item->id, ['assets/style.css' => 'body { color: red; }']);
        placement_manager::apply((int) $placement->id, (int) $version->id);
        $this->learners($course, $this->cm($placement), 3, self::PASSED, '05');

        $figures = xapi_statistics::compute([(int) $cm->id]);

        $this->assertSame([1, 2], array_keys($figures['versions']));
        $this->assertSame(9, $figures['versions'][1]['values']['started']);
        $this->assertSame(100.0, $figures['versions'][1]['values']['passrate']);
        $this->assertSame([], $figures['versions'][1]['flags']);
        $this->assertSame([null], array_values(array_unique($figures['versions'][2]['values'], SORT_REGULAR)));
        $this->assertSame([item_statistics::FLAG_SMALL], array_values(array_unique($figures['versions'][2]['flags'])));
        $this->assertSame([null], array_values(array_unique($figures['total']['values'], SORT_REGULAR)));
        $this->assertSame([item_statistics::FLAG_DERIVED], array_values(array_unique($figures['total']['flags'])));
        $this->assertNull($figures['coursecount']);

        item_statistics::compute((int) $item->id);
        $statistics = item_statistics::get((int) $item->id);
        $this->assertNull($statistics->total->started);
        $this->assertSame(item_statistics::FLAG_DERIVED, $statistics->total->flags['started']);
        $this->assertSame(9, $statistics->versions[0]->figures->started);
        $this->assertSame(item_statistics::FLAG_SMALL, $statistics->versions[1]->figures->flags['started']);
    }

    /**
     * Trial launches of teachers and the editorial team, site admins and objections do not count; people who left
     * the course do (F15.AC04, test139, FR-F15-07, q123).
     */
    public function test_who_counts(): void {
        $item = $this->generator->create_xapi_item();
        ['course' => $course, 'cm' => $cm] = $this->place($item);
        $students = $this->learners($course, $cm, 5, self::PASSED);
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $this->learn($cm, (int) $teacher->id, self::FAILED);
        // Editorial team: a manager on the site, not enrolled.
        $editor = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->role_assign('manager', (int) $editor->id, \context_system::instance()->id);
        $this->learn($cm, (int) $editor->id, self::FAILED);
        $this->learn($cm, (int) get_admin()->id, self::FAILED);
        // Objection (D8) of an enrolled student.
        $objected = $this->learners($course, $cm, 1, self::FAILED)[0];
        $objection = $this->getDataGenerator()->create_role(['shortname' => 'objection']);
        assign_capability(learner_state::CAPABILITY, CAP_PROHIBIT, $objection, \context_system::instance());
        role_assign($objection, $objected, $cm->context);
        // A student who left the course after learning still counts (q123).
        $former = $this->learners($course, $cm, 1, self::FAILED)[0];
        $instance = array_values(enrol_get_instances((int) $course->id, true))[0];
        enrol_get_plugin($instance->enrol)->unenrol_user($instance, $former);

        $learners = xapi_statistics::learners($cm);
        $figures = xapi_statistics::compute([(int) $cm->id]);

        $this->assertSame(array_merge($students, [$former]), $learners);
        $this->assertTrue(api::has_launch_statements((int) $teacher->id, (int) $cm->id));
        $this->assertSame(6, $figures['total']['values']['started']);
        $this->assertSame(5, $figures['total']['values']['passed']);
    }

    /**
     * New statements show only after the next calculation, with its time (F15.AC05, test140, FR-F15-06).
     */
    public function test_figures_change_with_the_next_calculation(): void {
        $item = $this->generator->create_xapi_item();
        ['course' => $course, 'cm' => $cm] = $this->place($item);
        $this->learners($course, $cm, 5, self::PASSED);
        item_statistics::compute((int) $item->id, 1000);

        $this->learners($course, $cm, 1, self::STARTED, '02');

        $statistics = item_statistics::get((int) $item->id);
        $this->assertSame(1000, $statistics->timecalculated);
        $this->assertSame(5, $statistics->total->started);

        ob_start();
        (new \local_nextpool\task\compute_item_statistics())->execute();
        ob_end_clean();

        $statistics = item_statistics::get((int) $item->id);
        $this->assertGreaterThan(1000, $statistics->timecalculated);
        $this->assertSame(6, $statistics->total->started);
        $this->assertSame(83.33, $statistics->total->completionrate);
    }

    /**
     * Deleting a course lowers the figures with the next calculation and checks the minimum again (F15.AC07,
     * test142, FR-F15-08, FR-ALL-04).
     */
    public function test_deleted_course_lowers_the_figures(): void {
        $item = $this->generator->create_xapi_item();
        ['course' => $first, 'cm' => $firstcm] = $this->place($item);
        ['course' => $second, 'cm' => $secondcm] = $this->place($item);
        $this->learners($first, $firstcm, 3, self::PASSED);
        $this->learners($second, $secondcm, 6, self::PASSED);
        item_statistics::compute((int) $item->id);
        $this->assertSame(9, item_statistics::get((int) $item->id)->total->started);

        delete_course($second, false);
        item_statistics::compute((int) $item->id);

        $statistics = item_statistics::get((int) $item->id);
        $this->assertSame(1, $statistics->courses);
        $this->assertNull($statistics->total->started);
        $this->assertSame(item_statistics::FLAG_SMALL, $statistics->total->flags['started']);
        $this->assertNull($statistics->coursecount);
    }

    /**
     * Someone who learned the item in two courses counts once, in the version of the latest learning step (p110-c).
     */
    public function test_people_not_activities(): void {
        $item = $this->generator->create_xapi_item();
        ['course' => $first, 'cm' => $firstcm] = $this->place($item);
        $this->generator->publish_xapi_version((int) $item->id, ['assets/style.css' => 'body { color: red; }']);
        ['course' => $second, 'cm' => $secondcm] = $this->place($item);
        for ($i = 0; $i < 5; $i++) {
            $user = $this->getDataGenerator()->create_user();
            $this->getDataGenerator()->enrol_user((int) $user->id, (int) $first->id, 'student');
            $this->getDataGenerator()->enrol_user((int) $user->id, (int) $second->id, 'student');
            $this->learn($firstcm, (int) $user->id, self::FAILED, '01');
            $this->learn($secondcm, (int) $user->id, self::PASSED, '05');
        }

        $figures = xapi_statistics::compute([(int) $firstcm->id, (int) $secondcm->id]);

        $this->assertSame(5, $figures['total']['values']['started']);
        $this->assertSame(5, $figures['total']['values']['passed']);
        $this->assertSame([2], array_keys($figures['versions']));
        $this->assertSame(2, $figures['coursecount']);
    }

    /**
     * Content without a result: pass rate and scores are "none", not too small or 0 % (spec F15 edge case).
     */
    public function test_values_nobody_has(): void {
        $item = $this->generator->create_xapi_item();
        ['course' => $course, 'cm' => $cm] = $this->place($item);
        $this->learners($course, $cm, 5, self::STARTED);

        $total = xapi_statistics::compute([(int) $cm->id])['total'];

        $this->assertSame(5, $total['values']['started']);
        $this->assertSame(0.0, $total['values']['completionrate']);
        $this->assertNull($total['values']['passrate']);
        $this->assertSame([
            'passrate' => item_statistics::FLAG_NONE,
            'scoremedian' => item_statistics::FLAG_NONE,
            'scorelow' => item_statistics::FLAG_NONE,
            'scorehigh' => item_statistics::FLAG_NONE,
            'durationmedian' => item_statistics::FLAG_NONE,
        ], $total['flags']);
    }

    /**
     * SCORM 2004 activities and missing course modules have no learning data (pall-f).
     */
    public function test_scorm_and_missing_activities(): void {
        global $DB;
        $item = $this->generator->create_xapi_item();
        ['course' => $course, 'cm' => $cm] = $this->place($item);
        $this->learners($course, $cm, 5, self::PASSED);
        $DB->set_field('nextpool', 'playertype', 'scorm2004', ['id' => $cm->instance]);

        $figures = xapi_statistics::compute([(int) $cm->id, 999999]);

        $this->assertSame(item_statistics::FLAG_SMALL, $figures['total']['flags']['started']);
        $this->assertSame([], $figures['versions']);
    }

    /**
     * Percentiles with linear interpolation (median, middle half q122).
     *
     * @return array
     */
    public static function percentile_provider(): array {
        return [
            'none' => [[], 50, null],
            'one' => [[40], 25, 40.0],
            'odd median' => [[30, 10, 20], 50, 20.0],
            'even median' => [[10, 20, 30, 40], 50, 25.0],
            'lower quartile' => [[10, 20, 30, 40, 50], 25, 20.0],
            'upper quartile' => [[10, 20, 30, 40], 75, 32.5],
        ];
    }

    /**
     * Percentile of some values.
     *
     * @param array $values Values.
     * @param int $percent Percentile.
     * @param float|null $expected Expected result.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('percentile_provider')]
    public function test_percentile(array $values, int $percent, ?float $expected): void {
        $this->assertSame($expected, xapi_statistics::percentile($values, $percent));
    }
}
