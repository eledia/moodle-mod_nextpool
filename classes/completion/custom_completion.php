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

namespace mod_nextpool\completion;

use core_completion\activity_custom_completion;
use mod_nextpool\local\results;
use mod_nextpool\local\rules;

/**
 * Custom completion rule completionstatus: the content reports completed, passed or either (M03.AC01, q11).
 *
 * @package   mod_nextpool
 * @copyright 2026 eLeDia GmbH
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class custom_completion extends activity_custom_completion {
    #[\Override]
    public function get_state(string $rule): int {
        $this->validate_rule($rule);
        if ($rule === 'scormcompleted') {
            // A reached completion stays, even after a later, worse attempt (q41).
            $completed = \mod_nextpool\local\scorm\results::completed((int) $this->cm->instance, (int) $this->userid);
            return $completed ? COMPLETION_COMPLETE : COMPLETION_INCOMPLETE;
        }
        $status = (string) ($this->cm->customdata['customcompletionrules']['completionstatus'] ?? '');
        // The rule tells a cmi5 activity apart, so a TinCan activity needs no lookup of its package.
        $evaluation = results::get($this->userid, (int) $this->cm->id, rules::GRADE_HIGHEST, $status === rules::COMPLETION_CMI5);
        if (results::meets_rule($evaluation, $status)) {
            return COMPLETION_COMPLETE;
        }
        // A reached completion stays when its statements are gone without a void (q130): retention, restore.
        return results::keeps_completion($this->get_stored_state()) ? COMPLETION_COMPLETE : COMPLETION_INCOMPLETE;
    }

    /**
     * Completion state stored for the user in the activity, read from the table.
     *
     * Never through completion_info::get_data(): that computes the custom rules and so calls get_state() again,
     * an endless recursion for everyone who does not meet the rule (regression from bug143).
     *
     * @return int COMPLETION_* constant, COMPLETION_INCOMPLETE without a record.
     */
    private function get_stored_state(): int {
        global $DB;
        $state = $DB->get_field('course_modules_completion', 'completionstate', [
            'coursemoduleid' => (int) $this->cm->id,
            'userid' => (int) $this->userid,
        ]);
        return $state === false ? COMPLETION_INCOMPLETE : (int) $state;
    }

    #[\Override]
    public static function get_defined_custom_rules(): array {
        return ['completionstatus', 'scormcompleted'];
    }

    #[\Override]
    public function get_custom_rule_descriptions(): array {
        if (!empty($this->cm->customdata['customcompletionrules']['scormcompleted'])) {
            return ['scormcompleted' => get_string('scorm_completed', 'mod_nextpool')];
        }
        $status = (string) ($this->cm->customdata['customcompletionrules']['completionstatus'] ?? '');
        if ($status === '') {
            return [];
        }
        return ['completionstatus' => get_string('completiondetail:' . $status, 'mod_nextpool')];
    }

    #[\Override]
    public function get_sort_order(): array {
        return ['completionview', 'completionstatus', 'scormcompleted'];
    }
}
