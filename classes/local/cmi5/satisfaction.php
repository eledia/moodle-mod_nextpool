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

namespace mod_nextpool\local\cmi5;

use local_eledia_lrs\api;
use mod_nextpool\local\launcher as tincan_launcher;
use mod_nextpool\local\package;
use mod_nextpool\local\results;

/**
 * Satisfaction of cmi5 units, blocks and the course, and the grade of a cmi5 activity (cmi5 9.3.9, 13.1.4; M09,
 * task227; q200, q201, q202, q211).
 *
 * A unit is satisfied by its moveOn rule from the statements the unit sent (origin launch). NotApplicable counts once
 * the learner launched that unit in Normal mode, or, if every unit is NotApplicable, after the first Normal launch of
 * any unit (q202). Blocks and the course are satisfied when all their units are. The activity is complete when the
 * course is satisfied. The grade is the average of the units' scores, each by the grade rule of the activity (q200).
 *
 * Units are recognised across versions by the id the platform generates from their publisher id (adr35): results
 * of units that a newer version no longer has do not count; new units must be satisfied as well (q211).
 *
 * @package   mod_nextpool
 * @copyright 2026 eLeDia GmbH
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class satisfaction {
    /**
     * Course structure of the applied version if it is cmi5.
     *
     * @param int $cmid Course module id.
     * @return array|null Course structure; null for TinCan or nothing to launch.
     */
    public static function get_structure(int $cmid): ?array {
        $placement = \local_nextpool\local\placement_manager::get_by_cmid($cmid);
        if (!$placement) {
            return null;
        }
        // The format of a version never changes: cached per version, also for TinCan, so that the results of a
        // TinCan activity cost one read for the placement.
        $cache = \cache::make('mod_nextpool', 'cmi5manifest');
        $key = 'format' . (int) $placement->appliedversionid;
        $cached = $cache->get($key);
        if ($cached !== false) {
            return is_array($cached) ? $cached : null;
        }
        $target = tincan_launcher::get_target($cmid);
        if ($target === null) {
            return null;
        }
        $manifest = package::get_manifest($target->item, $target->version);
        if ($manifest === null) {
            try {
                $manifest = package::extract($target->item, $target->version);
            } catch (\moodle_exception $e) {
                return null;
            }
        }
        $structure = $manifest['format'] === package::FORMAT_CMI5 ? $manifest['structure'] : null;
        $cache->set($key, $structure ?? 'tincan');
        return $structure;
    }

    /**
     * Evaluate a learner in a cmi5 activity, in the shape of results::evaluate() plus the units.
     *
     * @param int $userid Learner.
     * @param int $cmid Course module id.
     * @param string $grademethod rules::GRADE_* constant.
     * @param array $structure Course structure of the applied version.
     * @param array|null $statements Result statements (api::get_launch_results() rows); null to load them.
     * @param array|null $sessions Sessions (api::get_cmi5_sessions()); null to load them.
     * @return \stdClass started, completed, passed, failed, failedattempts, score, satisfied (course), units
     *     (hash => started, completed, passed, failed, score, satisfied), blocks (hash => satisfied).
     */
    public static function evaluate(
        int $userid,
        int $cmid,
        string $grademethod,
        array $structure,
        ?array $statements = null,
        ?array $sessions = null
    ): \stdClass {
        $statements = $statements ?? api::get_launch_results($userid, $cmid, results::RESULT_VERBS);
        $sessions = $sessions ?? api::get_cmi5_sessions($userid, $cmid);
        $byunit = [];
        foreach ($statements as $statement) {
            if ($statement->activity !== null) {
                $byunit[$statement->activity][] = $statement;
            }
        }
        $launched = [];
        foreach ($sessions as $session) {
            if ($session->launchmode === 'Normal') {
                $launched[$session->auiri] = true;
            }
        }
        $allna = !array_filter($structure['units'], fn($unit) => $unit['moveon'] !== 'NotApplicable');
        $units = [];
        $scores = [];
        foreach ($structure['units'] as $unit) {
            $iri = launcher::object_iri($cmid, 'au', $unit['hash']);
            $result = results::evaluate($byunit[$iri] ?? [], $grademethod);
            $started = isset($launched[$iri]) || !empty($byunit[$iri]);
            $satisfied = match ($unit['moveon']) {
                'Passed' => $result->passed,
                'Completed' => $result->completed,
                'CompletedAndPassed' => $result->completed && $result->passed,
                'CompletedOrPassed' => $result->completed || $result->passed,
                default => isset($launched[$iri]) || ($allna && $launched),
            };
            $units[$unit['hash']] = (object) [
                'started' => $started,
                'completed' => $result->completed,
                'passed' => $result->passed,
                'failed' => $result->failed,
                'score' => $result->score,
                'satisfied' => $satisfied,
            ];
            if ($result->score !== null) {
                $scores[] = $result->score;
            }
        }
        $blocks = self::blocks($structure, $units);
        $satisfied = !in_array(false, array_column($units, 'satisfied'), true);
        $passed = array_filter($units, fn($u) => $u->passed);
        $failed = array_filter($units, fn($u) => $u->failed);
        return (object) [
            'started' => (bool) $launched || (bool) array_filter($units, fn($u) => $u->started),
            'completed' => $satisfied,
            'passed' => (bool) $passed && !$failed,
            'failed' => (bool) $failed,
            'failedattempts' => 0,
            'score' => $scores ? array_sum($scores) / count($scores) : null,
            'satisfied' => $satisfied,
            'units' => $units,
            'blocks' => $blocks,
        ];
    }

    /**
     * Record satisfied for every block and the course a learner newly satisfied (cmi5 9.3.9, FR-M09-14).
     *
     * The session id is the one of the learner's latest launch while it is recent, else a fresh one (outside a
     * launch). The LRS writes each statement once per registration.
     *
     * @param int $userid Learner.
     * @param int $cmid Course module id.
     * @param array $structure Course structure.
     * @param \stdClass $evaluation Result of evaluate().
     * @return int Number of satisfied statements written.
     */
    public static function record(int $userid, int $cmid, array $structure, \stdClass $evaluation): int {
        $objects = [];
        foreach ($structure['blocks'] as $block) {
            if ($evaluation->blocks[$block['hash']] ?? false) {
                $objects[] = ['block', $block['hash'], $block['id'], 'https://w3id.org/xapi/cmi5/activitytype/block'];
            }
        }
        if ($evaluation->satisfied) {
            $course = $structure['course'];
            $objects[] = ['cmi5course', $course['hash'], $course['id'], 'https://w3id.org/xapi/cmi5/activitytype/course'];
        }
        if (!$objects) {
            return 0;
        }
        $sessions = api::get_cmi5_sessions($userid, $cmid);
        $latest = $sessions[0] ?? null;
        $ttl = \local_eledia_lrs\local\credential_manager::get_launch_ttl();
        $sessionuuid = $latest && (int) $latest->timelaunched + $ttl >= time() ? $latest->uuid : null;
        $written = 0;
        foreach ($objects as [$kind, $hash, $publisherid, $type]) {
            $iri = launcher::object_iri($cmid, $kind, $hash);
            if (api::record_cmi5_satisfied($userid, $cmid, $iri, $type, $publisherid, $sessionuuid)) {
                $written++;
            }
        }
        return $written;
    }

    /**
     * Satisfaction of each block: all units and blocks below it are satisfied.
     *
     * @param array $structure Course structure.
     * @param array $units Evaluated units by hash.
     * @return array<string,bool> By block hash.
     */
    private static function blocks(array $structure, array $units): array {
        $children = [];
        foreach ($structure['units'] as $unit) {
            if ($unit['parent'] !== null) {
                $children[$unit['parent']][] = $units[$unit['hash']]->satisfied;
            }
        }
        $blocks = [];
        // Blocks come in document order, parents before children: resolve from the end.
        foreach (array_reverse($structure['blocks']) as $block) {
            $own = $children[$block['hash']] ?? [];
            $blocks[$block['hash']] = !in_array(false, $own, true);
            if ($block['parent'] !== null) {
                $children[$block['parent']][] = $blocks[$block['hash']];
            }
        }
        return $blocks;
    }
}
