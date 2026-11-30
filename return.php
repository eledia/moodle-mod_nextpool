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
 * Return page of cmi5 units (returnURL, cmi5 10.2.6; q208).
 *
 * A unit redirects its window or frame here when it ends. In the embedded player the page asks the player to go
 * back to the activity (message nextpool-back); in its own window it says the window can be closed and links to
 * the activity. The frame of the player has an opaque origin and sends no cookies, so the page needs no session.
 *
 * @package   mod_nextpool
 * @copyright 2026 eLeDia GmbH
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('NO_MOODLE_COOKIES', true);
define('NO_DEBUG_DISPLAY', true);

require(__DIR__ . '/../../config.php');

$id = required_param('id', PARAM_INT);
echo \mod_nextpool\local\cmi5\return_page::send($id);
