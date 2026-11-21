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

namespace mod_nextpool\task;

/**
 * Delete old SCORM attempts with the retention period of the LRS (q41, PO 2026-11-09).
 *
 * The SCORM attempts follow the data protection concept of the LRS (public/local/eledia_lrs/docs/11-datenschutzkonzept-lrs.md §5):
 * the Data Registry deletes through the privacy provider, and the maximum age `local_eledia_lrs/retentiondays`
 * (0 = no maximum age) applies here as well. The attempts of a learner in an activity are deleted together,
 * once the learner has not changed any of them for longer than the maximum age. Partial deletion would
 * change the grade ("best attempt") and could take back a reached completion; grades and completion stay
 * in Moodle, as with the statements of the LRS.
 *
 * @package   mod_nextpool
 * @copyright 2026 eLeDia GmbH
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class cleanup_scorm_attempts extends \core\task\scheduled_task {
    #[\Override]
    public function get_name() {
        return get_string('task_scormcleanup', 'mod_nextpool');
    }

    #[\Override]
    public function execute() {
        global $DB;
        $retentiondays = (int) get_config('local_eledia_lrs', 'retentiondays');
        if ($retentiondays <= 0) {
            mtrace('No maximum age for learning data configured, no SCORM attempts deleted.');
            return;
        }
        $now = \core\di::get(\core\clock::class)->time();
        $cutoff = $now - $retentiondays * DAYSECS;
        $pairs = $DB->get_records_sql(
            "SELECT " . $DB->sql_concat('nextpoolid', "'-'", 'userid') . " AS pairkey, nextpoolid, userid
               FROM {nextpool_scorm_attempt}
           GROUP BY nextpoolid, userid
             HAVING MAX(timemodified) < :cutoff AND MAX(expires) < :now",
            ['cutoff' => $cutoff, 'now' => $now]
        );
        foreach ($pairs as $pair) {
            \mod_nextpool\local\scorm\attempt::delete((int) $pair->nextpoolid, [(int) $pair->userid]);
        }
        mtrace('Deleted the SCORM attempts of ' . count($pairs) . ' learner(s) and activity(ies) not changed since '
            . userdate($cutoff) . '.');
    }
}
