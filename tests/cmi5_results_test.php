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

use local_eledia_lrs\local\endpoint\controller;
use local_eledia_lrs\local\endpoint\fetch;
use local_eledia_lrs\local\endpoint\request;
use mod_nextpool\local\cmi5\course_structure;
use mod_nextpool\local\cmi5\launcher as cmi5_launcher;
use mod_nextpool\local\cmi5\satisfaction;
use mod_nextpool\local\results;
use mod_nextpool\local\rules;

/**
 * Tests for completion and grade of cmi5 activities (task227, test264–test267).
 *
 * @package   mod_nextpool
 * @copyright 2026 eLeDia GmbH
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(satisfaction::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(results::class)]
final class cmi5_results_test extends \advanced_testcase {
    /** @var \mod_nextpool_generator */
    private \mod_nextpool_generator $generator;

    /** @var int Seconds added to statement timestamps, so that they stay in order. */
    private int $tick = 0;

    #[\Override]
    protected function setUp(): void {
        global $CFG;
        require_once($CFG->libdir . '/completionlib.php');
        parent::setUp();
        $this->resetAfterTest();
        // Completion and grade follow progress_updated, whose observer runs after the commit (as results_test).
        $this->preventResetByRollback();
        $this->generator = $this->getDataGenerator()->get_plugin_generator('mod_nextpool');
    }

    /**
     * A course with a placed cmi5 package and an enrolled student.
     *
     * @param array $units Units for create_cmi5_manifest().
     * @return array course, item, cm (cm_info), student
     */
    private function placed(array $units): array {
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course(['enablecompletion' => 1]);
        $package = $this->generator->create_cmi5_package($this->generator->create_cmi5_manifest($units));
        $item = $this->generator->create_cmi5_item(['title' => 'Fire safety'], $package);
        $placement = $this->generator->place($item, $course);
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $cm = get_fast_modinfo($course)->get_cm((int) $placement->cmid);
        return ['course' => $course, 'item' => $item, 'cm' => $cm, 'student' => $student];
    }

    /**
     * Launch a unit, fetch the credential and send a session: initialized, the given results, terminated.
     *
     * @param \cm_info $cm Activity.
     * @param int $userid Learner.
     * @param string $unitid Publisher id of the unit.
     * @param array $results Verb (completed, passed, failed) => scaled score or null.
     */
    private function session(\cm_info $cm, int $userid, string $unitid, array $results): void {
        $launch = cmi5_launcher::start($cm, $userid, course_structure::hash($unitid));
        $fetch = (string) $launch->url->get_param('fetch');
        $code = substr($fetch, strrpos($fetch, '/') + 1);
        $auth = 'Basic ' . fetch::handle('POST', '/' . $code)->decoded()['auth-token'];
        $statements = [$this->statement($launch, $userid, 'initialized')];
        foreach ($results as $verb => $scaled) {
            $statements[] = $this->statement($launch, $userid, $verb, $scaled);
        }
        $statements[] = $this->statement($launch, $userid, 'terminated');
        $headers = ['X-Experience-API-Version' => '1.0.3', 'Content-Type' => 'application/json', 'Authorization' => $auth];
        $response = controller::handle(new request('POST', '/statements', [], $headers, json_encode($statements)));
        $this->assertSame(200, $response->status, $response->body);
    }

    /**
     * One cmi5 defined statement of a unit.
     *
     * @param \stdClass $launch Launch from cmi5_launcher::start().
     * @param int $userid Learner.
     * @param string $verb initialized, completed, passed, failed or terminated.
     * @param float|null $scaled Scaled score for passed or failed.
     * @return array
     */
    private function statement(\stdClass $launch, int $userid, string $verb, ?float $scaled = null): array {
        $this->tick++;
        $category = [['id' => 'https://w3id.org/xapi/cmi5/context/categories/cmi5']];
        $result = null;
        if ($verb === 'completed') {
            $result = ['completion' => true, 'duration' => 'PT10S'];
        } else if ($verb === 'passed' || $verb === 'failed') {
            $result = ['success' => $verb === 'passed', 'duration' => 'PT10S'];
            if ($scaled !== null) {
                $result['score'] = ['scaled' => $scaled];
            }
        } else if ($verb === 'terminated') {
            $result = ['duration' => 'PT20S'];
        }
        if ($result !== null && (isset($result['success']) || isset($result['completion']))) {
            $category[] = ['id' => 'https://w3id.org/xapi/cmi5/context/categories/moveon'];
        }
        $statement = [
            'id' => \core\uuid::generate(),
            'actor' => json_decode($launch->url->get_param('actor'), true),
            'verb' => ['id' => 'http://adlnet.gov/expapi/verbs/' . $verb],
            'object' => ['id' => $launch->url->get_param('activityId')],
            'context' => [
                'registration' => $launch->url->get_param('registration'),
                'contextActivities' => ['category' => $category],
                'extensions' => ['https://w3id.org/xapi/cmi5/context/extensions/sessionid' => $launch->session],
            ],
            'timestamp' => gmdate('Y-m-d\TH:i:s', time() + $this->tick) . 'Z',
        ];
        if ($result !== null) {
            $statement['result'] = $result;
        }
        return $statement;
    }

    /**
     * Completion state of a learner.
     *
     * @param \cm_info $cm Activity.
     * @param int $userid Learner.
     * @return int
     */
    private function completion(\cm_info $cm, int $userid): int {
        $completion = new \completion_info($cm->get_course());
        return (int) $completion->get_data($cm, false, $userid)->completionstate;
    }

    /**
     * moveOn rules of a unit (test264, M09.AC04, FR-M09-12).
     *
     * @return array[]
     */
    public static function moveon_provider(): array {
        return [
            'passed: completed only' => ['Passed', ['completed' => null], false],
            'passed: passed' => ['Passed', ['passed' => null], true],
            'completed: completed' => ['Completed', ['completed' => null], true],
            'completed: passed only' => ['Completed', ['passed' => null], false],
            'and: completed only' => ['CompletedAndPassed', ['completed' => null], false],
            'and: both' => ['CompletedAndPassed', ['completed' => null, 'passed' => null], true],
            'or: passed' => ['CompletedOrPassed', ['passed' => null], true],
            'or: failed' => ['CompletedOrPassed', ['failed' => null], false],
            'not applicable: started' => ['NotApplicable', [], true],
        ];
    }

    /**
     * A single unit with each moveOn rule.
     *
     * @param string $moveon moveOn of the unit.
     * @param array $results Results sent in one session.
     * @param bool $complete Expected completion of the activity.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('moveon_provider')]
    public function test_moveon(string $moveon, array $results, bool $complete): void {
        ['cm' => $cm, 'student' => $student] = $this->placed([['id' => 'https://example.com/au/1', 'moveOn' => $moveon]]);
        $this->assertSame(rules::COMPLETION_CMI5, $cm->customdata['customcompletionrules']['completionstatus']);

        $this->session($cm, (int) $student->id, 'https://example.com/au/1', $results);

        $this->assertSame($complete, results::get((int) $student->id, (int) $cm->id, rules::GRADE_HIGHEST)->satisfied);
        $this->assertSame($complete ? COMPLETION_COMPLETE : COMPLETION_INCOMPLETE, $this->completion($cm, (int) $student->id));
    }

    /**
     * Three units in a block: complete after the third; block and course recorded as satisfied once (test265, M09.AC06).
     */
    public function test_three_units(): void {
        $block = 'https://example.com/block/a';
        ['cm' => $cm, 'student' => $student] = $this->placed([
            ['id' => 'https://example.com/au/1', 'moveOn' => 'Completed', 'block' => $block],
            ['id' => 'https://example.com/au/2', 'moveOn' => 'Completed', 'block' => $block],
            ['id' => 'https://example.com/au/3', 'moveOn' => 'Completed'],
        ]);
        $userid = (int) $student->id;

        $this->session($cm, $userid, 'https://example.com/au/1', ['completed' => null]);
        $this->session($cm, $userid, 'https://example.com/au/2', ['completed' => null]);
        $evaluation = results::get($userid, (int) $cm->id, rules::GRADE_HIGHEST);
        $this->assertFalse($evaluation->satisfied);
        $this->assertTrue($evaluation->blocks[course_structure::hash($block)]);
        $this->assertSame(COMPLETION_INCOMPLETE, $this->completion($cm, $userid));

        $this->session($cm, $userid, 'https://example.com/au/3', ['completed' => null]);
        $this->assertTrue(results::get($userid, (int) $cm->id, rules::GRADE_HIGHEST)->satisfied);
        $this->assertSame(COMPLETION_COMPLETE, $this->completion($cm, $userid));

        $satisfied = array_values(array_filter(
            $this->lms_statements($cm, $userid),
            fn($s) => $s['verb']['id'] === 'https://w3id.org/xapi/adl/verbs/satisfied'
        ));
        $objects = array_map(fn($s) => $s['object']['definition']['type'], $satisfied);
        sort($objects);
        $this->assertSame([
            'https://w3id.org/xapi/cmi5/activitytype/block',
            'https://w3id.org/xapi/cmi5/activitytype/course',
        ], $objects);
    }

    /**
     * Platform statements of a learner in the activity.
     *
     * @param \cm_info $cm Activity.
     * @param int $userid Learner.
     * @return array[]
     */
    private function lms_statements(\cm_info $cm, int $userid): array {
        global $DB;
        $bodies = $DB->get_fieldset_select(
            'local_eledia_lrs_statement',
            'body',
            'userid = :userid AND cmid = :cmid AND origin = :origin',
            ['userid' => $userid, 'cmid' => $cm->id, 'origin' => 'lms']
        );
        return array_map(fn($body) => json_decode($body, true), $bodies);
    }

    /**
     * NotApplicable counts once the learner launched that unit in Normal mode (q202).
     */
    public function test_not_applicable(): void {
        ['course' => $course, 'cm' => $cm, 'student' => $student] = $this->placed([
            ['id' => 'https://example.com/au/1', 'moveOn' => 'NotApplicable'],
            ['id' => 'https://example.com/au/2', 'moveOn' => 'Completed'],
        ]);
        $userid = (int) $student->id;

        $this->session($cm, $userid, 'https://example.com/au/2', ['completed' => null]);
        $this->assertFalse(results::get($userid, (int) $cm->id, rules::GRADE_HIGHEST)->satisfied);

        // A Browse launch (teacher) does not count for the teacher either.
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'teacher');
        cmi5_launcher::start($cm, (int) $teacher->id, course_structure::hash('https://example.com/au/1'));
        $this->assertFalse(results::get((int) $teacher->id, (int) $cm->id, rules::GRADE_HIGHEST)->satisfied);

        cmi5_launcher::start($cm, $userid, course_structure::hash('https://example.com/au/1'));
        $this->assertTrue(results::get($userid, (int) $cm->id, rules::GRADE_HIGHEST)->satisfied);
    }

    /**
     * The grade is the average of the units' scores, each by the grade rule (q200, FR-M09-15).
     */
    public function test_grade_average(): void {
        ['cm' => $cm, 'student' => $student] = $this->placed([
            ['id' => 'https://example.com/au/1', 'moveOn' => 'Passed', 'masteryScore' => '0.5'],
            ['id' => 'https://example.com/au/2', 'moveOn' => 'Passed', 'masteryScore' => '0.5'],
            ['id' => 'https://example.com/au/3', 'moveOn' => 'NotApplicable'],
        ]);
        $userid = (int) $student->id;

        $this->session($cm, $userid, 'https://example.com/au/1', ['passed' => 0.8]);
        $this->session($cm, $userid, 'https://example.com/au/2', ['passed' => 0.6]);

        $evaluation = results::get($userid, (int) $cm->id, rules::GRADE_HIGHEST);
        $this->assertEqualsWithDelta(70.0, $evaluation->score, 0.001);
        $grades = grade_get_grades($cm->course, 'mod', 'nextpool', $cm->instance, $userid);
        $this->assertEqualsWithDelta(70.0, (float) $grades->items[0]->grades[$userid]->grade, 0.001);
    }

    /**
     * Placing and updating set the cmi5 rule; switching back to TinCan restores the default (q201, q211; test267).
     */
    public function test_rule_follows_format(): void {
        global $DB;
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course(['enablecompletion' => 1]);
        $item = $this->generator->create_xapi_item();
        $placement = $this->generator->place($item, $course);
        $cm = get_fast_modinfo($course)->get_cm((int) $placement->cmid);
        $status = fn() => $DB->get_field('nextpool', 'completionstatus', ['id' => $cm->instance]);
        $this->assertSame(rules::COMPLETION_COMPLETEDORPASSED, $status());

        $version = $this->generator->publish_xapi_version((int) $item->id, [
            'tincan.xml' => null,
            'cmi5.xml' => $this->generator->create_cmi5_manifest(),
        ]);
        \local_nextpool\local\placement_manager::apply((int) $placement->id, (int) $version->id);
        $this->assertSame(rules::COMPLETION_CMI5, $status());

        $back = $this->generator->publish_xapi_version((int) $item->id);
        \local_nextpool\local\placement_manager::apply((int) $placement->id, (int) $back->id);
        $this->assertSame(rules::COMPLETION_COMPLETEDORPASSED, $status());
    }

    /**
     * A new version with an added unit keeps a reached completion; others must meet the new structure (q211, M09.AC10).
     */
    public function test_new_version_keeps_completion(): void {
        ['course' => $course, 'item' => $item, 'cm' => $cm, 'student' => $student] = $this->placed([
            ['id' => 'https://example.com/au/1', 'moveOn' => 'Completed'],
        ]);
        $other = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $this->session($cm, (int) $student->id, 'https://example.com/au/1', ['completed' => null]);
        $this->assertSame(COMPLETION_COMPLETE, $this->completion($cm, (int) $student->id));

        $this->setAdminUser();
        $manifest = $this->generator->create_cmi5_manifest([
            ['id' => 'https://example.com/au/1', 'moveOn' => 'Completed'],
            ['id' => 'https://example.com/au/2', 'moveOn' => 'Completed'],
        ]);
        $version = $this->generator->publish_xapi_version((int) $item->id, ['tincan.xml' => null, 'cmi5.xml' => $manifest]);
        $placement = \local_nextpool\local\placement_manager::get_by_cmid((int) $cm->id);
        \local_nextpool\local\placement_manager::apply((int) $placement->id, (int) $version->id);
        $cm = get_fast_modinfo($course)->get_cm((int) $cm->id);

        $this->assertSame(COMPLETION_COMPLETE, $this->completion($cm, (int) $student->id));
        $this->session($cm, (int) $other->id, 'https://example.com/au/1', ['completed' => null]);
        $this->assertSame(COMPLETION_INCOMPLETE, $this->completion($cm, (int) $other->id));
    }

    /**
     * The rules summary names the units and their rules (M09.AC09).
     */
    public function test_rules_summary(): void {
        $structure = course_structure::parse($this->generator->create_cmi5_manifest([
            ['id' => 'https://example.com/au/1', 'moveOn' => 'CompletedAndPassed'],
            ['id' => 'https://example.com/au/2', 'moveOn' => 'CompletedAndPassed'],
            ['id' => 'https://example.com/au/3', 'moveOn' => 'Completed'],
        ]), ['index.html' => true]);

        $summary = course_structure::rules_summary($structure);

        $this->assertStringContainsString('3', $summary);
        $this->assertStringContainsString('2 × ' . get_string('cmi5moveon_completedandpassed', 'mod_nextpool'), $summary);
        $this->assertStringContainsString('1 × ' . get_string('cmi5moveon_completed', 'mod_nextpool'), $summary);
    }
}
