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
 * Static target about the Nextpool learning content of a learner in a course (L07, p108-b).
 *
 * Based on assumptions like core's access targets and Care's own targets: no training, a prediction whenever the
 * indicator says so, one sample per enrolment, so one hint per learner and course (FR-L07-03). LernHive Care
 * reads it like every other enrolment-based model.
 *
 * @package   mod_nextpool
 * @copyright 2026 eLeDia GmbH
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
abstract class learning_content extends \core_course\analytics\target\course_enrolments {
    /**
     * Indicator class the target reads.
     *
     * @return string
     */
    abstract protected static function indicator(): string;

    /**
     * Kind of hint, a course_states constant.
     *
     * @return string
     */
    abstract public static function kind(): string;

    /**
     * No machine learning backend is needed (FR-L07-08).
     *
     * @return bool
     */
    public static function based_on_assumptions() {
        return true;
    }

    /**
     * Only past ranges, like core's "no recent accesses".
     *
     * @param \core_analytics\local\time_splitting\base $timesplitting
     * @return bool
     */
    public function can_use_timesplitting(\core_analytics\local\time_splitting\base $timesplitting): bool {
        return $timesplitting instanceof \core_analytics\local\time_splitting\past_periodic;
    }

    /**
     * Started, visible, unfinished courses with students and Nextpool content with learning data; no end date needed.
     *
     * @param \core_analytics\analysable $course
     * @param bool $fortraining
     * @return true|string
     */
    public function is_valid_analysable(\core_analytics\analysable $course, $fortraining = true) {
        if (!$course->was_started()) {
            return get_string('coursenotyetstarted', 'course');
        }
        if (!$this->students = $course->get_students()) {
            return get_string('nocoursestudents', 'course');
        }
        if (!$fortraining && !$course->get_course_data()->visible) {
            return get_string('hiddenfromstudents');
        }
        if (!$fortraining && $course->is_finished()) {
            return get_string('coursealreadyfinished', 'course');
        }
        if (!course_states::has_content((int) $course->get_id())) {
            return get_string('analytics_nocontent', 'mod_nextpool');
        }
        return true;
    }

    /**
     * 1 when the learner has an affected activity at the end of the range, else 0.
     *
     * @param int $sampleid
     * @param \core_analytics\analysable $analysable
     * @param int|false $starttime
     * @param int|false $endtime
     * @return float|null
     */
    protected function calculate_sample($sampleid, \core_analytics\analysable $analysable, $starttime = false, $endtime = false) {
        if (!$this->enrolment_active_during_analysis_time($sampleid, $starttime, $endtime)) {
            return null;
        }
        $indicator = static::indicator();
        // Indicator values are keyed by the feature header, the class name with a leading backslash.
        $value = $this->retrieve('\\' . ltrim($indicator, '\\'), $sampleid);
        return $value == $indicator::get_max_value() ? 1 : 0;
    }
}
