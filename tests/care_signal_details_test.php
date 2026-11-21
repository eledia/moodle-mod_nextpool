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

use mod_nextpool\analytics\course_states;
use mod_nextpool\analytics\target\content_not_passed;
use mod_nextpool\analytics\target\content_stalled;
use mod_nextpool\local\launcher;

/**
 * The callback for LernHive Care's hook collect_signal_details (L07, task128; Care dev doc §7a).
 *
 * Care is optional and usually missing in this test environment: the callback is called with a stand-in that has
 * the methods of the Care hook; with Care installed, the real hook goes through the core hook manager as well.
 * Covers test121 (activity of the hint, L07.AC02 on the Nextpool side) and the operation without Care.
 *
 * @package   mod_nextpool
 * @copyright 2026 eLeDia GmbH
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(hook_callbacks::class)]
final class care_signal_details_test extends \advanced_testcase {
    /** @var string Care hook class, referred to by name only. */
    private const HOOK = 'local_lernhive_care\\hook\\collect_signal_details';

    /** @var \mod_nextpool_generator */
    private \mod_nextpool_generator $generator;

    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->preventResetByRollback();
        $this->setAdminUser();
        course_states::reset();
        $this->generator = $this->getDataGenerator()->get_plugin_generator('mod_nextpool');
    }

    /**
     * Stand-in with the methods of \local_lernhive_care\hook\collect_signal_details that the callback uses.
     *
     * @param string $targetclass Target class.
     * @param int $courseid Course, 0 for a kind query.
     * @param int $userid Learner, 0 for a kind query.
     * @param int $timeend End of the analysed range.
     * @return object
     */
    private function hook(string $targetclass, int $courseid = 0, int $userid = 0, int $timeend = 0): object {
        return new class ($targetclass, $courseid, $userid, $timeend) {
            /** @var bool Marked as learning content. */
            public bool $learningcontent = false;
            /** @var int[] Added course module ids. */
            public array $cmids = [];
            /** @var bool Opt-in result query. */
            public bool $wantresults = false;
            /** @var array Latest results by course module id. */
            public array $results = [];

            /**
             * Whether the trainer requested latest attempts.
             * @return bool
             */
            public function wants_results(): bool {
                return $this->wantresults;
            }

            /**
             * The caller is the current viewer.
             * @return int
             */
            public function get_viewerid(): int {
                return (int) $GLOBALS['USER']->id;
            }

            /**
             * Store a structured result for assertions.
             * @param int $cmid Activity id.
             * @param int $start Attempt start time.
             * @param string $result Attempt result.
             * @param float|null $score Optional percentage.
             * @param int $attempt Attempt number.
             */
            public function add_result(int $cmid, int $start, string $result, ?float $score, int $attempt): void {
                $this->results[$cmid] = compact('start', 'result', 'score', 'attempt');
            }


            /**
             * Constructor.
             *
             * @param string $targetclass
             * @param int $courseid
             * @param int $userid
             * @param int $timeend
             */
            public function __construct(
                /** @var string Target class. */
                private string $targetclass,
                /** @var int Course. */
                private int $courseid,
                /** @var int Learner. */
                private int $userid,
                /** @var int End of the range. */
                private int $timeend,
            ) {
                $this->targetclass = ltrim($targetclass, '\\');
            }

            /**
             * Whether the signal belongs to the class.
             *
             * @param string $targetclass
             * @return bool
             */
            public function is_target(string $targetclass): bool {
                return ltrim($targetclass, '\\') === $this->targetclass;
            }

            /**
             * Signal query or kind query.
             *
             * @return bool
             */
            public function wants_activities(): bool {
                return $this->courseid > 0;
            }

            /**
             * Course.
             *
             * @return int
             */
            public function get_courseid(): int {
                return $this->courseid;
            }

            /**
             * Learner.
             *
             * @return int
             */
            public function get_userid(): int {
                return $this->userid;
            }

            /**
             * End of the range.
             *
             * @return int
             */
            public function get_timeend(): int {
                return $this->timeend;
            }

            /**
             * Mark as learning content.
             */
            public function mark_learning_content(): void {
                $this->learningcontent = true;
            }

            /**
             * Add an activity; throws on a kind query like Care.
             *
             * @param int $cmid Activity id.
             */
            public function add_activity(int $cmid): void {
                if (!$this->wants_activities() || $cmid <= 0) {
                    throw new \coding_exception('invalid');
                }
                $this->cmids[$cmid] ??= $cmid;
            }
        };
    }

    /**
     * A course with three xAPI activities: stalled, failed and hidden-stalled for one learner.
     *
     * @param array $courseattrs Additional course settings.
     * @return array course, learner, cms (stalled, failed, hidden, untouched)
     */
    private function scenario(array $courseattrs = []): array {
        $course = $this->getDataGenerator()->create_course($courseattrs + [
            'startdate' => time() - 30 * DAYSECS, 'enablecompletion' => 1,
        ]);
        $cms = [];
        foreach (['stalled', 'failed', 'hidden', 'untouched'] as $name) {
            $placement = $this->generator->place($this->generator->create_xapi_item(), $course);
            $cms[$name] = get_fast_modinfo($course->id)->get_cm((int) $placement->cmid);
        }
        $learner = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $at = fn(int $time) => gmdate('Y-m-d\TH:i:s\Z', $time);
        $url = launcher::start($cms['stalled'], (int) $learner->id)->url;
        $this->generator->send_launch_statement($url, 'launched', [], $at(time() - 10 * DAYSECS));
        $url = launcher::start($cms['failed'], (int) $learner->id)->url;
        $this->generator->send_launch_statement($url, 'failed', [], $at(time() - 2 * DAYSECS));
        $url = launcher::start($cms['hidden'], (int) $learner->id)->url;
        $this->generator->send_launch_statement($url, 'failed', [], $at(time() - 10 * DAYSECS));
        set_coursemodule_visible($cms['hidden']->id, 0);
        return ['course' => $course, 'learner' => $learner, 'cms' => $cms];
    }

    /**
     * The latest attempt is provided only to a permitted progress-report viewer, never on ordinary queries.
     */
    public function test_results_use_the_latest_attempt_and_report_permission(): void {
        ['course' => $course, 'learner' => $learner, 'cms' => $cms] = $this->scenario();
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $url = launcher::start($cms['failed'], (int) $learner->id)->url;
        $this->generator->send_launch_statement($url, 'launched', [], gmdate('Y-m-d\TH:i:s\Z', time() - HOURSECS));
        $this->generator->send_launch_statement(
            $url,
            'failed',
            ['score' => ['scaled' => 0.4]],
            gmdate('Y-m-d\TH:i:s\Z', time() - 30)
        );
        course_states::reset();
        $this->setUser($teacher);
        $hook = $this->hook(content_not_passed::class, (int) $course->id, (int) $learner->id, time());
        $hook->wantresults = true;
        hook_callbacks::care_signal_details($hook);
        $this->assertCount(1, $hook->results);
        $this->assertSame('failed', $hook->results[$cms['failed']->id]['result']);
        $this->assertSame(2, $hook->results[$cms['failed']->id]['attempt']);
        $this->assertEquals(40, $hook->results[$cms['failed']->id]['score']);
        $ordinary = $this->hook(content_not_passed::class, (int) $course->id, (int) $learner->id, time());
        hook_callbacks::care_signal_details($ordinary);
        $this->assertSame([], $ordinary->results);
        $this->setUser($learner);
        $denied = $this->hook(content_not_passed::class, (int) $course->id, (int) $learner->id, time());
        $denied->wantresults = true;
        hook_callbacks::care_signal_details($denied);
        $this->assertSame([], $denied->results);
    }

    /**
     * Activity separate groups also apply to results delivered into Care.
     */
    public function test_results_respect_activity_separate_groups(): void {
        ['course' => $course, 'learner' => $learner] = $this->scenario(['groupmode' => SEPARATEGROUPS, 'groupmodeforce' => 1]);
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $a = $this->getDataGenerator()->create_group(['courseid' => $course->id]);
        $b = $this->getDataGenerator()->create_group(['courseid' => $course->id]);
        $this->getDataGenerator()->create_group_member(['groupid' => $a->id, 'userid' => $teacher->id]);
        $this->getDataGenerator()->create_group_member(['groupid' => $b->id, 'userid' => $learner->id]);
        $role = $GLOBALS['DB']->get_record('role', ['shortname' => 'editingteacher'], '*', MUST_EXIST);
        assign_capability(
            'moodle/site:accessallgroups',
            CAP_PROHIBIT,
            (int) $role->id,
            \core\context\course::instance((int) $course->id)->id
        );
        $this->setUser($teacher);
        $hook = $this->hook(content_not_passed::class, (int) $course->id, (int) $learner->id, time());
        $hook->wantresults = true;
        hook_callbacks::care_signal_details($hook);
        $this->assertSame([], $hook->results);
        $this->assertDebuggingNotCalled();
    }

    /**
     * The actual Care result-query ABI reaches this provider when both prepared plugins are installed.
     */
    public function test_real_result_hook_when_care_is_installed(): void {
        $class = '\\' . self::HOOK;
        if (!class_exists($class) || !method_exists($class, 'for_results')) {
            $this->markTestSkipped('The Care result-query extension is not installed.');
        }
        ['course' => $course, 'learner' => $learner, 'cms' => $cms] = $this->scenario();
        $hook = $class::for_results(content_not_passed::class, (int) $course->id, (int) $learner->id, time(), get_admin()->id);
        \core\di::get(\core\hook\manager::class)->dispatch($hook);
        $this->assertSame([(int) $cms['failed']->id], array_keys($hook->get_results()));
        $this->assertSame('failed', $hook->get_results()[(int) $cms['failed']->id]['result']);
        $this->assertDebuggingNotCalled();
    }

    /**
     * The callback is registered by class name; without Care core reports nothing and never loads the class.
     */
    public function test_registered_without_dependency(): void {
        $callbacks = [];
        include(__DIR__ . '/../db/hooks.php');
        $hooks = array_column($callbacks, 'callback', 'hook');
        $this->assertSame([hook_callbacks::class, 'care_signal_details'], $hooks[self::HOOK]);

        // Core keeps the definition by hook name and does not check that the hook class exists.
        $definitions = \core\di::get(\core\hook\manager::class)->get_callbacks_for_hook(self::HOOK);
        $this->assertContains(hook_callbacks::class . '::care_signal_details', array_column($definitions, 'callback'));
        $this->assertDebuggingNotCalled();
        if (!class_exists('\\' . self::HOOK)) {
            // Nothing above made the autoloader find (or invent) the Care class.
            $this->assertFalse(class_exists('\\' . self::HOOK, false));
        }
    }

    /**
     * Kind query: both Nextpool targets are learning content, other targets are left alone.
     */
    public function test_kind_query(): void {
        foreach ([content_stalled::class, '\\' . content_not_passed::class] as $target) {
            $hook = $this->hook($target);
            hook_callbacks::care_signal_details($hook);
            $this->assertTrue($hook->learningcontent, $target);
            $this->assertSame([], $hook->cmids);
        }
        $hook = $this->hook('\\core_course\\analytics\\target\\no_recent_accesses', 5, 6, time());
        hook_callbacks::care_signal_details($hook);
        $this->assertFalse($hook->learningcontent);
        $this->assertSame([], $hook->cmids);
    }

    /**
     * Signal query: only the visible activities that cause this kind of hint at the end of the range.
     */
    public function test_signal_query(): void {
        ['course' => $course, 'learner' => $learner, 'cms' => $cms] = $this->scenario();

        $stalled = $this->hook(content_stalled::class, (int) $course->id, (int) $learner->id, time());
        hook_callbacks::care_signal_details($stalled);
        $this->assertTrue($stalled->learningcontent);
        // The failed activity is two days old, so not stalled; the hidden one is not visible to the learner.
        $this->assertSame([(int) $cms['stalled']->id], array_values($stalled->cmids));

        $failed = $this->hook(content_not_passed::class, (int) $course->id, (int) $learner->id, 0);
        hook_callbacks::care_signal_details($failed);
        $this->assertSame([(int) $cms['failed']->id], array_values($failed->cmids));

        // A range that ended five days ago: the start ten days ago was not yet a week old.
        $earlier = $this->hook(content_stalled::class, (int) $course->id, (int) $learner->id, time() - 5 * DAYSECS);
        hook_callbacks::care_signal_details($earlier);
        $this->assertSame([], $earlier->cmids);

        // Another person (not a learner of the course) gets nothing.
        $other = $this->getDataGenerator()->create_user();
        $none = $this->hook(content_not_passed::class, (int) $course->id, (int) $other->id, time());
        hook_callbacks::care_signal_details($none);
        $this->assertSame([], $none->cmids);
        $this->assertDebuggingNotCalled();
    }

    /**
     * The callback never throws: an error inside becomes a developer message.
     */
    public function test_does_not_throw(): void {
        $hook = $this->hook(content_stalled::class, 999999, 999999, time());
        hook_callbacks::care_signal_details($hook);
        $this->assertTrue($hook->learningcontent);
        $this->assertSame([], $hook->cmids);
        $this->assertDebuggingCalled();
    }

    /**
     * With Care installed, the real hook reaches the callback through the core hook manager.
     */
    public function test_real_hook_when_care_is_installed(): void {
        if (!class_exists('\\' . self::HOOK)) {
            $this->markTestSkipped('LernHive Care is not installed.');
        }
        ['course' => $course, 'learner' => $learner, 'cms' => $cms] = $this->scenario();
        $class = '\\' . self::HOOK;
        $kind = $class::for_kind(content_stalled::class);
        \core\di::get(\core\hook\manager::class)->dispatch($kind);
        $this->assertTrue($kind->is_learning_content());

        $signal = $class::for_signal(content_stalled::class, (int) $course->id, (int) $learner->id, time(), get_admin()->id);
        \core\di::get(\core\hook\manager::class)->dispatch($signal);
        $this->assertSame([(int) $cms['stalled']->id], $signal->get_cmids());
    }
}
