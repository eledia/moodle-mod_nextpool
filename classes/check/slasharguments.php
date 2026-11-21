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

namespace mod_nextpool\check;

use core\check\check;
use core\check\result;

/**
 * System status check: file paths in URLs (slasharguments), needed by xAPI packages (bug63, Q-19).
 *
 * The xAPI player delivers package files as mod/nextpool/content.php/<cmid>/<key>/<path>, so that
 * relative links inside the package work. That needs PATH_INFO on the web server. Sites turn off
 * slasharguments when their web server does not support it; then xAPI content cannot load its files.
 *
 * @package   mod_nextpool
 * @copyright 2026 eLeDia GmbH
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class slasharguments extends check {
    #[\Override]
    public function get_action_link(): ?\action_link {
        $url = new \moodle_url('/admin/settings.php', ['section' => 'http']);
        return new \action_link($url, get_string('slasharguments', 'admin'));
    }

    #[\Override]
    public function get_result(): result {
        global $CFG;
        if (empty($CFG->slasharguments)) {
            return new result(result::WARNING, get_string('checkslasharguments_warning', 'mod_nextpool'));
        }
        return new result(result::OK, get_string('checkslasharguments_ok', 'mod_nextpool'));
    }
}
