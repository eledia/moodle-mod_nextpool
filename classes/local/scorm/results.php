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

namespace mod_nextpool\local\scorm;

/**
 * Result rules for SCORM attempts (q41, PO 2026-11-09).
 *
 * - The activity grades the last terminated attempt (default) or the best attempt (scormgrademethod).
 * - Retries are unlimited; every deliberate new start is a new attempt.
 * - Grade = score.scaled x maximum grade of the activity; negative scaled scores count as 0.
 * - A reached completion stays: one terminated attempt with completionStatus "completed" is enough.
 *
 * Only terminated attempts count, never the CMI of the last SCO or an attempt in progress.
 *
 * @package mod_nextpool
 * @copyright 2026 eLeDia GmbH
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class results {
    /** @var string Grade from the last terminated attempt (default). */
    public const GRADE_LATEST = 'latest';
    /** @var string Grade from the attempt with the highest score. */
    public const GRADE_BEST = 'best';

    /**
     * Options for the grading rule of SCORM activities.
     * @return array<string,string> Rule => label.
     */
    public static function get_grade_menu(): array {
        return [
            self::GRADE_LATEST => get_string('scormgrademethod_latest', 'mod_nextpool'),
            self::GRADE_BEST => get_string('scormgrademethod_best', 'mod_nextpool'),
        ];
    }

    /**
     * Bring a stored or submitted rule into a known value; unknown values fall back to the default.
     * @param mixed $method Submitted rule.
     * @return string GRADE_LATEST or GRADE_BEST.
     */
    public static function normalise_method($method): string {
        return $method === self::GRADE_BEST ? self::GRADE_BEST : self::GRADE_LATEST;
    }

    /**
     * Root results of all terminated attempts of a learner, newest first.
     * @param int $instance Activity id.
     * @param int $userid Learner id.
     * @return object[] Results with completionStatus, successStatus, score.
     */
    private static function terminated(int $instance, int $userid): array {
        global $DB;
        $results = [];
        $records = $DB->get_recordset('nextpool_scorm_attempt', ['nextpoolid' => $instance,
            'userid' => $userid], 'attemptno DESC', 'id, attemptno, checkpoint');
        try {
            foreach ($records as $record) {
                $state = json_decode($record->checkpoint);
                if (($state->status ?? '') === 'terminated' && empty($state->transition)) {
                    $results[] = $state->result ?? (object) ['completionStatus' => 'unknown',
                        'successStatus' => 'unknown', 'score' => null];
                }
            }
        } finally {
            $records->close();
        }
        return $results;
    }

    /**
     * Get the last terminated package result, never the last SCO's CMI.
     * @param int $instance Activity id.
     * @param int $userid Learner id.
     * @return object|null
     */
    public static function latest(int $instance, int $userid): ?object {
        return self::terminated($instance, $userid)[0] ?? null;
    }

    /**
     * The result that counts for the grade under the rule of the activity.
     *
     * Last: the last terminated attempt, even without a score (then there is no grade).
     * Best: the terminated attempt with the highest score; attempts without a score do not
     * count; on a tie the later attempt wins.
     *
     * @param int $instance Activity id.
     * @param int $userid Learner id.
     * @param string $method GRADE_LATEST or GRADE_BEST.
     * @return object|null Null without terminated attempts.
     */
    public static function select(int $instance, int $userid, string $method): ?object {
        $results = self::terminated($instance, $userid);
        if (!$results) {
            return null;
        }
        if (self::normalise_method($method) === self::GRADE_LATEST) {
            return $results[0];
        }
        $best = null;
        foreach ($results as $result) {
            if (!is_numeric($result->score ?? null)) {
                continue;
            }
            if ($best === null || (float) $result->score > (float) $best->score) {
                $best = $result;
            }
        }
        return $best ?? $results[0];
    }

    /**
     * Whether a learner completed the package in any terminated attempt (a reached completion stays).
     * @param int $instance Activity id.
     * @param int $userid Learner id.
     * @return bool
     */
    public static function completed(int $instance, int $userid): bool {
        foreach (self::terminated($instance, $userid) as $result) {
            if (($result->completionStatus ?? '') === 'completed') {
                return true;
            }
        }
        return false;
    }

    /**
     * Grade from a scaled score: score.scaled x maximum grade, negative scores count as 0.
     * @param mixed $score Scaled score (-1 to 1) or null.
     * @param int $maxgrade Maximum grade of the activity.
     * @return float|null Null without a score.
     */
    public static function grade_from_score($score, int $maxgrade): ?float {
        if (!is_numeric($score)) {
            return null;
        }
        return min(1.0, max(0.0, (float) $score)) * $maxgrade;
    }

    /**
     * Reconcile from durable checkpoints. Safe to repeat after gradebook failures.
     * @param int $instance Activity id.
     * @param int $userid Learner id.
     * @return void
     */
    public static function sync(int $instance, int $userid): void {
        global $DB, $CFG;
        require_once($CFG->dirroot . '/mod/nextpool/lib.php');
        require_once($CFG->libdir . '/completionlib.php');
        $lock = guard::lock($instance);
        try {
            $module = $DB->get_record('nextpool', ['id' => $instance]);
            if (!$module || $module->playertype !== 'scorm2004') {
                return;
            }
            $result = self::select($instance, $userid, (string) ($module->scormgrademethod ?? self::GRADE_LATEST));
            if (!$result) {
                return;
            }
            if ((int) $module->grade > 0) {
                $grade = (object) ['userid' => $userid,
                    'rawgrade' => self::grade_from_score($result->score ?? null, (int) $module->grade)];
                if (nextpool_grade_item_update($module, $grade) !== GRADE_UPDATE_OK) {
                    throw new \moodle_exception('scormerror', 'mod_nextpool', '', 'results');
                }
            }
            $course = get_course($module->course);
            $cm = get_fast_modinfo($course, $userid)->get_instances_of('nextpool')[$instance] ?? null;
            if (!$cm) {
                return;
            }
            $completion = new \completion_info($course);
            // The method is_enabled() returns the database value as a string; a strict comparison never matched (bug87).
            if ((int) $completion->is_enabled($cm) === COMPLETION_TRACKING_AUTOMATIC) {
                $completion->update_state($cm, COMPLETION_UNKNOWN, $userid);
            }
        } finally {
            $lock->release();
        }
    }
}
