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

namespace mod_nextpool\output;

use mod_nextpool\local\progress_overview;

/**
 * Summary of the progress of the learners: "12 of 20 started · 8 completed · 6 passed" (US-M07-1, M07.AC01).
 *
 * Shown on the progress page and, with a link to it, on the info page of the activity for people who may see the
 * progress (p109-e).
 *
 * @package   mod_nextpool
 * @copyright 2026 eLeDia GmbH
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class progress_summary implements \renderable, \templatable {
    /**
     * Constructor.
     *
     * @param \stdClass $summary Counts from progress_overview::summary().
     * @param \moodle_url|null $url Link to the progress page, null on the page itself.
     */
    public function __construct(
        /** @var \stdClass Counts. */
        protected \stdClass $summary,
        /** @var \moodle_url|null Link to the progress page. */
        protected ?\moodle_url $url = null
    ) {
    }

    /**
     * Summary of the learners the current user sees in the activity, linked to the progress page.
     *
     * @param \cm_info $cm Course module of a Nextpool activity.
     * @return self|null Null if the user may not see the progress (FR-M07-01).
     */
    public static function for_view(\cm_info $cm): ?self {
        if (!progress_overview::can_view($cm)) {
            return null;
        }
        $rows = progress_overview::rows($cm, progress_overview::visible_group($cm));
        return new self(
            progress_overview::summary($rows),
            new \moodle_url('/mod/nextpool/progress.php', ['id' => $cm->id])
        );
    }

    #[\Override]
    public function export_for_template(\renderer_base $output): array {
        return [
            'text' => get_string('progress_summary', 'mod_nextpool', $this->summary),
            'url' => $this->url ? $this->url->out(false) : null,
            'nodata' => $this->summary->total > 0 && $this->summary->started === 0,
        ];
    }
}
