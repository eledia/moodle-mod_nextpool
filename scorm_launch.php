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
 * Issue a cookie-free, single-attempt launch lease after Moodle session checks.
 *
 * @package mod_nextpool
 * @copyright 2026 eLeDia GmbH
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use mod_nextpool\local\scorm\attempt;
use mod_nextpool\local\scorm\http;

require_once(__DIR__ . '/../../config.php');

try {
    http::require_post();
    $id = required_param('id', PARAM_INT);
    $resume = optional_param('resume', 0, PARAM_INT);
    $cm = get_coursemodule_from_id('nextpool', $id, 0, false, MUST_EXIST);
    require_login($cm->course, false, $cm);
    require_sesskey();
    http::respond(attempt::launch((int) $cm->instance, $resume));
} catch (\Throwable $e) {
    http::respond(['result' => 'false', 'errorCode' => 101], 403);
}
