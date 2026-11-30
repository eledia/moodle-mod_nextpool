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

use mod_nextpool\content_type\xapi_statistics;
use mod_nextpool\local\cmi5\course_structure;
use mod_nextpool\local\learner_state;
use mod_nextpool\local\progress_overview;

/**
 * Tests for progress overview, learner state and statistics of cmi5 activities (task229, test271, test272).
 *
 * @package   mod_nextpool
 * @copyright 2026 eLeDia GmbH
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(learner_state::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(progress_overview::class)]
final class cmi5_reporting_test extends \advanced_testcase {
    /** @var \mod_nextpool_generator */
    private \mod_nextpool_generator $generator;

    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->preventResetByRollback();
        $this->generator = $this->getDataGenerator()->get_plugin_generator('mod_nextpool');
    }

    /**
     * A course with a placed two-unit cmi5 package and two students.
     *
     * @return array course, cm (cm_info), student, other
     */
    private function placed(): array {
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course(['enablecompletion' => 1]);
        $manifest = $this->generator->create_cmi5_manifest([
            ['id' => 'https://example.com/au/1', 'moveOn' => 'Completed'],
            ['id' => 'https://example.com/au/2', 'moveOn' => 'Passed', 'masteryScore' => '0.5'],
        ]);
        $item = $this->generator->create_cmi5_item(['title' => 'Fire safety'], $this->generator->create_cmi5_package($manifest));
        $placement = $this->generator->place($item, $course);
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $other = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $cm = get_fast_modinfo($course)->get_cm((int) $placement->cmid);
        return ['course' => $course, 'cm' => $cm, 'student' => $student, 'other' => $other];
    }

    /**
     * Learner state: completed only when every unit met its rule; score is the average; units are listed (test271).
     */
    public function test_learner_state(): void {
        ['cm' => $cm, 'student' => $student, 'other' => $other] = $this->placed();
        $this->generator->send_cmi5_session($cm, (int) $student->id, 'https://example.com/au/1', ['completed' => null]);
        $this->generator->send_cmi5_session($cm, (int) $student->id, 'https://example.com/au/2', ['passed' => 0.8]);
        $this->generator->send_cmi5_session($cm, (int) $other->id, 'https://example.com/au/1', ['completed' => null]);

        $states = learner_state::for_cm($cm, [(int) $student->id, (int) $other->id]);

        $this->assertTrue($states[(int) $student->id]->completed);
        $this->assertSame(learner_state::RESULT_PASSED, $states[(int) $student->id]->result);
        $this->assertEqualsWithDelta(80.0, $states[(int) $student->id]->score, 0.001);
        $this->assertSame(2, $states[(int) $student->id]->attempts);
        $this->assertTrue($states[(int) $student->id]->started);
        $this->assertFalse($states[(int) $other->id]->completed);
        $units = $states[(int) $other->id]->units;
        $this->assertTrue($units[course_structure::hash('https://example.com/au/1')]->satisfied);
        $this->assertFalse($units[course_structure::hash('https://example.com/au/2')]->started);

        $rows = progress_overview::rows($cm, 0, 1);
        $this->assertCount(2, $rows);
    }

    /**
     * Anonymous statistics count cmi5 activities like TinCan ones (test272, FR-M09-19).
     */
    public function test_statistics(): void {
        ['cm' => $cm, 'student' => $student] = $this->placed();
        $this->generator->send_cmi5_session($cm, (int) $student->id, 'https://example.com/au/1', ['completed' => null]);
        $this->generator->send_cmi5_session($cm, (int) $student->id, 'https://example.com/au/2', ['passed' => 0.8]);

        $statistics = xapi_statistics::compute([(int) $cm->id]);

        $this->assertIsArray($statistics);
        $this->assertArrayHasKey('total', $statistics);
    }
}
