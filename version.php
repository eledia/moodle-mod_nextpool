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
 * Version metadata for mod_nextpool.
 *
 * @package   mod_nextpool
 * @copyright 2026 eLeDia GmbH
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$plugin->component = 'mod_nextpool';
$plugin->version   = 2026112901;
$plugin->requires  = 2025100600;      // Moodle 5.1 or later (adr10, public/ layout).
$plugin->supported = [501, 502];
$plugin->maturity  = MATURITY_ALPHA;  // Bump to MATURITY_STABLE before Directory submission.
$plugin->release   = '2.1.0';
$plugin->dependencies = [
    'local_nextpool' => 2026111591,
    // The cmi5 sessions, fetch URL and statement rules of the LRS (M09, adr34).
    'local_eledia_lrs' => 2026112901,
];
