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
 * Progress of the learners in one activity for teachers (M07, plan 21 §4).
 *
 * Rows are the learners of learner_state (active enrolment, recorded capability, pall-c), in the group mode of the
 * activity (p109-b); values come from learner_state only (pall-a, pall-b). Filtering, sorting and the summary work on
 * the same rows, so the summary counts what the table shows (FR-M07-04). Nothing is written (p109-g).
 *
 * @package   mod_nextpool
 * @copyright 2026 eLeDia GmbH
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class progress_overview {
    /** @var string Capability to see the progress of the learners (ASSUMPTION-M07-1, p109-b). */
    public const CAPABILITY = 'local/eledia_lrs:viewcourse';

    /** @var string Status: no launch statement. */
    public const STATUS_NOTSTARTED = 'notstarted';
    /** @var string Status: launch statements, not completed and not passed. */
    public const STATUS_STARTED = 'started';
    /** @var string Status: completed or passed (p109-a). */
    public const STATUS_COMPLETED = 'completed';

    /** @var string Filter: every row. */
    public const FILTER_ALL = 'all';
    /** @var string Filter: result failed (and never passed, q121). */
    public const FILTER_FAILED = 'failed';
    /** @var string[] Filters in the order of the status menu (M07.AC08). */
    public const FILTERS = [
        self::FILTER_ALL,
        self::STATUS_NOTSTARTED,
        self::STATUS_STARTED,
        self::STATUS_COMPLETED,
        self::FILTER_FAILED,
    ];

    /** @var string[] Columns that can be sorted, besides the name fields. */
    public const SORTABLE = ['status', 'progress', 'result', 'score', 'attempts', 'duration', 'version', 'lastaccess'];

    /** @var int Users per query for the names. */
    private const CHUNK = 1000;

    /** @var array<string, int> Order of the status values when sorting. */
    private const STATUS_RANK = [self::STATUS_NOTSTARTED => 0, self::STATUS_STARTED => 1, self::STATUS_COMPLETED => 2];

    /** @var array<string, int> Order of the result values when sorting. */
    private const RESULT_RANK = [learner_state::RESULT_NONE => 0, learner_state::RESULT_FAILED => 1,
        learner_state::RESULT_PASSED => 2];

    /**
     * Whether the person may see the progress of the learners in this activity (FR-M07-01, FR-M07-02).
     *
     * Needs the LRS course capability in the module context and an activity with learning data (xAPI, pall-f).
     * Detail reporting and the additional policy of the LRS play no part (q103).
     *
     * @param \cm_info $cm Course module of a Nextpool activity.
     * @param int|null $userid User, null for the current user.
     * @return bool
     */
    public static function can_view(\cm_info $cm, ?int $userid = null): bool {
        return has_capability(self::CAPABILITY, $cm->context, $userid) && learner_state::applies($cm);
    }

    /**
     * The group whose learners the current user sees (p109-b, FR-M07-04).
     *
     * @param \cm_info $cm Course module.
     * @param bool $update Whether a group chosen in the group menu (parameter group) becomes the active group.
     * @return int|null Group id, 0 for all learners, null if the user sees no learner (separate groups without
     *     group and without moodle/site:accessallgroups).
     */
    public static function visible_group(\cm_info $cm, bool $update = false): ?int {
        $groupid = (int) groups_get_activity_group($cm, $update);
        if (
            $groupid === 0 && (int) groups_get_activity_groupmode($cm) === SEPARATEGROUPS
            && !has_capability('moodle/site:accessallgroups', $cm->context)
        ) {
            return null;
        }
        return $groupid;
    }

    /**
     * Whether a person is a learner the current user may see in this activity (drilldown, p109-b).
     *
     * In separate groups without moodle/site:accessallgroups the person must be in one of the allowed groups.
     *
     * @param \cm_info $cm Course module.
     * @param int $userid Person.
     * @return bool
     */
    public static function is_visible_learner(\cm_info $cm, int $userid): bool {
        if (!in_array($userid, learner_state::learners($cm), true)) {
            return false;
        }
        if (
            (int) groups_get_activity_groupmode($cm) !== SEPARATEGROUPS
            || has_capability('moodle/site:accessallgroups', $cm->context)
        ) {
            return true;
        }
        foreach (groups_get_activity_allowed_groups($cm) as $group) {
            if (groups_is_member((int) $group->id, $userid)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Version number applied in the activity, to recognise older versions (p109-f).
     *
     * @param \cm_info $cm Course module.
     * @return int|null Version number, null if the activity has no content.
     */
    public static function applied_versionnr(\cm_info $cm): ?int {
        $target = launcher::get_target((int) $cm->id);
        return $target ? (int) $target->version->versionnr : null;
    }

    /**
     * One row per learner of the group, with the name fields and the state of learner_state.
     *
     * @param \cm_info $cm Course module of a Nextpool activity.
     * @param int|null $groupid Group from visible_group(): 0 for all learners, null for none.
     * @param int|null $appliedversionnr Version applied in the activity (applied_versionnr()).
     * @return \stdClass[] Rows ordered by user id: id and the name fields of the user, the fields of learner_state, status
     *     (STATUS_* constant) and olderversion (bool: learns with a version below the applied one).
     */
    public static function rows(\cm_info $cm, ?int $groupid, ?int $appliedversionnr = null): array {
        global $DB;
        if ($groupid === null) {
            return [];
        }
        $userids = learner_state::learners($cm, $groupid);
        $states = learner_state::for_cm($cm, $userids);
        if (!$states) {
            return [];
        }
        $namefields = \core_user\fields::for_name()->get_sql('', false, '', '', false)->selects;
        $rows = [];
        foreach (array_chunk(array_keys($states), self::CHUNK) as $chunk) {
            $users = $DB->get_records_list('user', 'id', $chunk, 'id ASC', 'id, ' . $namefields);
            foreach ($chunk as $userid) {
                $state = $states[$userid];
                $row = (object) array_merge((array) $users[$userid], (array) $state);
                $row->id = (int) $userid;
                $row->status = self::status($state);
                $row->olderversion = $appliedversionnr !== null && $state->versionnr !== null
                    && $state->versionnr < $appliedversionnr;
                $rows[] = $row;
            }
        }
        return $rows;
    }

    /**
     * Status of a learner: not started, started, or completed (completed or passed, p109-a).
     *
     * @param \stdClass $state Entry of learner_state::for_cm().
     * @return string STATUS_* constant.
     */
    public static function status(\stdClass $state): string {
        if (!$state->started) {
            return self::STATUS_NOTSTARTED;
        }
        if ($state->completed || $state->result === learner_state::RESULT_PASSED) {
            return self::STATUS_COMPLETED;
        }
        return self::STATUS_STARTED;
    }

    /**
     * Counts for the summary "12 of 20 started · 8 completed · 6 passed" (US-M07-1).
     *
     * @param \stdClass[] $rows Rows from rows(), before filtering.
     * @return \stdClass total, started, completed, passed.
     */
    public static function summary(array $rows): \stdClass {
        $summary = (object) ['total' => count($rows), 'started' => 0, 'completed' => 0, 'passed' => 0];
        foreach ($rows as $row) {
            $summary->started += $row->started ? 1 : 0;
            $summary->completed += $row->status === self::STATUS_COMPLETED ? 1 : 0;
            $summary->passed += $row->result === learner_state::RESULT_PASSED ? 1 : 0;
        }
        return $summary;
    }

    /**
     * Rows matching a filter of the status menu (M07.AC08).
     *
     * @param \stdClass[] $rows Rows from rows().
     * @param string $filter One of FILTERS; an unknown value shows every row.
     * @return \stdClass[] Matching rows, in their order.
     */
    public static function filter(array $rows, string $filter): array {
        if ($filter === self::FILTER_FAILED) {
            $match = static fn(\stdClass $row): bool => $row->result === learner_state::RESULT_FAILED;
        } else if (isset(self::STATUS_RANK[$filter])) {
            $match = static fn(\stdClass $row): bool => $row->status === $filter;
        } else {
            return $rows;
        }
        return array_values(array_filter($rows, $match));
    }

    /**
     * Rows sorted by the columns of the table, in both directions (M07.AC08).
     *
     * Missing values (no progress, score, version or last access) come first in ascending order. Rows with equal
     * values keep the order last name, first name, user id.
     *
     * @param \stdClass[] $rows Rows from rows().
     * @param int[] $sortcolumns Column => SORT_ASC or SORT_DESC, as flexible_table::get_sort_columns();
     *     columns are SORTABLE or user name fields.
     * @return \stdClass[] Sorted rows.
     */
    public static function sort(array $rows, array $sortcolumns): array {
        $sortcolumns += ['lastname' => SORT_ASC, 'firstname' => SORT_ASC];
        usort($rows, static function (\stdClass $a, \stdClass $b) use ($sortcolumns): int {
            foreach ($sortcolumns as $column => $direction) {
                $result = self::compare(self::sort_value($a, $column), self::sort_value($b, $column));
                if ($result !== 0) {
                    return (int) $direction === SORT_DESC ? -$result : $result;
                }
            }
            return $a->id <=> $b->id;
        });
        return $rows;
    }

    /**
     * Attempts of a learner (q107): start, version, result and score, no statements (FR-M07-06).
     *
     * @param \cm_info $cm Course module.
     * @param int $userid Learner.
     * @return \stdClass[] As api::get_launch_attempts(), oldest first.
     */
    public static function attempts(\cm_info $cm, int $userid): array {
        return api::get_launch_attempts($userid, (int) $cm->id);
    }

    /**
     * Value of a row used for sorting.
     *
     * @param \stdClass $row Row.
     * @param string $column Column.
     * @return int|float|string|null
     */
    private static function sort_value(\stdClass $row, string $column): int|float|string|null {
        return match ($column) {
            'status' => self::STATUS_RANK[$row->status],
            'result' => self::RESULT_RANK[$row->result],
            'version' => $row->versionnr,
            'progress', 'score', 'attempts', 'duration', 'lastaccess' => $row->{$column},
            default => \core_text::strtolower((string) ($row->{$column} ?? '')),
        };
    }

    /**
     * Compare two sort values; null is the smallest value.
     *
     * @param int|float|string|null $a First value.
     * @param int|float|string|null $b Second value.
     * @return int -1, 0 or 1.
     */
    private static function compare(int|float|string|null $a, int|float|string|null $b): int {
        if ($a === null || $b === null) {
            return ($a === null ? 0 : 1) <=> ($b === null ? 0 : 1);
        }
        if (is_string($a) || is_string($b)) {
            return strcmp((string) $a, (string) $b) <=> 0;
        }
        return $a <=> $b;
    }
}
