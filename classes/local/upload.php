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

use local_nextpool\local\direct_upload;
use local_nextpool\local\item_manager;
use local_nextpool\local\placement_manager;
use local_nextpool\local\source\manager as source_manager;
use local_nextpool\local\source\source_exception;
use local_nextpool\local\version_manager;

/**
 * Activity form way "Upload a package" (M06 task78d, TD-406) and new versions of an uploaded package
 * (task78e, TD-407).
 *
 * Reads the package from the draft area of the file picker, checks it and hands it to the service
 * {@see direct_upload} of local_nextpool, which creates item, file, published version and placement, or adds
 * and applies a new version.
 *
 * @package   mod_nextpool
 * @copyright 2026 eLeDia GmbH
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class upload {
    /** @var string Form way: choose content from the catalogue. */
    public const METHOD_CATALOGUE = 'catalogue';
    /** @var string Form way: upload a package. */
    public const METHOD_UPLOAD = 'upload';

    /**
     * Whether new activities can be created by uploading a package: a storage location for direct uploads exists.
     *
     * The permission to add the activity is checked by core (q51: no capability of its own).
     *
     * @return bool
     */
    public static function is_available(): bool {
        return direct_upload::get_sourceid() > 0;
    }

    /**
     * Whether a user may open the catalogue in a course (the catalogue way of the form).
     *
     * @param int $courseid Course id.
     * @param int $userid User id, 0 for the current user.
     * @return bool
     */
    public static function can_use_catalogue(int $courseid, int $userid = 0): bool {
        return has_capability('local/nextpool:viewcatalogue', \context_course::instance($courseid), $userid ?: null);
    }

    /**
     * The package in the draft area of the file picker.
     *
     * @param int $draftitemid Draft item id of the file picker.
     * @param int $userid Owner of the draft area, 0 for the current user.
     * @return \stored_file|null Null if no file was chosen.
     */
    public static function get_draft_file(int $draftitemid, int $userid = 0): ?\stored_file {
        global $USER;
        if ($draftitemid <= 0) {
            return null;
        }
        $context = \context_user::instance($userid ?: (int) $USER->id);
        $files = get_file_storage()->get_area_files($context->id, 'user', 'draft', $draftitemid, 'id DESC', false);
        return $files ? reset($files) : null;
    }

    /**
     * Check a chosen package with the rules of the catalogue import (M06.AC03).
     *
     * @param \stored_file $file The package.
     * @return array Launch data, see {@see package::validate()}.
     * @throws \moodle_exception With the reason if the package is not valid.
     */
    public static function check(\stored_file $file): array {
        return package::validate($file);
    }

    /**
     * Check that the storage location for direct uploads can be reached, before anything is created.
     *
     * @return string|null Null if it can, otherwise the reason for the teacher.
     */
    public static function check_storage_location(): ?string {
        try {
            $source = direct_upload::get_source();
            if ($source === null) {
                return get_string('error_nouploadsource', 'local_nextpool');
            }
            $source->test_connection();
        } catch (source_exception $e) {
            return $e->getMessage();
        }
        return null;
    }

    /**
     * Authors of the new item from the form field: the uploading user while the field holds their name (q53),
     * otherwise the name as free text.
     *
     * @param string $author Value of the field.
     * @param \stdClass $user Uploading user.
     * @return array Authors as for item_manager::create().
     */
    public static function get_authors(string $author, \stdClass $user): array {
        $author = trim($author);
        if ($author === '' || $author === fullname($user)) {
            return [['userid' => (int) $user->id]];
        }
        return [['name' => \core_text::substr($author, 0, 255)]];
    }

    /**
     * Description of the activity from tincan.xml, as HTML for the editor.
     *
     * @param string $description Plain text from the package.
     * @return string
     */
    public static function description_to_html(string $description): string {
        $description = trim($description);
        return $description === '' ? '' : '<p>' . nl2br(s($description)) . '</p>';
    }

    /**
     * The uploaded catalogue item behind an activity: placed on an item that was uploaded from a course.
     *
     * Activities with a catalogue item that came from the catalogue return null: the form shows no section
     * "Package" for them (TD-407).
     *
     * @param \cm_info $cm Course module.
     * @return \stdClass|null Item record.
     */
    public static function get_uploaded_item(\cm_info $cm): ?\stdClass {
        $placement = placement_manager::get_by_cmid((int) $cm->id);
        if ($placement === null) {
            return null;
        }
        $item = item_manager::get((int) $placement->itemid);
        if (empty($item->origincourseid) || $item->type !== direct_upload::TYPE) {
            return null;
        }
        return $item;
    }

    /**
     * Where teachers propose a new version once uploading is locked (M06.AC08, F07.AC09).
     *
     * The proposal page of the catalogue ({@see \local_nextpool\api::get_propose_url()}, F07 task82), if the user may
     * propose new versions in the course and the item is available there.
     *
     * @param \cm_info $cm Course module.
     * @return \moodle_url|null Null if the user cannot propose a new version.
     */
    public static function get_propose_url(\cm_info $cm): ?\moodle_url {
        return \local_nextpool\api::get_propose_url((int) $cm->id);
    }

    /**
     * The version applied in an activity and its xAPI activity id.
     *
     * @param \cm_info $cm Course module with a placement.
     * @return array{version:\stdClass,activityid:?string} Activity id null if the applied package cannot be read.
     */
    public static function get_applied(\cm_info $cm): array {
        $placement = placement_manager::get_by_cmid((int) $cm->id);
        if ($placement === null) {
            throw new \moodle_exception('error_placementgone', 'local_nextpool');
        }
        $item = item_manager::get((int) $placement->itemid);
        $version = version_manager::get((int) $placement->appliedversionid);
        $manifest = package::get_manifest($item, $version);
        if ($manifest === null) {
            try {
                $manifest = package::validate(package::get_snapshot($version));
            } catch (\moodle_exception $e) {
                $manifest = null;
            }
        }
        return ['version' => $version, 'activityid' => $manifest['activityid'] ?? null];
    }

    /**
     * Check a new version of an uploaded package before it is saved (M06.AC06, AC07).
     *
     * @param \cm_info $cm Course module.
     * @param \stored_file $file The new package.
     * @return array Launch data of the new package plus previousactivityid (null if unknown) and activitychanged.
     * @throws \moodle_exception If uploading is locked, the package is not valid or unchanged, or the storage
     *     location of the item cannot be reached.
     */
    public static function check_new_version(\cm_info $cm, \stored_file $file): array {
        if (!direct_upload::can_upload($cm)) {
            throw new \moodle_exception('error_uploadnotallowed', 'local_nextpool');
        }
        $manifest = self::check($file);
        $item = self::get_uploaded_item($cm);
        $latest = version_manager::get_latest((int) $item->id);
        if ($latest && $latest->contenthash === $file->get_contenthash() && $latest->filename === $file->get_filename()) {
            throw new \moodle_exception('error_unchanged', 'local_nextpool');
        }
        source_manager::get((int) $item->sourceid)->test_connection();
        $previous = self::get_applied($cm)['activityid'];
        $manifest['previousactivityid'] = $previous;
        $manifest['activitychanged'] = $previous !== null && $previous !== $manifest['activityid'];
        return $manifest;
    }

    /**
     * Save a new version from the activity form: published at once and applied to the activity (TD-407).
     *
     * Checks the rule of {@see direct_upload::can_upload()} again on the server, so a forged request cannot
     * upload into an item that is available outside the course.
     *
     * @param \stdClass $data Form data with newpackage, optional changelog_editor and confirmactivitychange.
     * @param \cm_info $cm Course module.
     * @return \stdClass|null The placement with the new version applied, null if no file was chosen.
     * @throws \moodle_exception If uploading is locked, the package is not valid or unchanged, the storage location
     *     fails or the activity id changed without confirmation.
     */
    public static function add_version_from_form(\stdClass $data, \cm_info $cm): ?\stdClass {
        global $USER;
        $file = self::get_draft_file((int) ($data->newpackage ?? 0));
        if ($file === null) {
            return null;
        }
        $placement = placement_manager::get_by_cmid((int) $cm->id);
        if ($placement === null || !direct_upload::can_upload($cm)) {
            throw new \moodle_exception('error_uploadnotallowed', 'local_nextpool');
        }
        $zipfile = make_request_directory() . '/package.zip';
        $file->copy_content_to($zipfile);
        $changelog = $data->changelog_editor ?? null;
        $text = is_array($changelog) ? trim((string) ($changelog['text'] ?? '')) : '';
        return direct_upload::add_version(
            (int) $placement->id,
            $zipfile,
            $file->get_filename(),
            !empty($data->confirmactivitychange),
            (int) $USER->id,
            (object) [
                'changelog' => trim(strip_tags($text)) === '' ? null : $text,
                'changelogformat' => (int) ($changelog['format'] ?? FORMAT_HTML),
            ]
        );
    }
}
