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

namespace mod_nextpool\analytics\target;

use mod_nextpool\analytics\course_states;

/**
 * Static target "Learning content not passed" (FR-L07-05, q121).
 *
 * The model also carries the indicator failed_attempts for trainers; the target reads only content_not_passed.
 *
 * @package   mod_nextpool
 * @copyright 2026 eLeDia GmbH
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class content_not_passed extends learning_content {
    /**
     * Returns the name.
     *
     * @return \lang_string
     */
    public static function get_name(): \lang_string {
        return new \lang_string('target:contentnotpassed', 'mod_nextpool');
    }

    #[\Override]
    protected static function indicator(): string {
        return \mod_nextpool\analytics\indicator\content_not_passed::class;
    }

    #[\Override]
    public static function kind(): string {
        return course_states::NOT_PASSED;
    }
}
