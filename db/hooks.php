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
 * Hook callbacks of mod_nextpool.
 *
 * @package   mod_nextpool
 * @copyright 2026 eLeDia GmbH
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$callbacks = [
    [
        'hook' => \local_nextpool\hook\collect_preview_providers::class,
        'callback' => [\mod_nextpool\local\preview\scorm::class, 'register'],
    ],
    [
        'hook' => \local_nextpool\hook\collect_content_types::class,
        'callback' => [\mod_nextpool\hook_callbacks::class, 'collect_content_types'],
    ],
    // Optional LernHive Care (L07, task128): the hook class exists only with Care; core stores the callback by name
    // and never loads the class, so without Care nothing runs and nothing is reported.
    [
        'hook' => 'local_lernhive_care\\hook\\collect_signal_details',
        'callback' => [\mod_nextpool\hook_callbacks::class, 'care_signal_details'],
    ],
];
