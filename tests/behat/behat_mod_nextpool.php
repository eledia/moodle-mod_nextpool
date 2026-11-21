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

/**
 * Behat steps for mod_nextpool.
 *
 * @package   mod_nextpool
 * @copyright 2026 eLeDia GmbH
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

// NOTE: no MOODLE_INTERNAL test here, this file may be required by behat before including /config.php.

require_once(__DIR__ . '/../../../../lib/behat/behat_base.php');

/**
 * Behat steps for mod_nextpool.
 *
 * @package   mod_nextpool
 * @copyright 2026 eLeDia GmbH
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class behat_mod_nextpool extends behat_base {
    /**
     * Take the launched package out of the player page before an accessibility check.
     *
     * The package runs in an opaque origin (CSP sandbox) that axe cannot enter, so its check of the
     * player page never returns results. The page around the package is still checked; the frame's
     * title is checked by a separate step, and the package itself is third-party content.
     *
     * @Given /^I remove the package frame from the Nextpool player$/
     */
    public function i_remove_the_package_frame_from_the_nextpool_player(): void {
        $this->require_javascript();
        $this->execute_script("document.getElementById('nextpool-player').remove();");
    }

    /**
     * Load another file of the running launch into the player frame, one the browser has not cached yet.
     *
     * Package files are cached in the browser for a long time (bug46), so a reload of the page may show
     * the frame from the browser cache; this step makes the frame ask the server.
     *
     * @Given /^the Nextpool player frame loads the package file "(?P<path_string>(?:[^"]|\\")*)"$/
     * @param string $path Path in the package.
     */
    public function the_nextpool_player_frame_loads_the_package_file(string $path): void {
        $this->require_javascript();
        $this->execute_script("var f = document.getElementById('nextpool-player');" .
            "f.src = f.src.split('?')[0].replace(/[^/]+$/, " . json_encode($path) . ");");
        $this->wait_for_pending_js();
    }

    /**
     * Let an open info page check for a newer version, as when the person returns to its tab (U-23).
     *
     * @Given /^the Nextpool info page checks for a newer version$/
     */
    public function the_nextpool_info_page_checks_for_a_newer_version(): void {
        $this->require_javascript();
        $this->execute_script("document.dispatchEvent(new Event('visibilitychange'));");
        $this->wait_for_pending_js();
    }

    /**
     * Point the placement of an activity to a version that does not exist (U-21).
     *
     * @Given /^the applied version of the nextpool activity "(?P<name_string>(?:[^"]|\\")*)" is missing$/
     * @param string $name Name of the activity.
     */
    public function the_applied_version_of_the_nextpool_activity_is_missing(string $name): void {
        global $DB;
        $instance = $DB->get_record('nextpool', ['name' => $name], 'id, course', MUST_EXIST);
        $cm = get_coursemodule_from_instance('nextpool', $instance->id, $instance->course, false, MUST_EXIST);
        $DB->set_field('local_nextpool_placement', 'appliedversionid', 0, ['cmid' => $cm->id]);
    }

    /**
     * Check that asynchronous distribution has applied the expected catalogue version.
     *
     * @Then /^the nextpool activity "(?P<name_string>(?:[^"]|\\")*)" should use catalogue version (?P<nr_number>\d+)$/
     * @param string $name Activity name.
     * @param int $nr Expected version number.
     */
    public function the_nextpool_activity_should_use_catalogue_version(string $name, int $nr): void {
        global $DB;
        $instance = $DB->get_record('nextpool', ['name' => $name], 'id, course', MUST_EXIST);
        $cm = get_coursemodule_from_instance('nextpool', $instance->id, $instance->course, false, MUST_EXIST);
        $target = \mod_nextpool\local\launcher::get_target((int) $cm->id);
        if (!$target || (int) $target->version->versionnr !== $nr) {
            throw new \Behat\Mink\Exception\ExpectationException(
                'The activity has not applied catalogue version ' . $nr,
                $this->getSession()
            );
        }
    }

    /**
     * Remove a version record of a catalogue item, as after a broken restore (bug92).
     *
     * @Given /^version (?P<nr_number>\d+) of the catalogue item "(?P<title_string>(?:[^"]|\\")*)" is gone$/
     * @param int $nr Version number.
     * @param string $title Title of the item.
     */
    public function version_of_the_catalogue_item_is_gone(int $nr, string $title): void {
        global $DB;
        $item = $DB->get_record('local_nextpool_item', ['title' => $title], 'id, contextid', MUST_EXIST);
        $versionid = $DB->get_field('local_nextpool_version', 'id', ['itemid' => $item->id, 'versionnr' => $nr], MUST_EXIST);
        // Like version_manager::delete_all_for_item(): the unpacked files go with the version (bug46).
        get_file_storage()->delete_area_files((int) $item->contextid, 'local_nextpool', 'xapipackage', (int) $versionid);
        $DB->delete_records('local_nextpool_version', ['id' => $versionid]);
    }

    /**
     * Import the SCORM fixture package into a SCORM activity, as an administrator.
     *
     * @Given /^the nextpool activity "(?P<name_string>(?:[^"]|\\")*)" has a SCORM package$/
     * @param string $name Name of the activity.
     */
    public function the_nextpool_activity_has_a_scorm_package(string $name): void {
        global $CFG, $DB, $USER;
        require_once($CFG->dirroot . '/mod/nextpool/tests/generator/lib.php');
        $instance = $DB->get_record('nextpool', ['name' => $name, 'playertype' => 'scorm2004'], 'id', MUST_EXIST);
        $previous = $USER;
        \core\session\manager::set_user(get_admin());
        try {
            $generator = \testing_util::get_data_generator()->get_plugin_generator('mod_nextpool');
            $generator->create_scorm_package((int) $instance->id);
        } finally {
            \core\session\manager::set_user($previous);
        }
    }

    /**
     * Give a Nextpool activity an ID number, so that generators of other plugins can name it (activity column).
     *
     * Placed activities have no ID number; the LRS generators find course modules by it.
     *
     * @Given /^the nextpool activity "(?P<name_string>(?:[^"]|\\")*)" has the ID number "(?P<idnumber_string>(?:[^"]|\\")*)"$/
     * @param string $name Name of the activity.
     * @param string $idnumber ID number.
     */
    public function the_nextpool_activity_has_the_id_number(string $name, string $idnumber): void {
        global $DB;
        $instance = $DB->get_record('nextpool', ['name' => $name], 'id, course', MUST_EXIST);
        $cm = get_coursemodule_from_instance('nextpool', $instance->id, $instance->course, false, MUST_EXIST);
        $DB->set_field('course_modules', 'idnumber', $idnumber, ['id' => $cm->id]);
        rebuild_course_cache((int) $instance->course, true);
    }

    /**
     * Pages of an activity for "I am on the "<activity name>" "mod_nextpool > <type>" page".
     *
     * Types: Progress (overview of the learners, M07).
     *
     * @param string $type Page type.
     * @param string $identifier Name of the activity.
     * @return moodle_url
     */
    protected function resolve_page_instance_url(string $type, string $identifier): moodle_url {
        switch (strtolower($type)) {
            case 'progress':
                $cm = $this->get_cm_by_activity_name('nextpool', $identifier);
                return new moodle_url('/mod/nextpool/progress.php', ['id' => $cm->id]);
            default:
                throw new Exception("Unrecognised page type '{$type}'.");
        }
    }
}
