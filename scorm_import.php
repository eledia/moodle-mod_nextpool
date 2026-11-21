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

/**
 * Import an authorised draft ZIP into a Nextpool activity.
 *
 * @package mod_nextpool
 * @copyright 2026 eLeDia GmbH
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use mod_nextpool\local\scorm\guard;
use mod_nextpool\local\scorm\http;
use mod_nextpool\local\scorm\package;

require_once(__DIR__ . '/../../config.php');

try {
    http::require_post();
    $id = required_param('id', PARAM_INT);
    $draftid = required_param('draftid', PARAM_INT);
    $cm = get_coursemodule_from_id('nextpool', $id, 0, false, MUST_EXIST);
    require_login($cm->course, false, $cm);
    require_sesskey();
    guard::module((int) $cm->instance, (int) $USER->id, true);
    $files = get_file_storage()->get_area_files(
        \core\context\user::instance($USER->id)->id,
        'user',
        'draft',
        $draftid,
        'id',
        false
    );
    if (count($files) !== 1) {
        guard::reject('draft');
    }
    $record = package::import((int) $cm->instance, reset($files));
    http::respond(['packageid' => (int) $record->id, 'contenthash' => $record->contenthash]);
} catch (\Throwable $e) {
    // Only our fixed validation codes may be disclosed, never database or filesystem errors.
    $reason = $e instanceof \moodle_exception && $e->errorcode === 'scormerror' &&
        $e->module === 'mod_nextpool' ? $e->debuginfo : 'import-failed';
    http::respond(['result' => 'false', 'errorCode' => 101, 'reason' => $reason], 400);
}
