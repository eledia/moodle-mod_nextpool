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

/**
 * Session-bound comparison value that does not expose a version number (bug137).
 *
 * @package   mod_nextpool
 * @copyright 2026 eLeDia GmbH
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class version_token {
    /**
     * An opaque value for the applied version on an info page.
     *
     * @param int $cmid Course module id.
     * @param int $versionid Internal version id, 0 for no content.
     * @return string Empty when no content is available.
     */
    public static function for_version(int $cmid, int $versionid): string {
        global $SESSION;
        if ($versionid <= 0) {
            return '';
        }
        // The public CSRF sesskey is visible in forms and cannot protect enumerable version ids.
        if (empty($SESSION->mod_nextpool_versionsecret)) {
            $SESSION->mod_nextpool_versionsecret = bin2hex(random_bytes(32));
        }
        return hash_hmac('sha256', $cmid . ':' . $versionid, $SESSION->mod_nextpool_versionsecret);
    }
}
