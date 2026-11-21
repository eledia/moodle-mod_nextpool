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
 * Database upgrade steps for mod_nextpool.
 *
 * @package   mod_nextpool
 * @copyright 2026 eLeDia GmbH
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Upgrade the mod_nextpool database schema.
 *
 * @param int $oldversion The version we are upgrading from.
 * @return bool Always true on success.
 */
function xmldb_nextpool_upgrade($oldversion) {
    global $CFG, $DB;
    $dbman = $DB->get_manager();

    if ($oldversion < 2026081300) {
        // Settings-only release: no database schema change is required.
        upgrade_mod_savepoint(true, 2026081300, 'nextpool');
    }

    if ($oldversion < 2026110100) {
        // Version 2.0.0 is the xAPI player (M01-M04). Activities of concept v1 are not migrated (q10):
        // stop before anything is dropped, so their Nextcloud references are not lost.
        $count = $DB->count_records('nextpool');
        if ($count > 0) {
            throw new moodle_exception('error_upgradev1instances', 'mod_nextpool', '', $count);
        }

        $table = new xmldb_table('nextpool');
        $v1fields = ['mode', 'ncfileid', 'ncpath', 'ncfilename', 'pinnedversion', 'pinnedlabel', 'lastetag', 'lastknownmtime'];
        foreach ($v1fields as $name) {
            $field = new xmldb_field($name);
            if ($dbman->field_exists($table, $field)) {
                $dbman->drop_field($table, $field);
            }
        }
        $newfields = [
            new xmldb_field('display', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL, null, 'embed', 'introformat'),
            new xmldb_field('completionstatus', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL, null, 'completedorpassed', 'display'),
            new xmldb_field('grademethod', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL, null, 'highest', 'completionstatus'),
            new xmldb_field('grade', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '100', 'grademethod'),
        ];
        foreach ($newfields as $field) {
            if (!$dbman->field_exists($table, $field)) {
                $dbman->add_field($table, $field);
            }
        }

        $comments = new xmldb_table('nextpool_comments');
        if ($dbman->table_exists($comments)) {
            $dbman->drop_table($comments);
        }

        // Nextcloud settings of v1, including the app password. Message provider, cache and task
        // definitions that no longer exist are removed by core after the upgrade.
        foreach (['authmode', 'serverurl', 'username', 'apppassword', 'issuerid'] as $name) {
            unset_config($name, 'mod_nextpool');
        }

        upgrade_mod_savepoint(true, 2026110100, 'nextpool');
    }

    if ($oldversion < 2026110200) {
        $table = new xmldb_table('nextpool');
        foreach (
            [
            new xmldb_field('playertype', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL, null, 'xapi'),
            new xmldb_field('scormpackageid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0'),
            ] as $field
        ) {
            if (!$dbman->field_exists($table, $field)) {
                $dbman->add_field($table, $field);
            }
        }
        // Empty pre-xAPI lab installations may already have the field with a legacy default.
        $dbman->change_field_default(
            $table,
            new xmldb_field('playertype', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL, null, 'xapi')
        );
        upgrade_mod_savepoint(true, 2026110200, 'nextpool');
    }
    if ($oldversion < 2026110201) {
        $table = new xmldb_table('nextpool_scorm_package');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('nextpoolid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('contenthash', XMLDB_TYPE_CHAR, '64', null, XMLDB_NOTNULL, null, null);
        $table->add_field('manifestjson', XMLDB_TYPE_TEXT, null, null, XMLDB_NOTNULL, null, null);
        $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_key('nextpoolid', XMLDB_KEY_FOREIGN, ['nextpoolid'], 'nextpool', ['id']);
        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }
        upgrade_mod_savepoint(true, 2026110201, 'nextpool');
    }
    if ($oldversion < 2026110202) {
        $table = new xmldb_table('nextpool_scorm_attempt');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('nextpoolid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('packageid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('attemptno', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('revision', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('checkpoint', XMLDB_TYPE_TEXT, null, null, XMLDB_NOTNULL, null, null);
        $table->add_field('launchid', XMLDB_TYPE_CHAR, '32', null, XMLDB_NOTNULL, null, null);
        $table->add_field('tokenhash', XMLDB_TYPE_CHAR, '64', null, XMLDB_NOTNULL, null, null);
        $table->add_field('expires', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_key('nextpoolid', XMLDB_KEY_FOREIGN, ['nextpoolid'], 'nextpool', ['id']);
        $table->add_key('userid', XMLDB_KEY_FOREIGN, ['userid'], 'user', ['id']);
        $table->add_key('packageid', XMLDB_KEY_FOREIGN, ['packageid'], 'nextpool_scorm_package', ['id']);
        $table->add_key('attemptnumber', XMLDB_KEY_UNIQUE, ['nextpoolid', 'userid', 'attemptno']);
        $table->add_key('launch', XMLDB_KEY_UNIQUE, ['launchid']);
        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }
        upgrade_mod_savepoint(true, 2026110202, 'nextpool');
    }
    if ($oldversion < 2026110203) {
        $table = new xmldb_table('nextpool_scorm_receipt');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('attemptid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('requestid', XMLDB_TYPE_CHAR, '36', null, XMLDB_NOTNULL, null, null);
        $table->add_field('payloadhash', XMLDB_TYPE_CHAR, '64', null, XMLDB_NOTNULL, null, null);
        $table->add_field('revision', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_key('attemptid', XMLDB_KEY_FOREIGN, ['attemptid'], 'nextpool_scorm_attempt', ['id']);
        $table->add_key('request', XMLDB_KEY_UNIQUE, ['attemptid', 'requestid']);
        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }
        upgrade_mod_savepoint(true, 2026110203, 'nextpool');
    }
    if ($oldversion < 2026110900) {
        // SCORM result rules (q41): grading rule per activity, default last terminated attempt.
        $table = new xmldb_table('nextpool');
        $field = new xmldb_field('scormgrademethod', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL, null, 'latest', 'scormpackageid');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        // SCORM grade items used -100 to 100; they now use 0 to the maximum grade like xAPI activities.
        // Recalculate the grades of the learners from their attempts with the new rules.
        require_once($CFG->dirroot . '/mod/nextpool/lib.php');
        $instances = $DB->get_records('nextpool', ['playertype' => 'scorm2004']);
        foreach ($instances as $nextpool) {
            $cm = get_coursemodule_from_instance('nextpool', $nextpool->id, $nextpool->course);
            $nextpool->cmidnumber = $cm ? $cm->idnumber : '';
            nextpool_grade_item_update($nextpool);
            nextpool_update_grades($nextpool);
        }
        upgrade_mod_savepoint(true, 2026110900, 'nextpool');
    }
    if ($oldversion < 2026111510) {
        // Packages unpacked before bug238 had no owner. In the system and course category contexts core's H5P player
        // showed an .h5p file in them to anybody and installed the libraries in it. They get the guest user as owner,
        // and contents core already deployed from them are removed. The savepoint follows only when both parts are
        // done; a resumed upgrade finishes the job.
        $removed = \local_nextpool\local\h5p_guard::secure_area(
            'local_nextpool',
            \local_nextpool\local\version_manager::FILEAREA_XAPIPACKAGE
        );
        \local_nextpool\local\h5p_guard::report_removed('mod_nextpool', $removed, 'unpacked Nextpool xAPI packages', 'bug238');
        upgrade_mod_savepoint(true, 2026111510, 'nextpool');
    }
    return true;
}
