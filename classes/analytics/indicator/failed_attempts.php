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
 * Linear indicator: number of failed attempts in the learning content not passed (q100 (c), p108-d).
 *
 * Only shown with the hint "not passed"; the target does not read it. The value encodes the number of failed
 * attempts since the last pass, summed over the affected activities: 0 to MAX, more than MAX counts as MAX and is
 * shown as "MAX+". The display value is the number, so Care shows "Failed attempts: 3" to trainers.
 *
 * @package   mod_nextpool
 * @copyright 2026 eLeDia GmbH
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class failed_attempts extends \core_analytics\local\indicator\linear {
    /** @var int Highest number the value tells apart. */
    public const MAX = 10;

    /**
     * Returns the name.
     *
     * @return \lang_string
     */
    public static function get_name(): \lang_string {
        return new \lang_string('indicator:failedattempts', 'mod_nextpool');
    }

    /**
     * Sample data this indicator needs.
     *
     * @return string[]
     */
    public static function required_sample_data() {
        return ['course', 'user'];
    }

    /**
     * No course mean: the number is about one learner.
     *
     * @return bool
     */
    protected static function include_averages() {
        return false;
    }

    /**
     * Load the states of the course once per analysis run.
     *
     * @param \core_analytics\analysable $analysable
     * @return void
     */
    public function fill_per_analysable_caches(\core_analytics\analysable $analysable) {
        course_states::prepare((int) $analysable->get_id(), static::class);
    }

    /**
     * Indicator value for a number of failed attempts.
     *
     * @param int $count Failed attempts.
     * @return float
     */
    public static function to_value(int $count): float {
        $count = max(0, min(self::MAX, $count));
        return round(self::get_min_value() + ($count / self::MAX) * (self::get_max_value() - self::get_min_value()), 2);
    }

    /**
     * Number of failed attempts for an indicator value.
     *
     * @param float $value Indicator value.
     * @return int
     */
    public static function to_count(float $value): int {
        $share = ($value - self::get_min_value()) / (self::get_max_value() - self::get_min_value());
        return (int) round(max(0, min(1, $share)) * self::MAX);
    }

    /**
     * The number of failed attempts, "10+" above the highest number.
     *
     * @param float $value
     * @param string|false $subtype
     * @return string
     */
    public function get_display_value($value, $subtype = false) {
        $count = self::to_count((float) $value);
        return $count >= self::MAX ? get_string('failedattempts_more', 'mod_nextpool', self::MAX) : (string) $count;
    }

    /**
     * Failed attempts are not a good outcome; none is fine.
     *
     * @param float $value
     * @param string|false $subtype
     * @return int
     */
    public function get_calculation_outcome($value, $subtype = false) {
        return self::to_count((float) $value) > 0 ? self::OUTCOME_NEGATIVE : self::OUTCOME_OK;
    }

    /**
     * Failed attempts since the last pass in the activities the learner has not passed.
     *
     * @param int $sampleid
     * @param string $sampleorigin
     * @param int|false $starttime
     * @param int|false $endtime
     * @return float
     */
    protected function calculate_sample($sampleid, $sampleorigin, $starttime = false, $endtime = false) {
        $course = $this->retrieve('course', $sampleid);
        $user = $this->retrieve('user', $sampleid);
        $affected = course_states::affected((int) $course->id, (int) $user->id, course_states::NOT_PASSED, $endtime ?: time());
        $count = 0;
        foreach ($affected as $state) {
            $count += (int) $state->failedattempts;
        }
        return self::to_value($count);
    }
}
