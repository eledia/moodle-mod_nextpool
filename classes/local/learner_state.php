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

namespace mod_nextpool\local;

use local_eledia_lrs\api;

/**
 * State of learners in an activity, the same for progress overview, learning hints and item statistics.
 *
 * One classification per person and activity (plan 21 pall-a, FR-ALL-02): started, first and latest learning step,
 * completed, result and score come from the launch statements by the rules of completion and grade (M03,
 * results::evaluate(), pall-b, FR-M07-09); progress, attempts, learning time, version and last access come from the
 * aggregate of the LRS. Read in batches through the LRS API only (pall-d). Only activities with the xAPI player
 * have learning data (pall-f).
 *
 * @package   mod_nextpool
 * @copyright 2026 eLeDia GmbH
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class learner_state {
    /** @var string Result: passed at least once (q121). */
    public const RESULT_PASSED = 'passed';
    /** @var string Result: failed and never passed. */
    public const RESULT_FAILED = 'failed';
    /** @var string Result: neither passed nor failed. */
    public const RESULT_NONE = 'none';

    /** @var string Capability that makes a person a learner whose data the LRS records (D8, pall-c). */
    public const CAPABILITY = 'local/eledia_lrs:recorded';

    /** @var int Users per batch query, to stay below the parameter limits of the databases. */
    private const CHUNK = 1000;

    /**
     * Whether the activity has learning data in the LRS (xAPI player, not SCORM 2004; pall-f).
     *
     * @param \cm_info $cm Course module of a Nextpool activity.
     * @return bool
     */
    public static function applies(\cm_info $cm): bool {
        global $DB;
        $playertype = $DB->get_field('nextpool', 'playertype', ['id' => $cm->instance]);
        return $playertype !== false && $playertype !== 'scorm2004';
    }

    /**
     * Learners of an activity: active enrolment with the capability local/eledia_lrs:recorded in the module context,
     * without doanything (pall-c, FR-ALL-03, q105). Whoever objected by a role override (D8) is not a learner.
     *
     * @param \cm_info $cm Course module.
     * @param int $groupid Only members of this group; 0 for all.
     * @return int[] User ids, ascending.
     */
    public static function learners(\cm_info $cm, int $groupid = 0): array {
        global $DB;
        [$sql, $params] = get_enrolled_sql($cm->context, self::CAPABILITY, $groupid, true);
        $userids = $DB->get_fieldset_sql("SELECT u.id FROM {user} u WHERE u.id IN ($sql) ORDER BY u.id ASC", $params);
        return array_map('intval', $userids);
    }

    /**
     * State of the given users in an activity.
     *
     * Does not check who is a learner: pass the result of learners() or another set chosen by the caller.
     *
     * @param \cm_info $cm Course module of a Nextpool activity.
     * @param int[] $userids User ids.
     * @return array<int, \stdClass> Keyed by user id (ascending), one entry for each given user; empty for an activity
     *     without learning data (applies() false). Each entry has:
     *     userid (int), started (bool: any launch statement), firstlaunch and laststep (unix time of the first and the
     *     latest launch statement, null if not started), completed (bool), result (RESULT_* constant),
     *     failedattempts (int, see results::evaluate()), score (0-100 by the grade rule of the activity, null
     *     without score), progress (0-100, null if unknown), attempts (int), duration (seconds), versionnr (int,
     *     null if unknown), lastaccess (unix time, null if unknown) and units (cmi5: evaluated units by hash, see
     *     cmi5\satisfaction::evaluate(); null for TinCan).
     */
    public static function for_cm(\cm_info $cm, array $userids): array {
        global $DB;
        $nextpool = $DB->get_record('nextpool', ['id' => $cm->instance], 'id, playertype, grademethod', MUST_EXIST);
        if ($nextpool->playertype === 'scorm2004') {
            return [];
        }
        $userids = array_values(array_unique(array_map('intval', $userids)));
        sort($userids);
        $cmid = (int) $cm->id;
        // A cmi5 package: completed means every unit met its rule, the score is the average of the units (M09, task229).
        $structure = cmi5\satisfaction::get_structure($cmid);
        $states = [];
        foreach (array_chunk($userids, self::CHUNK) as $chunk) {
            $results = api::get_launch_results_for_cm($cmid, $chunk, results::RESULT_VERBS);
            $activity = api::get_launch_activity($cmid, $chunk);
            $progress = api::get_progress_for_cm($cmid, $chunk);
            foreach ($chunk as $userid) {
                $evaluation = $structure === null
                    ? results::evaluate($results[$userid] ?? [], (string) $nextpool->grademethod)
                    : cmi5\satisfaction::evaluate(
                        $userid,
                        $cmid,
                        (string) $nextpool->grademethod,
                        $structure,
                        $results[$userid] ?? []
                    );
                $steps = $activity[$userid] ?? null;
                $aggregate = $progress[$userid] ?? null;
                $result = self::RESULT_NONE;
                if ($evaluation->passed) {
                    $result = self::RESULT_PASSED;
                } else if ($evaluation->failed) {
                    $result = self::RESULT_FAILED;
                }
                $states[$userid] = (object) [
                    'userid' => $userid,
                    'started' => $steps !== null,
                    'firstlaunch' => $steps?->first,
                    'laststep' => $steps?->last,
                    'completed' => $evaluation->completed,
                    'result' => $result,
                    'failedattempts' => $evaluation->failedattempts,
                    'score' => $evaluation->score,
                    'progress' => $aggregate?->progress,
                    'attempts' => $aggregate ? $aggregate->attempts : 0,
                    'duration' => $aggregate ? $aggregate->duration : 0,
                    'versionnr' => $aggregate?->versionnr,
                    'lastaccess' => $aggregate?->lastaccess,
                    // The cmi5 units by hash (started, completed, passed, failed, score, satisfied); null for TinCan.
                    'units' => $evaluation->units ?? null,
                ];
            }
        }
        return $states;
    }
}
