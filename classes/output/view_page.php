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

use local_nextpool\local\item_manager;
use local_nextpool\local\license_info;
use local_nextpool\local\version_manager;
use mod_nextpool\local\launcher;
use mod_nextpool\local\rules;

/**
 * Info page of a Nextpool activity (plan §6.1, M04).
 *
 * Order: start button with licence ("All rights reserved", also without a licence, as © icon only, task169)
 * and (for teachers) version as small tags, own progress as steps and grade ring, then for teachers the
 * changelog and a waiting version. Authors are named only where the licence asks for attribution
 * (Creative Commons).
 *
 * @package   mod_nextpool
 * @copyright 2026 eLeDia GmbH
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class view_page implements \renderable, \templatable {
    /**
     * Constructor.
     *
     * @param \cm_info $cm Course module.
     * @param \stdClass $nextpool Instance record.
     * @param \stdClass|null $target Placement, item and version (launcher::get_target()), null if unavailable.
     * @param array|null $status Own progress of the viewer (results::get_status()), null to leave it out.
     * @param array|null $cmi5 For a cmi5 package: units (template data of cmi5_units, for several units) or unit
     *     (the only unit: window, host); null for TinCan.
     */
    public function __construct(
        /** @var \cm_info Course module. */
        protected \cm_info $cm,
        /** @var \stdClass Instance record. */
        protected \stdClass $nextpool,
        /** @var \stdClass|null Placement, item and version. */
        protected ?\stdClass $target,
        /** @var array|null Own progress of the viewer. */
        protected ?array $status = null,
        /** @var array|null cmi5 units or the only unit. */
        protected ?array $cmi5 = null
    ) {
    }

    #[\Override]
    public function export_for_template(\renderer_base $output): array {
        global $CFG;
        $context = \context_module::instance($this->cm->id);
        if ($this->target === null) {
            return ['unavailable' => true, 'remedy' => $this->get_remedy($context),
                'learnerremedy' => !has_capability('moodle/course:manageactivities', $context)];
        }
        $item = $this->target->item;
        $version = $this->target->version;
        $placement = $this->target->placement;

        require_once($CFG->libdir . '/licenselib.php');
        // Without a licence (empty or "unknown") "All rights reserved" applies, shown as © icon only (task169, display
        // only: q133); other licences stay a tag with their name.
        $allrightsreserved = license_info::is_all_rights_reserved($item->license);
        $license = $allrightsreserved ? null : \license_manager::get_license_by_shortname((string) $item->license);
        $viewversion = has_capability('mod/nextpool:viewversion', $context);
        $data = [
            'unavailable' => false,
            'launchurl' => (new \moodle_url('/mod/nextpool/launch.php'))->out(false),
            'cmid' => $this->cm->id,
            'sesskey' => sesskey(),
            'window' => $this->cmi5['unit']['window'] ?? ($this->nextpool->display === rules::DISPLAY_WINDOW),
            // A cmi5 package with several units lists them with their own start buttons (M09, task228).
            'cmi5units' => $this->cmi5['units'] ?? null,
            'externalhost' => $this->cmi5['unit']['host'] ?? null,
            'status' => $this->status,
            // The activity header of core already shows the activity description, which the placement fills with the
            // catalogue description. Show the catalogue description only when the activity has none of its own, so
            // learners do not read the same text twice.
            'description' => trim((string) $item->description) !== '' && html_is_blank((string) ($this->nextpool->intro ?? ''))
                ? format_text($item->description, (int) $item->descriptionformat, ['context' => $context]) : null,
            'duration' => !empty($item->duration) ? format_time((int) $item->duration) : null,
            'allrightsreserved' => $allrightsreserved ? [
                'icon' => $output->pix_icon('i/copyright', '', 'local_nextpool', ['class' => 'm-0']),
                'label' => get_string('licensevalue', 'mod_nextpool', license_info::full_name($item->license)),
            ] : null,
            'license' => $license ? format_string($license->fullname) : s($item->license),
            'licenseurl' => $license && !empty($license->source) ? $license->source : null,
            // Creative Commons licences require attribution; otherwise the authors stay off the learner page.
            'attribution' => !$allrightsreserved && str_starts_with((string) $item->license, 'cc')
                ? $this->get_attribution((int) $item->id) : null,
            'viewversion' => $viewversion,
            // Applied version shown on this page: in window mode the page stays open and may get stale (U-23).
            'appliedversionkey' => \mod_nextpool\local\version_token::for_version((int) $this->cm->id, (int) $version->id),
            'viewurl' => (new \moodle_url('/mod/nextpool/view.php', ['id' => $this->cm->id]))->out(false),
        ];
        if ($data['viewversion']) {
            $data['versionnr'] = (int) $version->versionnr;
            $data['versionlabel'] = $version->label !== null && $version->label !== '' ? format_string($version->label) : null;
            $data['changelog'] = trim((string) $version->changelog) !== ''
                ? format_text($version->changelog, (int) $version->changelogformat, ['context' => $context])
                : null;
            if (!empty($placement->pendingversionid)) {
                $pending = version_manager::get((int) $placement->pendingversionid);
                $data['pending'] = [
                    'versionnr' => (int) $pending->versionnr,
                    'url' => (new \moodle_url('/local/nextpool/placements.php', ['courseid' => $this->cm->course]))->out(false),
                ];
            }
        }
        return $data;
    }

    /**
     * Cause and remedy of missing content for people who manage the activity (U-21, like bug83).
     *
     * Learners receive a separate general next step without management details.
     *
     * @param \context_module $context Context of the activity.
     * @return array|null reason (text), url and label of the remedy; null for learners or if nothing is missing.
     */
    protected function get_remedy(\context_module $context): ?array {
        if (!has_capability('moodle/course:manageactivities', $context)) {
            return null;
        }
        $reason = launcher::get_unavailable_reason((int) $this->cm->id);
        if ($reason === null) {
            return null;
        }
        $courseid = (int) $this->cm->course;
        if ($reason === 'versionmissing') {
            $url = new \moodle_url('/local/nextpool/placements.php', ['courseid' => $courseid]);
            $label = get_string('remedy_placements', 'mod_nextpool');
        } else {
            $url = new \moodle_url('/local/nextpool/catalogue.php', ['courseid' => $courseid]);
            $label = get_string('remedy_catalogue', 'mod_nextpool');
        }
        return [
            'reason' => get_string('unavailable_' . $reason, 'mod_nextpool'),
            'url' => $url->out(false),
            'label' => $label,
        ];
    }

    /**
     * Author names of an item in their order, escaped and joined for the licence tag.
     *
     * The names come from local_nextpool, which resolves them the same way for files copied into
     * courses (bug63, Q-13).
     *
     * @param int $itemid Item id.
     * @return string|null Names (with role in brackets), null without authors.
     */
    protected function get_attribution(int $itemid): ?string {
        $names = array_map(
            static fn(array $author): string => s($author['name'])
                . ($author['role'] !== null ? ' (' . s($author['role']) . ')' : ''),
            item_manager::get_author_names($itemid)
        );
        return $names ? implode(', ', $names) : null;
    }
}
