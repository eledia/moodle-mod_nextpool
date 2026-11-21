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

namespace mod_nextpool\local;

/**
 * The ways to add a Nextpool activity and the links between them (task170, q134 a).
 *
 * When both ways are open, adding the activity starts on the entry page add.php: "From the catalogue" leads to
 * the catalogue browser of the course, "Upload content" to the separate upload page. When only one way is open,
 * the form leads straight to it.
 *
 * @package   mod_nextpool
 * @copyright 2026 eLeDia GmbH
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class add_choice {
    /** @var string Way that sends the person to the catalogue browser. */
    public const WAY_CATALOGUE = upload::METHOD_CATALOGUE;
    /** @var string Way that shows the activity form for an upload. */
    public const WAY_UPLOAD = upload::METHOD_UPLOAD;
    /** @var string Way that shows the entry page with both ways. */
    public const WAY_CHOICE = 'choice';

    /**
     * Where adding a Nextpool activity starts when the form is opened without a chosen way.
     *
     * Without a storage location for direct uploads the catalogue browser, as before (it refuses people who may
     * not browse the catalogue); without the permission to browse the catalogue the upload form; otherwise the
     * entry page.
     *
     * @param int $courseid Course id.
     * @return string One of the WAY_* constants.
     */
    public static function get_start_way(int $courseid): string {
        if (!upload::is_available()) {
            return self::WAY_CATALOGUE;
        }
        return upload::can_use_catalogue($courseid) ? self::WAY_CHOICE : self::WAY_UPLOAD;
    }

    /**
     * Whether the request asks for the upload form, from the entry page or from a submitted upload form.
     *
     * @return bool
     */
    public static function is_upload_requested(): bool {
        return optional_param('addmethod', '', PARAM_ALPHA) === upload::METHOD_UPLOAD;
    }

    /**
     * The entry page with both ways.
     *
     * @param int $courseid Course id.
     * @param int $section Section number the activity is meant for.
     * @param int|null $sectionreturn Section to return to (parameter sr of course/modedit.php), null for none.
     * @param int $beforemod Course module the new activity goes before, 0 for the end of the section.
     * @return \moodle_url
     */
    public static function get_entry_url(
        int $courseid,
        int $section,
        ?int $sectionreturn = null,
        int $beforemod = 0
    ): \moodle_url {
        return new \moodle_url('/mod/nextpool/add.php', self::get_add_params($courseid, $section, $sectionreturn, $beforemod));
    }

    /**
     * The separate upload page, which skips the entry page.
     *
     * @param int $courseid Course id.
     * @param int $section Section number the activity is meant for.
     * @param int|null $sectionreturn Section to return to, null for none.
     * @param int $beforemod Course module the new activity goes before, 0 for the end of the section.
     * @return \moodle_url
     */
    public static function get_upload_url(
        int $courseid,
        int $section,
        ?int $sectionreturn = null,
        int $beforemod = 0
    ): \moodle_url {
        return new \moodle_url(
            '/mod/nextpool/upload.php',
            self::get_add_params($courseid, $section, $sectionreturn, $beforemod)
        );
    }

    /**
     * The catalogue browser of the course, with the section the activity was meant for.
     *
     * @param int $courseid Course id.
     * @param int|null $section Section number, null for none.
     * @return \moodle_url
     */
    public static function get_catalogue_url(int $courseid, ?int $section = null): \moodle_url {
        $params = ['courseid' => $courseid];
        if ($section !== null) {
            $params['section'] = $section;
        }
        return new \moodle_url('/local/nextpool/catalogue.php', $params);
    }

    /**
     * Parameters of adding an activity that core expects back.
     *
     * @param int $courseid Course id.
     * @param int $section Section number.
     * @param int|null $sectionreturn Section to return to, null for none.
     * @param int $beforemod Course module the new activity goes before.
     * @return array
     */
    private static function get_add_params(int $courseid, int $section, ?int $sectionreturn, int $beforemod): array {
        $params = ['course' => $courseid, 'section' => $section];
        if ($sectionreturn !== null && $sectionreturn >= 0) {
            $params['sr'] = $sectionreturn;
        }
        if ($beforemod > 0) {
            $params['beforemod'] = $beforemod;
        }
        return $params;
    }
}
