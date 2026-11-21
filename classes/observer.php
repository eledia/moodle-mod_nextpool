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
 * Event observers of mod_nextpool.
 *
 * @package   mod_nextpool
 * @copyright 2026 eLeDia GmbH
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class observer {
    /**
     * The xAPI progress of a user changed: recalculate completion and grade of a Nextpool activity (M03).
     *
     * The recalculation keeps completion and grade (q130), except when the event names a void as the reason
     * (other['reason'], bug143 follow-up): then they follow the remaining statements, also for a voiding statement
     * without course module context (e.g. from an API client). Retention period, privacy requests and new
     * statements keep them; events without a reason count as a new statement.
     *
     * @param \local_eledia_lrs\event\progress_updated $event Event.
     */
    public static function progress_updated(\local_eledia_lrs\event\progress_updated $event): void {
        $cm = self::get_cm((int) $event->contextinstanceid);
        if ($cm) {
            $void = ($event->other['reason'] ?? '') === \local_eledia_lrs\event\progress_updated::REASON_VOID;
            local\results::update((int) $event->relateduserid, $cm, $void);
        }
    }

    /**
     * Course module of a Nextpool activity.
     *
     * @param int $cmid Course module id.
     * @return \cm_info|null Null if the course module is gone or not a Nextpool activity.
     */
    private static function get_cm(int $cmid): ?\cm_info {
        global $DB;
        $courseid = (int) $DB->get_field_sql(
            'SELECT cm.course
               FROM {course_modules} cm
               JOIN {modules} m ON m.id = cm.module
              WHERE cm.id = :cmid AND m.name = :modname',
            ['cmid' => $cmid, 'modname' => 'nextpool']
        );
        if (!$courseid) {
            return null;
        }
        return get_fast_modinfo($courseid, -1)->get_cm($cmid);
    }
}
