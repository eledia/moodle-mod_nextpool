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
 * Backup structure step for mod_nextpool.
 *
 * @package   mod_nextpool
 * @copyright 2026 eLeDia GmbH
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Backs up the instance fields of a Nextpool activity.
 *
 * The placement (item, applied version, policy) is backed up by backup_local_nextpool_plugin;
 * learning records in local_eledia_lrs are not part of a backup (M01.AC07).
 *
 * @package   mod_nextpool
 * @copyright 2026 eLeDia GmbH
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class backup_nextpool_activity_structure_step extends backup_activity_structure_step {
    #[\Override]
    protected function define_structure() {
        $nextpool = new backup_nested_element('nextpool', ['id'], [
            'name', 'intro', 'introformat', 'playertype', 'scormpackageid', 'display', 'completionstatus', 'grademethod', 'grade',
            'scormgrademethod', 'timecreated', 'timemodified',
        ]);
        $userinfo = $this->get_setting_value('userinfo');
        $packages = new backup_nested_element('scormpackages');
        $package = new backup_nested_element('scormpackage', ['id'], ['contenthash', 'manifestjson', 'timecreated']);
        $nextpool->add_child($packages);
        $packages->add_child($package);
        $package->set_source_table('nextpool_scorm_package', ['nextpoolid' => backup::VAR_PARENTID]);
        $package->annotate_files('mod_nextpool', 'scormpackage', 'id');
        $package->annotate_files('mod_nextpool', 'scormarchive', 'id');
        $attempts = new backup_nested_element('scormattempts');
        $attempt = new backup_nested_element(
            'scormattempt',
            ['id'],
            ['userid', 'packageid', 'attemptno', 'revision', 'checkpoint', 'timecreated', 'timemodified']
        );
        $nextpool->add_child($attempts);
        $attempts->add_child($attempt);
        if ($userinfo) {
            $attempt->set_source_table('nextpool_scorm_attempt', ['nextpoolid' => backup::VAR_PARENTID]);
        }
        $attempt->annotate_ids('user', 'userid');
        // Leases and request receipts are not portable; no reusable credentials in backups.

        $nextpool->set_source_table('nextpool', ['id' => backup::VAR_ACTIVITYID]);
        $nextpool->annotate_files('mod_nextpool', 'intro', null);
        return $this->prepare_activity_structure($nextpool);
    }
}
