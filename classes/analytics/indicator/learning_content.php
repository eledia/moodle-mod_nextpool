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

namespace mod_nextpool\analytics\indicator;

use mod_nextpool\analytics\course_states;

/**
 * Binary indicator: the learner has at least one Nextpool activity of the course with a kind of hint (L07).
 *
 * @package   mod_nextpool
 * @copyright 2026 eLeDia GmbH
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
abstract class learning_content extends \core_analytics\local\indicator\binary {
    /**
     * Kind of hint, a course_states constant.
     *
     * @return string
     */
    abstract protected static function kind(): string;

    /**
     * Sample data this indicator needs.
     *
     * @return string[]
     */
    public static function required_sample_data() {
        return ['course', 'user'];
    }

    /**
     * Load the states of the course once per analysis run (plan 21 task125).
     *
     * @param \core_analytics\analysable $analysable
     * @return void
     */
    public function fill_per_analysable_caches(\core_analytics\analysable $analysable) {
        course_states::prepare((int) $analysable->get_id(), static::class);
    }

    /**
     * A hint is not a good outcome: yes is shown as negative, no as fine.
     *
     * @param float $value
     * @param string|false $subtype
     * @return int
     */
    public function get_calculation_outcome($value, $subtype = false) {
        return $value == self::get_max_value() ? self::OUTCOME_NEGATIVE : self::OUTCOME_OK;
    }

    /**
     * Whether the learner has an affected activity at the end of the range.
     *
     * @param int $sampleid
     * @param string $sampleorigin
     * @param int|false $starttime
     * @param int|false $endtime
     * @return float Max value: affected, min value: not affected.
     */
    protected function calculate_sample($sampleid, $sampleorigin, $starttime = false, $endtime = false) {
        $course = $this->retrieve('course', $sampleid);
        $user = $this->retrieve('user', $sampleid);
        $affected = course_states::affected((int) $course->id, (int) $user->id, static::kind(), $endtime ?: time());
        return $affected ? self::get_max_value() : self::get_min_value();
    }
}
