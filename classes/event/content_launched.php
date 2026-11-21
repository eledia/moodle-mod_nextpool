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

namespace mod_nextpool\event;

/**
 * A learner started the content of a Nextpool activity (bug50).
 *
 * Each start creates a launch credential; the event tells start and view apart in the logs.
 *
 * Other data: versionnr (applied version number started), restarted (whether saved progress was
 * discarded after an update, q13), display (display mode embed or window, task19; missing in events
 * logged before 2026111202).
 *
 * @package   mod_nextpool
 * @copyright 2026 eLeDia GmbH
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class content_launched extends \core\event\base {
    #[\Override]
    protected function init() {
        $this->data['crud'] = 'r';
        $this->data['edulevel'] = self::LEVEL_PARTICIPATING;
        $this->data['objecttable'] = 'nextpool';
    }

    #[\Override]
    public static function get_name() {
        return get_string('eventcontentlaunched', 'mod_nextpool');
    }

    #[\Override]
    public function get_description() {
        $display = isset($this->other['display']) ? " (display mode '{$this->other['display']}')" : '';
        return "The user with id '{$this->userid}' started version {$this->other['versionnr']} of the content " .
            "of the Nextpool activity with course module id '{$this->contextinstanceid}'{$display}.";
    }

    #[\Override]
    public function get_url() {
        return new \moodle_url('/mod/nextpool/view.php', ['id' => $this->contextinstanceid]);
    }

    #[\Override]
    protected function validate_data() {
        parent::validate_data();
        if ($this->contextlevel !== CONTEXT_MODULE) {
            throw new \coding_exception('The context must be a course module context.');
        }
        if (!isset($this->other['versionnr'])) {
            throw new \coding_exception('The \'versionnr\' value must be set in other.');
        }
        if (!isset($this->other['display'])) {
            throw new \coding_exception('The \'display\' value must be set in other.');
        }
    }

    #[\Override]
    public static function get_objectid_mapping() {
        return ['db' => 'nextpool', 'restore' => 'nextpool'];
    }

    #[\Override]
    public static function get_other_mapping() {
        // A version number, a flag and a display mode: nothing to map on restore.
        return ['versionnr' => self::NOT_MAPPED, 'restarted' => self::NOT_MAPPED, 'display' => self::NOT_MAPPED];
    }
}
