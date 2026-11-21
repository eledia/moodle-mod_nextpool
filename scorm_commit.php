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
 * Session-authenticated checkpoint endpoint (not a cross-origin CORS endpoint).
 *
 * @package mod_nextpool
 * @copyright 2026 eLeDia GmbH
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use mod_nextpool\local\scorm\attempt;
use mod_nextpool\local\scorm\guard;
use mod_nextpool\local\scorm\http;

require_once(__DIR__ . '/../../config.php');

try {
    http::require_post();
    $launchid = required_param('launchid', PARAM_ALPHANUM);
    $token = required_param('token', PARAM_ALPHANUM);
    require_login(null, false);
    require_sesskey();
    $record = attempt::authorise($launchid, $token);
    $cm = get_coursemodule_from_instance('nextpool', $record->nextpoolid, 0, false, MUST_EXIST);
    require_login($cm->course, false, $cm);
    if ((int) $record->userid !== (int) $USER->id) {
        guard::reject('owner');
    }
    http::respond(attempt::commit($launchid, $token, http::body()));
} catch (\Throwable $e) {
    http::respond(['result' => 'false', 'errorCode' => 391], 409);
}
