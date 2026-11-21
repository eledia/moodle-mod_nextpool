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
 * Restore structure step for mod_nextpool.
 *
 * @package   mod_nextpool
 * @copyright 2026 eLeDia GmbH
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Restores the instance fields of a Nextpool activity.
 *
 * @package   mod_nextpool
 * @copyright 2026 eLeDia GmbH
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class restore_nextpool_activity_structure_step extends restore_activity_structure_step {
    /** @var stdClass[] Learner rows to validate after the authoritative package archive has been restored. */
    protected array $pendingattempts = [];

    #[\Override]
    protected function define_structure() {
        $paths = [new restore_path_element('nextpool', '/activity/nextpool')];
        $paths[] = new restore_path_element('nextpool_scormpackage', '/activity/nextpool/scormpackages/scormpackage');
        if ($this->get_setting_value('userinfo')) {
            $paths[] = new restore_path_element('nextpool_scormattempt', '/activity/nextpool/scormattempts/scormattempt');
        }
        return $this->prepare_activity_structure($paths);
    }

    /**
     * Restore a Nextpool instance.
     *
     * Backups of v1 (Nextcloud file) carry none of the player fields; they get the defaults.
     *
     * @param array $data Instance data.
     */
    protected function process_nextpool($data) {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/mod/nextpool/lib.php');
        $data = (object) $data;
        $data->playertype = $data->playertype ?? 'xapi';
        if (!in_array($data->playertype, ['xapi', 'scorm2004'], true)) {
            \mod_nextpool\local\scorm\guard::reject('restore-playertype');
        }
        $data->scormpackageid = $data->scormpackageid ?? 0;
        $data->course = $this->get_courseid();
        $timecreated = $this->apply_date_offset($data->timecreated);
        // Keep the time of the last change, as core activities do (bug62).
        $timemodified = isset($data->timemodified) ? $this->apply_date_offset($data->timemodified) : null;
        nextpool_prepare_instance_data($data);
        $data->timecreated = $timecreated;
        $data->timemodified = $timemodified ?? $data->timemodified;
        $newitemid = $DB->insert_record('nextpool', $data);
        $this->apply_activity_instance($newitemid);
    }

    /**
     * Restore an immutable package.
     * @param array $data Backup data.
     * @return void
     */
    protected function process_nextpool_scormpackage($data) {
        global $DB;
        $data = (object) $data;
        $oldid = $data->id;
        if (!is_string($data->contenthash ?? null) || !preg_match('/^[0-9a-f]{64}$/D', $data->contenthash)) {
            \mod_nextpool\local\scorm\guard::reject('restore-packagehash');
        }
        // The archive, not metadata supplied by the backup, is authoritative. Rebuilt in after_execute().
        $data->manifestjson = '{}';
        $data->nextpoolid = $this->get_new_parentid('nextpool');
        $data->timecreated = $this->apply_date_offset($data->timecreated);
        $id = $DB->insert_record('nextpool_scorm_package', $data);
        $this->set_mapping('nextpool_scormpackage', $oldid, $id, true);
    }

    /**
     * Restore learner state, but never restore a launch credential.
     * @param array $data Backup data.
     * @return void
     */
    protected function process_nextpool_scormattempt($data) {
        global $DB;
        $data = (object) $data;
        $data->nextpoolid = $this->get_new_parentid('nextpool');
        $data->userid = $this->get_mappingid('user', $data->userid);
        $data->packageid = $this->get_mappingid('nextpool_scormpackage', $data->packageid);
        $data->launchid = bin2hex(random_bytes(16));
        $data->tokenhash = '';
        $data->expires = 0;
        $data->timecreated = $this->apply_date_offset($data->timecreated);
        $data->timemodified = $this->apply_date_offset($data->timemodified);
        if (!$data->userid) {
            return;
        }
        if (
            !$data->packageid || (int) $data->attemptno < 1 || (int) $data->revision < 0
                || !is_string($data->checkpoint ?? null)
                || strlen($data->checkpoint) > \mod_nextpool\local\scorm\guard::MAX_STATE
        ) {
            \mod_nextpool\local\scorm\guard::reject('restore-attempt');
        }
        $this->pendingattempts[] = $data;
    }

    #[\Override]
    protected function after_execute() {
        global $DB;
        $id = $this->task->get_activityid();
        $oldpackage = (int) $DB->get_field('nextpool', 'scormpackageid', ['id' => $id]);
        $DB->set_field(
            'nextpool',
            'scormpackageid',
            $this->get_mappingid('nextpool_scormpackage', $oldpackage, 0),
            ['id' => $id]
        );
        // Rebuild unpacked files from the validated archive: forged unpacked backup files are never trusted.
        $this->add_related_files('mod_nextpool', 'scormarchive', 'nextpool_scormpackage');
        $fs = get_file_storage();
        $context = \context_module::instance($this->task->get_moduleid());
        $packages = $DB->get_records('nextpool_scorm_package', ['nextpoolid' => $id]);
        $module = $DB->get_record('nextpool', ['id' => $id], '*', MUST_EXIST);
        $currentpackageid = (int) $module->scormpackageid;
        // A laboratory activity can be backed up before its first package import. An unmapped positive
        // reference is not such an empty activity, even though its mapped value is also zero.
        $empty = $oldpackage === 0 && $currentpackageid === 0 && !$packages;
        if (
            $oldpackage < 0 || ($oldpackage > 0 && !$currentpackageid)
                || ($module->playertype === 'scorm2004' && !$empty && !isset($packages[$currentpackageid]))
                || ($module->playertype !== 'scorm2004' && ($packages || $currentpackageid))
        ) {
            \mod_nextpool\local\scorm\guard::reject('restore-current-package');
        }
        foreach ($packages as $package) {
            $archives = $fs->get_area_files($context->id, 'mod_nextpool', 'scormarchive', $package->id, 'id', false);
            if (count($archives) !== 1) {
                \mod_nextpool\local\scorm\guard::reject('restore-archive');
            }
            $archive = reset($archives);
            $validated = \mod_nextpool\local\scorm\package::validate_archive($archive);
            if (!hash_equals($package->contenthash, hash_file('sha256', $validated['archive']))) {
                \mod_nextpool\local\scorm\guard::reject('restore-packagehash');
            }
            $package->manifestjson = \mod_nextpool\local\scorm\guard::json((object) $validated['config']);
            $DB->set_field('nextpool_scorm_package', 'manifestjson', $package->manifestjson, ['id' => $package->id]);
            foreach ($validated['files'] as $path => $file) {
                $directory = dirname($path);
                $fs->create_file_from_pathname([
                    'contextid' => $context->id, 'component' => 'mod_nextpool', 'filearea' => 'scormpackage',
                    'itemid' => $package->id, 'filepath' => $directory === '.' ? '/' : '/' . $directory . '/',
                    'filename' => basename($path), 'license' => $archive->get_license(), 'author' => $archive->get_author(),
                ], $file);
            }
        }
        foreach ($this->pendingattempts as $data) {
            if (!isset($packages[$data->packageid])) {
                \mod_nextpool\local\scorm\guard::reject('restore-attempt-package');
            }
            $checkpoint = json_decode($data->checkpoint);
            if (json_last_error() !== JSON_ERROR_NONE) {
                \mod_nextpool\local\scorm\guard::reject('restore-checkpoint');
            }
            \mod_nextpool\local\scorm\attempt::validate_checkpoint(
                $checkpoint,
                json_decode($packages[$data->packageid]->manifestjson)
            );
            $DB->insert_record('nextpool_scorm_attempt', $data);
        }
        $this->pendingattempts = [];
        $this->add_related_files('mod_nextpool', 'intro', null);
    }
}
