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

namespace mod_nextpool\content_type;

use local_eledia_lrs\api;
use local_eledia_lrs\local\anonymity;
use local_nextpool\local\item_statistics;
use mod_nextpool\local\learner_state;

/**
 * Anonymous statistics of a catalogue item over its placed Nextpool activities (F15, plan 21 §5.3, task126).
 *
 * - Who counts (q123): people with launch statements who today have local/eledia_lrs:recorded in the activity or are
 *   no longer enrolled in the course; never site admins or people with local/eledia_lrs:viewcourse or
 *   moodle/course:manageactivities in the course (today's teachers, FR-F15-07, F15.AC04).
 * - People, not activities (p110-c): someone who learned the item in two courses counts once, with the activity of
 *   the latest learning step; in the version of that activity's aggregate (FR-F15-02). People without a version
 *   count in the total only.
 * - Figures (p110-d) from learner_state (FR-ALL-02): started, completed, passed; completion and pass rate in percent;
 *   median and middle half (25th to 75th percentile, q122) of the scores; median of the learning time (only
 *   duration > 0) and of the attempts. Medians and percentiles in PHP, interpolated linearly.
 * - Anonymised before they are returned (anonymity::apply(), D9): the people without a version form a group of
 *   their own, so the total cannot give them away either. The number of courses with learning data only from 2 on,
 *   and only when the number of people who started the item may be shown.
 *
 * Values of single people never leave this class (p110-a). Activities with the SCORM 2004 player are skipped
 * (pall-f).
 *
 * @package   mod_nextpool
 * @copyright 2026 eLeDia GmbH
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class xapi_statistics {
    /** @var string[] Capabilities in the course that mark today's teachers (q123). */
    public const TEACHER_CAPABILITIES = ['local/eledia_lrs:viewcourse', 'moodle/course:manageactivities'];

    /** @var int Users per query, to stay below the parameter limits of the databases. */
    private const CHUNK = 1000;

    /**
     * Anonymous figures over the given course modules.
     *
     * @param int[] $cmids Course modules of the placements; missing ones and other modules are skipped.
     * @return array See {@see \local_nextpool\local\content_type\base::get_learning_statistics()}.
     */
    public static function compute(array $cmids): array {
        $chosen = [];
        $courses = [];
        foreach (array_unique(array_map('intval', $cmids)) as $cmid) {
            $cm = self::get_cm($cmid);
            if ($cm === null || !learner_state::applies($cm)) {
                continue;
            }
            foreach (learner_state::for_cm($cm, self::learners($cm)) as $userid => $state) {
                if (!$state->started) {
                    continue;
                }
                $courses[(int) $cm->course] = true;
                if (!isset($chosen[$userid]) || (int) $state->laststep > (int) $chosen[$userid]->laststep) {
                    $chosen[$userid] = $state;
                }
            }
        }

        $byversion = [];
        foreach ($chosen as $state) {
            $byversion[(int) ($state->versionnr ?? 0) > 0 ? (int) $state->versionnr : 0][] = $state;
        }
        ksort($byversion);
        $groups = [];
        foreach ($byversion as $versionnr => $states) {
            $groups[] = ['key' => $versionnr] + self::figures($states);
        }
        $total = self::figures(array_values($chosen));
        $result = anonymity::apply($groups, $total);

        $versions = [];
        foreach ($result['groups'] as $set) {
            if ($set['key'] > 0) {
                $versions[$set['key']] = self::output($set);
            }
        }
        $total = self::output($result['total']);
        $coursecount = $total['values']['started'] === null ? null : anonymity::course_count(count($courses));
        return ['coursecount' => $coursecount, 'total' => $total, 'versions' => $versions];
    }

    /**
     * People whose learning data in an activity counts (q123, FR-F15-07).
     *
     * @param \cm_info $cm Course module.
     * @return int[] User ids, ascending.
     */
    public static function learners(\cm_info $cm): array {
        global $CFG, $DB;
        $candidates = api::get_launch_userids((int) $cm->id);
        $coursecontext = \context_course::instance((int) $cm->course);
        $admins = array_map('intval', explode(',', (string) $CFG->siteadmins));
        $learners = [];
        foreach (array_chunk(array_values(array_diff($candidates, $admins)), self::CHUNK) as $chunk) {
            [$insql, $params] = $DB->get_in_or_equal($chunk, SQL_PARAMS_NAMED, 'npstat');
            [$recordedsql, $recordedparams] = get_with_capability_sql($cm->context, learner_state::CAPABILITY);
            [$enrolledsql, $enrolledparams] = get_enrolled_sql($coursecontext);
            [$teachersql, $teacherparams] = get_with_capability_sql($coursecontext, self::TEACHER_CAPABILITIES);
            $userids = $DB->get_fieldset_sql(
                "SELECT u.id
                   FROM {user} u
                  WHERE u.id $insql AND u.deleted = 0
                        AND (u.id IN ($recordedsql) OR u.id NOT IN ($enrolledsql))
                        AND u.id NOT IN ($teachersql)",
                $params + $recordedparams + $enrolledparams + $teacherparams
            );
            array_push($learners, ...array_map('intval', $userids));
        }
        sort($learners);
        return $learners;
    }

    /**
     * Figures of some people with the number of people each value is computed from.
     *
     * @param \stdClass[] $states States of started learners, see learner_state::for_cm().
     * @return array{bases:array<string,int>,values:array<string,int|float|null>}
     */
    private static function figures(array $states): array {
        $started = count($states);
        $completed = 0;
        $passed = 0;
        $withresult = 0;
        $scores = [];
        $durations = [];
        $attempts = [];
        foreach ($states as $state) {
            $completed += $state->completed ? 1 : 0;
            $passed += $state->result === learner_state::RESULT_PASSED ? 1 : 0;
            $withresult += $state->result !== learner_state::RESULT_NONE ? 1 : 0;
            if ($state->score !== null) {
                $scores[] = (float) $state->score;
            }
            if ((int) $state->duration > 0) {
                $durations[] = (int) $state->duration;
            }
            $attempts[] = (int) $state->attempts;
        }
        $duration = self::percentile($durations, 50);
        $attempt = self::percentile($attempts, 50);
        return [
            'bases' => [
                'started' => $started,
                'completed' => $started,
                'passed' => $started,
                'completionrate' => $started,
                'passrate' => $withresult,
                'scoremedian' => count($scores),
                'scorelow' => count($scores),
                'scorehigh' => count($scores),
                'durationmedian' => count($durations),
                'attemptsmedian' => $started,
            ],
            'values' => [
                'started' => $started,
                'completed' => $completed,
                'passed' => $passed,
                'completionrate' => $started > 0 ? round($completed / $started * 100, 2) : null,
                'passrate' => $withresult > 0 ? round($passed / $withresult * 100, 2) : null,
                'scoremedian' => self::round(self::percentile($scores, 50)),
                'scorelow' => self::round(self::percentile($scores, 25)),
                'scorehigh' => self::round(self::percentile($scores, 75)),
                'durationmedian' => $duration === null ? null : (int) round($duration),
                'attemptsmedian' => $attempt === null ? null : (int) round($attempt),
            ],
        ];
    }

    /**
     * Figure set for the catalogue: values and a flag for every value without a number.
     *
     * A value that nobody has (population 0, e.g. no result reported) is flagged FLAG_NONE instead of FLAG_SMALL
     * when enough people started, so that the page can say "no result" rather than "too few people".
     *
     * @param array $set Figure set as returned by anonymity::apply().
     * @return array{values:array,flags:array}
     */
    private static function output(array $set): array {
        $flags = $set['flags'];
        $startedshown = !isset($flags['started']);
        foreach ($set['values'] as $name => $value) {
            if ($value === null && !isset($flags[$name])) {
                $flags[$name] = item_statistics::FLAG_NONE;
            } else if ($startedshown && ($flags[$name] ?? null) === anonymity::FLAG_SMALL && $set['bases'][$name] === 0) {
                $flags[$name] = item_statistics::FLAG_NONE;
            }
        }
        return ['values' => $set['values'], 'flags' => $flags];
    }

    /**
     * Percentile with linear interpolation between the closest ranks (median: 50).
     *
     * @param int[]|float[] $values Values.
     * @param int $percent Percentile, 0-100.
     * @return float|null Null without values.
     */
    public static function percentile(array $values, int $percent): ?float {
        if (!$values) {
            return null;
        }
        sort($values);
        $position = (count($values) - 1) * $percent / 100;
        $lower = (int) floor($position);
        $upper = (int) ceil($position);
        return (float) $values[$lower] + ((float) $values[$upper] - (float) $values[$lower]) * ($position - $lower);
    }

    /**
     * Round a score to two decimals.
     *
     * @param float|null $value Value.
     * @return float|null
     */
    private static function round(?float $value): ?float {
        return $value === null ? null : round($value, 2);
    }

    /**
     * Course module of a Nextpool activity, if it still exists.
     *
     * @param int $cmid Course module id.
     * @return \cm_info|null
     */
    private static function get_cm(int $cmid): ?\cm_info {
        $record = get_coursemodule_from_id('nextpool', $cmid);
        if (!$record) {
            return null;
        }
        return get_fast_modinfo((int) $record->course)->cms[$cmid] ?? null;
    }
}
