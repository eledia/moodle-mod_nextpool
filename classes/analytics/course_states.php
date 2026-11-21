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

use mod_nextpool\local\learner_state;

/**
 * States of the learners in the Nextpool activities of a course, for the learning hints (L07, plan 21 §3.2).
 *
 * Reads every activity with learning data (xAPI player, pall-f) of the course through learner_state, once per
 * course and analysis run, and answers which activities of a learner are affected by a kind of hint. Only
 * learners count (pall-c, p108-e): active enrolment and local/eledia_lrs:recorded in the activity, so trial
 * launches of trainers and objections by a role override never give a hint. Only activities the learner can see
 * count. The rules use the current classification and the end of the analysed range as reference time.
 *
 * @package   mod_nextpool
 * @copyright 2026 eLeDia GmbH
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class course_states {
    /** @var string Kind of hint: started, not completed, no learning step for a week (FR-L07-04, q101). */
    public const STALLED = 'stalled';
    /** @var string Kind of hint: failed and never passed (FR-L07-05, q121). */
    public const NOT_PASSED = 'notpassed';
    /** @var int Seconds without a learning step after which started content counts as stalled (q101: 7 days). */
    public const STALL_PERIOD = WEEKSECS;

    /** @var int Course whose states are held, 0 for none. */
    private static int $courseid = 0;
    /** @var array<string, bool> Consumers that read the held states since they were loaded. */
    private static array $consumers = [];
    /** @var array<int, \stdClass[]> States of the learners per activity: cmid => userid => state, in course order. */
    private static array $states = [];
    /** @var array<int, array<int, bool>> Activities each learner can see: userid => cmid => true. */
    private static array $visible = [];

    /**
     * Prepare the states of a course for one consumer (an indicator) at the start of its calculation.
     *
     * The states are loaded once per course and analysis run: they are reloaded when another course comes, or when
     * the same consumer asks again for the same course (a new run).
     *
     * @param int $courseid Course id.
     * @param string $consumer Name of the consumer, usually its class.
     */
    public static function prepare(int $courseid, string $consumer): void {
        if (self::$courseid !== $courseid || isset(self::$consumers[$consumer])) {
            self::reset();
            self::$courseid = $courseid;
            self::$states = self::load($courseid, null);
        }
        self::$consumers[$consumer] = true;
    }

    /**
     * Forget the held states.
     */
    public static function reset(): void {
        self::$courseid = 0;
        self::$consumers = [];
        self::$states = [];
        self::$visible = [];
    }

    /**
     * Whether the course has a Nextpool activity with learning data (xAPI player).
     *
     * @param int $courseid Course id.
     * @return bool
     */
    public static function has_content(int $courseid): bool {
        global $DB;
        return $DB->record_exists_select(
            'nextpool',
            'course = :course AND playertype <> :scorm',
            ['course' => $courseid, 'scorm' => 'scorm2004']
        );
    }

    /**
     * Activities of a learner in a course that cause a kind of hint at a point in time.
     *
     * Uses the states prepared for this course; otherwise reads the states of this one learner.
     *
     * @param int $courseid Course id.
     * @param int $userid Learner.
     * @param string $kind STALLED or NOT_PASSED.
     * @param int $timeend End of the analysed range (unix time); learning steps after it do not count for STALLED.
     * @return array<int, \stdClass> States of the affected activities, keyed by course module id, in course order.
     */
    public static function affected(int $courseid, int $userid, string $kind, int $timeend): array {
        if (self::$courseid === $courseid) {
            $states = self::$states;
            self::$visible[$userid] ??= self::visible_cmids($courseid, $userid);
            $visible = self::$visible[$userid];
        } else {
            $states = self::load($courseid, $userid);
            $visible = self::visible_cmids($courseid, $userid);
        }
        $affected = [];
        foreach ($states as $cmid => $learners) {
            $state = $learners[$userid] ?? null;
            if ($state && isset($visible[$cmid]) && self::matches($state, $kind, $timeend)) {
                $affected[$cmid] = $state;
            }
        }
        return $affected;
    }

    /**
     * Whether a state causes a kind of hint.
     *
     * @param \stdClass $state State from learner_state::for_cm().
     * @param string $kind STALLED or NOT_PASSED.
     * @param int $timeend Reference time.
     * @return bool
     */
    public static function matches(\stdClass $state, string $kind, int $timeend): bool {
        if ($kind === self::STALLED) {
            // A learning step is any launch statement (p108-c); its timestamp counts, not its arrival.
            return $state->started && !$state->completed && $state->result !== learner_state::RESULT_PASSED
                && $state->laststep !== null && $state->laststep <= $timeend - self::STALL_PERIOD;
        }
        if ($kind === self::NOT_PASSED) {
            return $state->result === learner_state::RESULT_FAILED;
        }
        throw new \coding_exception('Unknown kind of learning hint: ' . $kind);
    }

    /**
     * States of the learners in the activities with learning data of a course.
     *
     * @param int $courseid Course id.
     * @param int|null $userid Only this person (if a learner of the activity); null for all learners.
     * @return array<int, \stdClass[]> cmid => userid => state, in course order.
     */
    private static function load(int $courseid, ?int $userid): array {
        global $DB;
        $playertypes = $DB->get_records_menu('nextpool', ['course' => $courseid], '', 'id, playertype');
        $states = [];
        // Course order, as the learner sees the activities.
        foreach (get_fast_modinfo($courseid)->get_cms() as $cm) {
            $playertype = $playertypes[$cm->instance] ?? 'scorm2004';
            if ($cm->modname !== 'nextpool' || $playertype === 'scorm2004' || $cm->deletioninprogress) {
                continue;
            }
            if ($userid === null) {
                $learners = learner_state::learners($cm);
            } else {
                $learners = self::is_learner($cm, $userid) ? [$userid] : [];
            }
            if ($learners) {
                $states[(int) $cm->id] = learner_state::for_cm($cm, $learners);
            }
        }
        return $states;
    }

    /**
     * Whether a person is a learner of an activity, by the same rule as learner_state::learners().
     *
     * @param \cm_info $cm Course module.
     * @param int $userid User id.
     * @return bool
     */
    private static function is_learner(\cm_info $cm, int $userid): bool {
        return is_enrolled($cm->context, $userid, '', true)
            && has_capability(learner_state::CAPABILITY, $cm->context, $userid, false);
    }

    /**
     * Course modules the learner can see.
     *
     * @param int $courseid Course id.
     * @param int $userid User id.
     * @return array<int, bool> cmid => true.
     */
    private static function visible_cmids(int $courseid, int $userid): array {
        $visible = [];
        foreach (get_fast_modinfo($courseid, $userid)->get_instances_of('nextpool') as $cm) {
            if ($cm->uservisible) {
                $visible[(int) $cm->id] = true;
            }
        }
        return $visible;
    }
}
