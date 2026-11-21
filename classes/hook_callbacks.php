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

/**
 * Hook callbacks of mod_nextpool.
 *
 * @package   mod_nextpool
 * @copyright 2026 eLeDia GmbH
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class hook_callbacks {
    /**
     * Offer the handler for catalogue items of type xapi (plan §4.1).
     *
     * @param \local_nextpool\hook\collect_content_types $hook Hook.
     */
    public static function collect_content_types(\local_nextpool\hook\collect_content_types $hook): void {
        $hook->add('xapi', content_type\xapi::class);
    }

    /**
     * Tell LernHive Care which Nextpool activities a learning hint is about (L07, task128, Care dev doc §7a).
     *
     * Registered for \local_lernhive_care\hook\collect_signal_details. Without Care nobody creates that hook, so this
     * callback never runs and mod_nextpool needs no dependency on Care. The parameter is typed as object so that
     * nothing here refers to a Care class by type; the hook is used only through its documented methods.
     *
     * Answers only for the two Nextpool targets: marks them as learning content and, on a signal query, adds every
     * activity of the course that the learner can see and that causes the hint at the end of the analysed range,
     * by the same rules as the indicators (course_states). Never throws.
     *
     * @param object $hook Care hook \local_lernhive_care\hook\collect_signal_details (kind or signal query).
     */
    public static function care_signal_details(object $hook): void {
        $kind = null;
        foreach ([analytics\target\content_stalled::class, analytics\target\content_not_passed::class] as $target) {
            if ($hook->is_target($target)) {
                $kind = $target::kind();
                break;
            }
        }
        if ($kind === null) {
            return;
        }
        try {
            $hook->mark_learning_content();
            if (!$hook->wants_activities()) {
                return;
            }
            $timeend = (int) $hook->get_timeend() ?: time();
            $cmids = array_keys(analytics\course_states::affected(
                (int) $hook->get_courseid(),
                (int) $hook->get_userid(),
                $kind,
                $timeend
            ));
            foreach ($cmids as $cmid) {
                $hook->add_activity((int) $cmid);
                self::care_activity_result($hook, (int) $cmid);
            }
        } catch (\Throwable $e) {
            debugging('Nextpool could not name the activities of a Care signal: ' . $e->getMessage(), DEBUG_DEVELOPER);
        }
    }

    /**
     * Supply an opt-in latest attempt only through the existing progress-report gates (Care task180).
     *
     * Older Care hooks and ordinary activity/kind queries never read results. The viewer must be
     * the current user; can_view/is_visible_learner retain module capability and separate groups.
     *
     * @param object $hook Optional Care signal-details hook.
     * @param int $cmid Activity already named in the signal.
     * @return void
     */
    private static function care_activity_result(object $hook, int $cmid): void {
        global $USER;
        if (
            !method_exists($hook, 'wants_results') || !$hook->wants_results()
                || (int) $hook->get_viewerid() !== (int) $USER->id
        ) {
            return;
        }
        $cm = get_fast_modinfo((int) $hook->get_courseid(), (int) $USER->id)->get_cm($cmid);
        if (
            !$cm->uservisible || !\mod_nextpool\local\progress_overview::can_view($cm, (int) $USER->id)
                || !\mod_nextpool\local\progress_overview::is_visible_learner($cm, (int) $hook->get_userid())
        ) {
            return;
        }
        $attempts = \local_eledia_lrs\api::get_launch_attempts((int) $hook->get_userid(), $cmid);
        if ($attempts === []) {
            return;
        }
        $latest = end($attempts);
        $hook->add_result(
            $cmid,
            (int) $latest->start,
            $latest->result ?? 'inprogress',
            $latest->score === null ? null : (float) $latest->score,
            (int) $latest->number
        );
    }
}
