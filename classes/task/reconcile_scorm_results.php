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
 * Retry grade and completion updates from durable SCORM checkpoints.
 * @package mod_nextpool
 * @copyright 2026 eLeDia GmbH
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class reconcile_scorm_results extends \core\task\scheduled_task {
    #[\Override]
    public function get_name() {
        return get_string('task_scormresults', 'mod_nextpool');
    }

    #[\Override]
    public function execute() {
        global $DB;
        if (get_config('mod_nextpool', 'scormenabled')) {
            $pairs = $DB->get_recordset_sql('SELECT DISTINCT nextpoolid, userid FROM {nextpool_scorm_attempt}');
            try {
                foreach ($pairs as $pair) {
                    try {
                        \mod_nextpool\local\scorm\results::sync((int) $pair->nextpoolid, (int) $pair->userid);
                    } catch (\Throwable $e) {
                        mtrace('mod_nextpool: SCORM result reconciliation pending.');
                    }
                }
            } finally {
                $pairs->close();
            }
        }
    }
}
