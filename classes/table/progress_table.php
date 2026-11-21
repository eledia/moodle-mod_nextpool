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

namespace mod_nextpool\table;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/tablelib.php');

use mod_nextpool\local\learner_state;
use mod_nextpool\local\progress_overview;

/**
 * Table of the progress of the learners in an activity (M07, p109-c).
 *
 * Rows are computed in PHP (progress_overview), so this table sorts and pages arrays rather than SQL. No download
 * (q106). Status and result are text (FR-M07-05); missing values show "–" with a text for screen readers.
 *
 * @package   mod_nextpool
 * @copyright 2026 eLeDia GmbH
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class progress_table extends \core_table\flexible_table {
    /** @var int Rows per page (p109-c). */
    public const PAGESIZE = 50;

    /** @var string String shown when there is no row: no learners, or none for the filter. */
    public string $emptystring = 'progress_nolearners';

    /**
     * Constructor.
     *
     * @param \cm_info $cm Course module.
     * @param \moodle_url $baseurl Page with the filter and group parameters.
     * @param bool $canmessage Whether the rows get a checkbox for a message to several people (p109-d).
     */
    public function __construct(
        /** @var \cm_info Course module. */
        protected \cm_info $cm,
        \moodle_url $baseurl,
        /** @var bool Whether rows can be selected for a message. */
        protected bool $canmessage
    ) {
        parent::__construct('mod_nextpool-progress-' . $cm->id);
        $columns = [];
        $headers = [];
        if ($canmessage) {
            $columns[] = 'select';
            $headers[] = \html_writer::checkbox('selectall', 1, false, \html_writer::span(
                get_string('progress_selectall', 'mod_nextpool'),
                'visually-hidden'
            ), ['id' => 'mod_nextpool-selectall-' . $cm->id, 'class' => 'mod_nextpool-selectall']);
        }
        $columns = array_merge($columns, ['fullname', 'status', 'progress', 'result', 'score', 'attempts', 'duration',
            'version', 'lastaccess']);
        $headers[] = get_string('fullnameuser');
        foreach (array_slice($columns, $canmessage ? 2 : 1) as $column) {
            $headers[] = $column === 'lastaccess' ? get_string('lastaccess') : get_string('progress_' . $column, 'mod_nextpool');
        }
        $this->define_columns($columns);
        $this->define_headers($headers);
        $this->define_baseurl($baseurl);
        $this->set_caption(get_string('progress_caption', 'mod_nextpool'), ['class' => 'visually-hidden']);
        $this->sortable(true, 'lastname', SORT_ASC);
        $this->no_sorting('select');
        $this->collapsible(false);
        $this->is_downloadable(false);
        $this->set_attribute('class', 'generaltable mod_nextpool-progress');
        $this->set_attribute('id', 'mod_nextpool-progress-' . $cm->id);
        $this->useridfield = 'id';
    }

    /**
     * Render the rows of one page: sorted by the chosen columns, paged by PAGESIZE.
     *
     * @param \stdClass[] $rows Filtered rows from progress_overview::rows().
     */
    public function out_rows(array $rows): void {
        $this->pagesize(self::PAGESIZE, count($rows));
        $this->setup();
        $rows = progress_overview::sort($rows, $this->get_sort_columns());
        foreach (array_slice($rows, (int) $this->get_page_start(), (int) $this->get_page_size()) as $row) {
            $this->add_data_keyed($this->format_row($row));
        }
        $this->finish_output();
    }

    /**
     * Checkbox for a message to several people.
     *
     * @param \stdClass $row Row.
     * @return string HTML.
     */
    public function col_select(\stdClass $row): string {
        $label = get_string('progress_select', 'mod_nextpool', fullname($row));
        return \html_writer::checkbox('userids[]', $row->id, false, \html_writer::span($label, 'visually-hidden'), [
            'id' => 'mod_nextpool-select-' . $row->id,
            'class' => 'mod_nextpool-select',
        ]);
    }

    /**
     * Status as text (FR-M07-05).
     *
     * @param \stdClass $row Row.
     * @return string Text.
     */
    public function col_status(\stdClass $row): string {
        return get_string('progress_status_' . $row->status, 'mod_nextpool');
    }

    /**
     * Progress in percent as a number, not a bar alone (plan §4.4).
     *
     * @param \stdClass $row Row.
     * @return string HTML.
     */
    public function col_progress(\stdClass $row): string {
        if ($row->progress === null) {
            return self::none($row->started ? 'progress_noprogress' : 'progress_novalue');
        }
        return get_string('percents', 'moodle', format_float($row->progress, 0));
    }

    /**
     * Result as text (FR-M07-05).
     *
     * @param \stdClass $row Row.
     * @return string Text.
     */
    public function col_result(\stdClass $row): string {
        return get_string('progress_result_' . $row->result, 'mod_nextpool');
    }

    /**
     * Score by the grade rule of the activity; "–" if the content reports none (p109-a, spec addendum 3).
     *
     * @param \stdClass $row Row.
     * @return string HTML.
     */
    public function col_score(\stdClass $row): string {
        if ($row->score === null) {
            return self::none($row->started ? 'progress_noscore' : 'progress_novalue');
        }
        return get_string('percents', 'moodle', format_float($row->score, 2, true, true));
    }

    /**
     * Number of attempts, with a link to the attempts of the person (US-M07-4).
     *
     * @param \stdClass $row Row.
     * @return string HTML.
     */
    public function col_attempts(\stdClass $row): string {
        $count = (string) $row->attempts;
        if (!$row->started) {
            return $count;
        }
        $url = new \moodle_url('/mod/nextpool/progress.php', ['id' => $this->cm->id, 'userid' => $row->id]);
        return \html_writer::link($url, $count . ' ' . \html_writer::span(
            get_string('progress_showattempts', 'mod_nextpool', fullname($row)),
            'visually-hidden'
        ));
    }

    /**
     * Learning time as h:mm, written out for screen readers (ASSUMPTION-M07-2).
     *
     * @param \stdClass $row Row.
     * @return string HTML.
     */
    public function col_duration(\stdClass $row): string {
        if (!$row->started && !$row->duration) {
            return self::none('progress_novalue');
        }
        return self::duration((int) $row->duration);
    }

    /**
     * Version number; an older one than the applied version gets a tag (p109-f, FR-M07-08).
     *
     * @param \stdClass $row Row.
     * @return string HTML.
     */
    public function col_version(\stdClass $row): string {
        if ($row->versionnr === null) {
            return self::none('progress_novalue');
        }
        return self::version((int) $row->versionnr, $row->olderversion);
    }

    /**
     * Last access to the activity (aggregate of the LRS).
     *
     * @param \stdClass $row Row.
     * @return string Text.
     */
    public function col_lastaccess(\stdClass $row): string {
        if ($row->lastaccess === null) {
            return get_string('never');
        }
        return userdate((int) $row->lastaccess, get_string('strftimedatetimeshort', 'langconfig'));
    }

    #[\Override]
    public function print_nothing_to_display() {
        echo \html_writer::div(get_string($this->emptystring, 'mod_nextpool'), 'alert alert-info');
    }

    /**
     * "–" for a missing value, with the reason for screen readers.
     *
     * @param string $reason String identifier in mod_nextpool.
     * @return string HTML.
     */
    public static function none(string $reason): string {
        return \html_writer::span('–', '', ['aria-hidden' => 'true'])
            . \html_writer::span(get_string($reason, 'mod_nextpool'), 'visually-hidden');
    }

    /**
     * Learning time as h:mm, written out for screen readers.
     *
     * @param int $seconds Seconds.
     * @return string HTML.
     */
    public static function duration(int $seconds): string {
        $minutes = intdiv(max(0, $seconds), 60);
        $short = sprintf('%d:%02d', intdiv($minutes, 60), $minutes % 60);
        $long = $minutes > 0 ? format_time($minutes * 60) : get_string('numminutes', 'moodle', 0);
        return \html_writer::span($short, '', ['aria-hidden' => 'true']) . \html_writer::span($long, 'visually-hidden');
    }

    /**
     * Version number with the tag "older" (p109-f).
     *
     * @param int $versionnr Version number.
     * @param bool $older Whether it is older than the applied version.
     * @return string HTML.
     */
    public static function version(int $versionnr, bool $older): string {
        $html = s(get_string('version', 'mod_nextpool', $versionnr));
        if ($older) {
            $hint = \html_writer::span(' ' . get_string('progress_older_sr', 'mod_nextpool'), 'visually-hidden');
            $html .= ' ' . \html_writer::span(get_string('progress_older', 'mod_nextpool') . $hint, 'badge bg-secondary');
        }
        return $html;
    }
}
