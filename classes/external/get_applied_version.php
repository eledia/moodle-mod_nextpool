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

namespace mod_nextpool\external;

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_single_structure;
use core_external\external_value;
use mod_nextpool\local\launcher;

/**
 * Applied version of a Nextpool activity, so an info page left open can offer a reload (U-23).
 *
 * @package   mod_nextpool
 * @copyright 2026 eLeDia GmbH
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class get_applied_version extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => new external_value(PARAM_INT, 'Course module id'),
        ]);
    }

    /**
     * Number of the version that a start would launch now.
     *
     * @param int $cmid Course module id.
     * @return array versionnr (0 without permission) and opaque versionkey.
     */
    public static function execute(int $cmid): array {
        ['cmid' => $cmid] = self::validate_parameters(self::execute_parameters(), ['cmid' => $cmid]);
        [, $cm] = get_course_and_cm_from_cmid($cmid, 'nextpool');
        $context = \context_module::instance($cm->id);
        self::validate_context($context);
        require_capability('mod/nextpool:view', $context);
        $target = launcher::get_target((int) $cm->id);
        return [
            'versionnr' => $target && has_capability('mod/nextpool:viewversion', $context)
                ? (int) $target->version->versionnr : 0,
            'versionkey' => \mod_nextpool\local\version_token::for_version(
                (int) $cm->id,
                $target ? (int) $target->version->id : 0
            ),
        ];
    }

    /**
     * Return structure.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'versionnr' => new external_value(PARAM_INT, 'Applied version number, 0 without version permission or content'),
            'versionkey' => new external_value(PARAM_ALPHANUM, 'Opaque session-bound comparison value, empty without content'),
        ]);
    }
}
