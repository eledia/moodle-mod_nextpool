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
 * Completion and grade from the statements of a launch (M03, plan §5.4, §5.5).
 *
 * Only statements that came with a launch credential of this person and course module count
 * (origin launch, M03.AC04). Voided statements are left out by the LRS, so a recalculation after
 * a void takes completion and grade back (M03.AC03).
 *
 * Statements that are gone for other reasons take nothing back (q130): the retention period of the LRS,
 * a restore with user data into a course without the statements, a privacy request in the LRS. So a
 * recalculation keeps a reached completion and the grade unless it runs for a void (see update()).
 *
 * @package   mod_nextpool
 * @copyright 2026 eLeDia GmbH
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class results {
    /** @var string ADL verb completed. */
    public const VERB_COMPLETED = 'http://adlnet.gov/expapi/verbs/completed';
    /** @var string ADL verb passed. */
    public const VERB_PASSED = 'http://adlnet.gov/expapi/verbs/passed';
    /** @var string ADL verb failed. */
    public const VERB_FAILED = 'http://adlnet.gov/expapi/verbs/failed';
    /** @var string[] Verbs that count for the evaluation besides statements with a result. */
    public const RESULT_VERBS = [self::VERB_COMPLETED, self::VERB_PASSED, self::VERB_FAILED];
    /** @var string ADL verb voided. */
    public const VERB_VOIDED = 'http://adlnet.gov/expapi/verbs/voided';

    /** @var bool Whether a recalculation for a void is running: only then completion and grade may go back (q130). */
    private static bool $void = false;

    /**
     * Sum up launch results.
     *
     * Passed once means passed for good (M03, q121): a later failure does not take it back. Failed means a failure
     * (verb failed or success false) and no pass at all, so the latest result is a failure (FR-L07-05). Completion,
     * passed and score do not depend on failures.
     *
     * @param \stdClass[] $statements Results of api::get_launch_results(), oldest first.
     * @param string $grademethod rules::GRADE_* constant.
     * @return \stdClass started, completed, passed, failed (bool), failedattempts (int: statements with a failure
     *     after the latest pass, 0 once the latest result is a pass) and score (0-100 by the grade rule, null without
     *     score).
     */
    public static function evaluate(array $statements, string $grademethod): \stdClass {
        $completed = false;
        $passed = false;
        $failedattempts = 0;
        $scores = [];
        foreach ($statements as $statement) {
            $completed = $completed || $statement->verb === self::VERB_COMPLETED || $statement->completion === 1;
            $pass = $statement->verb === self::VERB_PASSED || $statement->success === 1;
            $passed = $passed || $pass;
            if ($pass) {
                $failedattempts = 0;
            } else if ($statement->verb === self::VERB_FAILED || $statement->success === 0) {
                $failedattempts++;
            }
            $score = self::get_score($statement);
            if ($score !== null) {
                $scores[] = $score;
            }
        }
        $score = null;
        if ($scores) {
            $score = match ($grademethod) {
                rules::GRADE_LATEST => end($scores),
                rules::GRADE_FIRST => reset($scores),
                default => max($scores),
            };
        }
        return (object) [
            'started' => !empty($statements),
            'completed' => $completed,
            'passed' => $passed,
            'failed' => !$passed && $failedattempts > 0,
            'failedattempts' => $failedattempts,
            'score' => $score,
        ];
    }

    /**
     * Score of a statement in percent: score.scaled × 100, else raw / max × 100.
     *
     * @param \stdClass $statement Result row of api::get_launch_results().
     * @return float|null 0-100, null if the statement has no usable score.
     */
    public static function get_score(\stdClass $statement): ?float {
        if ($statement->scorescaled !== null) {
            $score = $statement->scorescaled * 100;
        } else if ($statement->scoreraw !== null && $statement->scoremax !== null && $statement->scoremax > 0) {
            $score = $statement->scoreraw / $statement->scoremax * 100;
        } else {
            return null;
        }
        return max(0.0, min(100.0, (float) $score));
    }

    /**
     * Whether evaluated results meet a completion rule.
     *
     * @param \stdClass $evaluation Result of evaluate().
     * @param string $rule rules::COMPLETION_* constant.
     * @return bool
     */
    public static function meets_rule(\stdClass $evaluation, string $rule): bool {
        return match ($rule) {
            rules::COMPLETION_COMPLETED => $evaluation->completed,
            rules::COMPLETION_PASSED => $evaluation->passed,
            rules::COMPLETION_COMPLETEDORPASSED => $evaluation->completed || $evaluation->passed,
            rules::COMPLETION_CMI5 => !empty($evaluation->satisfied),
            default => false,
        };
    }

    /**
     * Evaluated launch results of a user in an activity.
     *
     * Runs after every stored statement: it loads only statements that can change the evaluation
     * (with a result, or verb completed, passed or failed), not the whole session (bug63, Q-23).
     *
     * @param int $userid User id.
     * @param int $cmid Course module id.
     * @param string $grademethod rules::GRADE_* constant.
     * @param bool|null $cmi5 Whether the activity plays a cmi5 package, if the caller knows (saves the lookup);
     *     null to find out.
     * @return \stdClass See evaluate().
     */
    public static function get(int $userid, int $cmid, string $grademethod, ?bool $cmi5 = null): \stdClass {
        // A cmi5 package: satisfaction of its units, blocks and course (M09, task227).
        $structure = $cmi5 === false ? null : cmi5\satisfaction::get_structure($cmid);
        if ($structure !== null) {
            return cmi5\satisfaction::evaluate($userid, $cmid, $grademethod, $structure);
        }
        $statements = api::get_launch_results($userid, $cmid, self::RESULT_VERBS);
        $evaluation = self::evaluate($statements, $grademethod);
        if (!$evaluation->started) {
            $evaluation->started = api::has_launch_statements($userid, $cmid);
        }
        return $evaluation;
    }

    /**
     * Bring completion and grade of a user in line with the launch results (observers of progress_updated and of
     * voiding statements).
     *
     * Completion and grade only grow from the remaining statements (q130), except for a void: then they follow
     * the remaining statements, so voiding a pass takes completion and grade back (M03.AC03).
     *
     * @param int $userid User id.
     * @param \cm_info $cm Course module of a Nextpool activity.
     * @param bool $void Whether a statement of the user in the activity was voided.
     */
    public static function update(int $userid, \cm_info $cm, bool $void = false): void {
        global $CFG, $DB;
        require_once($CFG->libdir . '/completionlib.php');
        $nextpool = $DB->get_record('nextpool', ['id' => $cm->instance], '*', MUST_EXIST);
        if (($nextpool->playertype ?? '') === 'scorm2004') {
            return;
        }
        $nextpool->cmidnumber = $cm->idnumber;
        self::update_grades($nextpool, $userid, $void);
        // With cmi5, the platform records satisfied for blocks and the course once they are met (cmi5 9.3.9).
        $structure = cmi5\satisfaction::get_structure((int) $cm->id);
        if ($structure !== null) {
            $evaluation = cmi5\satisfaction::evaluate($userid, (int) $cm->id, (string) $nextpool->grademethod, $structure);
            cmi5\satisfaction::record($userid, (int) $cm->id, $structure, $evaluation);
        }
        $completion = new \completion_info($cm->get_course());
        if ($completion->is_enabled($cm) == COMPLETION_TRACKING_AUTOMATIC) {
            self::$void = $void;
            try {
                $completion->update_state($cm, COMPLETION_UNKNOWN, $userid);
            } finally {
                self::$void = false;
            }
        }
    }

    /**
     * Whether a reached completion stays although the remaining statements no longer meet the rule (q130).
     *
     * It stays unless the recalculation runs for a void (update()). Called by the custom completion rule.
     *
     * @param int $state Current completion state of the user in the activity.
     * @return bool
     */
    public static function keeps_completion(int $state): bool {
        return !self::$void && in_array($state, [COMPLETION_COMPLETE, COMPLETION_COMPLETE_PASS], true);
    }

    /**
     * Grade in percent from the remaining statements and the grade the user has (q130).
     *
     * Statements can be gone without a void (retention period, restore): the grade then stays. Only the rule
     * "latest score" lets a newer, lower score replace it; "first score" keeps the grade it gave, except after a
     * change of the grade rule.
     *
     * @param float|null $current Current grade in percent, null without a grade.
     * @param float|null $score Score of the remaining statements by the grade rule, see evaluate().
     * @param string $grademethod rules::GRADE_* constant.
     * @param bool $rulechanged Whether the grade rule or the maximum grade just changed.
     * @return float|null 0-100, null without a grade.
     */
    public static function merge_score(?float $current, ?float $score, string $grademethod, bool $rulechanged = false): ?float {
        if ($score === null || $current === null) {
            return $score ?? $current;
        }
        return match ($grademethod) {
            rules::GRADE_LATEST => $score,
            rules::GRADE_FIRST => $rulechanged ? $score : $current,
            default => max($current, $score),
        };
    }

    /**
     * Raw grades of users in percent of the maximum the grade was given for.
     *
     * @param \stdClass $nextpool Instance record.
     * @param int[] $userids User ids.
     * @return array<int,float> Percent by user id, only for users with a raw grade.
     */
    private static function get_current_percent(\stdClass $nextpool, array $userids): array {
        global $CFG;
        require_once($CFG->libdir . '/gradelib.php');
        $item = \grade_item::fetch([
            'itemtype' => 'mod',
            'itemmodule' => 'nextpool',
            'iteminstance' => (int) $nextpool->id,
            'itemnumber' => 0,
            'courseid' => (int) $nextpool->course,
        ]);
        if (!$item || !$userids) {
            return [];
        }
        $percent = [];
        foreach (\grade_grade::fetch_users_grades($item, $userids, false) as $userid => $grade) {
            $max = (float) $grade->rawgrademax;
            $min = (float) $grade->rawgrademin;
            if ($grade->rawgrade !== null && $max > $min) {
                $percent[(int) $userid] = max(0.0, min(100.0, ((float) $grade->rawgrade - $min) / ($max - $min) * 100));
            }
        }
        return $percent;
    }

    /**
     * Write grades from the launch results, for one user or everyone with results or a grade.
     *
     * A grade stays when the statements behind it are gone (q130, merge_score()); only a void takes it back.
     * Everyone is recalculated when the maximum grade or the grade rule changed (nextpool_update_grades()).
     *
     * @param \stdClass $nextpool Instance record (with cmidnumber if known).
     * @param int $userid User id, 0 for everyone.
     * @param bool $void Whether a statement of the user was voided: the grade follows the remaining statements.
     */
    public static function update_grades(\stdClass $nextpool, int $userid = 0, bool $void = false): void {
        if (($nextpool->playertype ?? '') === 'scorm2004') {
            return;
        }
        global $CFG, $DB;
        require_once($CFG->dirroot . '/mod/nextpool/lib.php');
        if ((int) $nextpool->grade <= 0) {
            nextpool_grade_item_update($nextpool);
            return;
        }
        $cm = get_coursemodule_from_instance('nextpool', $nextpool->id, $nextpool->course, false, MUST_EXIST);
        if ($userid) {
            $userids = [$userid];
        } else {
            $userids = array_unique(array_merge(
                api::get_launch_userids((int) $cm->id),
                $DB->get_fieldset_sql(
                    'SELECT g.userid
                       FROM {grade_grades} g
                       JOIN {grade_items} i ON i.id = g.itemid
                      WHERE i.itemtype = :itemtype AND i.itemmodule = :itemmodule AND i.iteminstance = :instance',
                    ['itemtype' => 'mod', 'itemmodule' => 'nextpool', 'instance' => $nextpool->id]
                )
            ));
        }
        $current = $void ? [] : self::get_current_percent($nextpool, array_map('intval', $userids));
        $cmi5 = cmi5\satisfaction::get_structure((int) $cm->id) !== null;
        $grades = [];
        foreach ($userids as $id) {
            $score = self::get((int) $id, (int) $cm->id, (string) $nextpool->grademethod, $cmi5)->score;
            // With cmi5, the grade rule applies per unit; the grade is their average as it is now (q200). A grade stays
            // only while no unit has a score any more (statements gone, q130).
            $score = $cmi5 ? ($score ?? $current[(int) $id] ?? null)
                : self::merge_score($current[(int) $id] ?? null, $score, (string) $nextpool->grademethod, !$userid);
            $grades[(int) $id] = (object) [
                'userid' => (int) $id,
                // No score and no grade, or a void took the score back: the grade goes (M03.AC03).
                'rawgrade' => $score === null ? null : round($score * (int) $nextpool->grade / 100, 5),
            ];
        }
        nextpool_grade_item_update($nextpool, $grades ?: null);
    }

    /**
     * Discard the saved progress of a user after an update (q13, plan §5.4).
     *
     * When the user's registration still records an older version than the applied one and the user has
     * neither completed nor passed, the xAPI states go, so the package starts afresh. Statements,
     * completion and grade stay.
     *
     * @param int $userid User id.
     * @param \cm_info $cm Course module.
     * @param int $versionnr Applied version number.
     * @return bool Whether the progress was discarded.
     */
    public static function restart_if_updated(int $userid, \cm_info $cm, int $versionnr): bool {
        $launched = api::get_launched_versionnr($userid, (int) $cm->id);
        if ($launched === null || $launched >= $versionnr) {
            return false;
        }
        $evaluation = self::get($userid, (int) $cm->id, rules::GRADE_HIGHEST);
        if ($evaluation->completed || $evaluation->passed) {
            return false;
        }
        api::reset_states($userid, (int) $cm->id);
        return true;
    }

    /**
     * Own progress of a user for the info page.
     *
     * Two steps: started, then the goal of the completion rule (completed or passed). The goal step
     * is named "Passed" when the content reported a pass or the rule asks for one.
     *
     * @param int $userid User id.
     * @param \cm_info $cm Course module.
     * @param \stdClass $nextpool Instance record.
     * @return array|null Template data: steps (label, done), finished (bool) and grade (text, percent,
     *     label) or null; null if the user has no results yet.
     */
    public static function get_status(int $userid, \cm_info $cm, \stdClass $nextpool): ?array {
        global $CFG;
        $evaluation = self::get($userid, (int) $cm->id, (string) $nextpool->grademethod);
        if (!$evaluation->started) {
            return null;
        }
        $rule = (string) ($nextpool->completionstatus ?? '');
        $finished = $rule !== '' ? self::meets_rule($evaluation, $rule) : ($evaluation->completed || $evaluation->passed);
        $goal = $evaluation->passed || $rule === rules::COMPLETION_PASSED ? 'status_passed' : 'status_completed';
        $steps = [
            ['label' => get_string('status_started', 'mod_nextpool'), 'done' => true],
            ['label' => get_string($goal, 'mod_nextpool'), 'done' => $finished],
        ];
        $status = ['steps' => $steps, 'finished' => $finished, 'grade' => null];
        if ((int) $nextpool->grade > 0) {
            require_once($CFG->libdir . '/gradelib.php');
            $grades = grade_get_grades($cm->course, 'mod', 'nextpool', $nextpool->id, $userid);
            $gradeitem = $grades->items[0] ?? null;
            $grade = $gradeitem->grades[$userid] ?? null;
            // Hidden grade or grade item: only for those who may see hidden grades, as in the gradebook (bug43).
            $hidden = $grade && (!empty($grade->hidden) || !empty($gradeitem->hidden))
                && !has_capability('moodle/grade:viewhidden', \context_course::instance((int) $cm->course));
            if ($grade && $grade->grade !== null && !$hidden) {
                $max = (float) $gradeitem->grademax;
                $min = (float) $gradeitem->grademin;
                $percent = $max > $min ? (int) round(((float) $grade->grade - $min) / ($max - $min) * 100) : 0;
                $percent = max(0, min(100, $percent));
                $status['grade'] = [
                    'text' => $grade->str_grade,
                    'percent' => $percent,
                    // The ring is a picture: its name carries grade and maximum for screen readers.
                    'label' => get_string('status_grade', 'mod_nextpool', $grade->str_grade),
                ];
            }
        }
        return $status;
    }
}
