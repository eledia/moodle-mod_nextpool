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
 * Privacy Subsystem implementation for mod_nextpool.
 *
 * @package   mod_nextpool
 * @copyright 2026 eLeDia GmbH
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_nextpool\privacy;

use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\transform;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;

/**
 * Privacy provider for SCORM attempts and configured content hosts.
 *
 * @package   mod_nextpool
 * @copyright 2026 eLeDia GmbH
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class provider implements
    \core_privacy\local\metadata\provider,
    \core_privacy\local\request\core_userlist_provider,
    \core_privacy\local\request\plugin\provider {
    #[\Override]
    public static function get_metadata(collection $collection): collection {
        $collection->add_database_table('nextpool_scorm_attempt', [
            'userid' => 'privacy:metadata:scorm:userid',
            'checkpoint' => 'privacy:metadata:scorm:checkpoint',
            'tokenhash' => 'privacy:metadata:scorm:lease',
            'launchid' => 'privacy:metadata:scorm:lease',
            'expires' => 'privacy:metadata:scorm:lease',
            'timecreated' => 'privacy:metadata:scorm:receipt',
            'timemodified' => 'privacy:metadata:scorm:receipt',
        ], 'privacy:metadata:scorm');
        $collection->add_database_table('nextpool_scorm_receipt', [
            'attemptid' => 'privacy:metadata:scorm:userid',
            'requestid' => 'privacy:metadata:scorm:receipt',
            'payloadhash' => 'privacy:metadata:scorm:receipt',
            'revision' => 'privacy:metadata:scorm:receipt',
            'timecreated' => 'privacy:metadata:scorm:receipt',
        ], 'privacy:metadata:scorm');
        // The xAPI player writes grades and completion to core from the learning records of local_eledia_lrs,
        // which declares, exports and deletes those records itself (bug44).
        $collection->add_subsystem_link('core_grades', [], 'privacy:metadata:core_grades');
        $collection->add_subsystem_link('core_completion', [], 'privacy:metadata:core_completion');
        // Learning hints for LernHive Care (L07): calculated and stored by core analytics, exported and deleted there.
        $collection->add_subsystem_link('core_analytics', [], 'privacy:metadata:core_analytics');
        $collection->add_external_location_link('scormcontent', [
            'checkpoint' => 'privacy:metadata:scorm:checkpoint',
        ], 'privacy:metadata:scorm:contenthost');
        // External cmi5 units load from addresses an administrator allowed (q207); the unit receives these.
        $collection->add_external_location_link('cmi5externalunit', [
            'actor' => 'privacy:metadata:cmi5external:actor',
            'registration' => 'privacy:metadata:cmi5external:registration',
            'session' => 'privacy:metadata:cmi5external:session',
            'learningrecords' => 'privacy:metadata:cmi5external:learningrecords',
        ], 'privacy:metadata:cmi5external');
        return $collection;
    }

    #[\Override]
    public static function get_contexts_for_userid(int $userid): contextlist {
        $contextlist = new contextlist();
        $contextlist->add_from_sql("SELECT ctx.id
              FROM {context} ctx
              JOIN {course_modules} cm ON cm.id = ctx.instanceid AND ctx.contextlevel = :level
              JOIN {modules} m ON m.id = cm.module AND m.name = :name
              JOIN {nextpool_scorm_attempt} a ON a.nextpoolid = cm.instance
             WHERE a.userid = :userid", ['level' => CONTEXT_MODULE, 'name' => 'nextpool', 'userid' => $userid]);
        return $contextlist;
    }

    #[\Override]
    public static function get_users_in_context(userlist $userlist): void {
        $context = $userlist->get_context();
        if (!$context instanceof \context_module) {
            return;
        }
        $params = ['instanceid' => $context->instanceid, 'modname' => 'nextpool'];
        $sql = "SELECT c.userid
                  FROM {nextpool_scorm_attempt} c
                  JOIN {nextpool} np ON np.id = c.nextpoolid
                  JOIN {course_modules} cm ON cm.instance = np.id
                  JOIN {modules} m ON m.id = cm.module AND m.name = :modname
                 WHERE cm.id = :instanceid";
        $userlist->add_from_sql('userid', $sql, $params);
    }

    #[\Override]
    public static function export_user_data(approved_contextlist $contextlist): void {
        global $DB;
        $user = $contextlist->get_user();

        foreach ($contextlist->get_contexts() as $context) {
            if (!$context instanceof \context_module) {
                continue;
            }
            $cm = get_coursemodule_from_id('nextpool', $context->instanceid);
            if (!$cm) {
                continue;
            }
            $attempts = $DB->get_records(
                'nextpool_scorm_attempt',
                ['nextpoolid' => $cm->instance, 'userid' => $user->id],
                'attemptno'
            );
            if ($attempts) {
                $export = [];
                foreach ($attempts as $attempt) {
                    // Never export reusable credentials; the checkpoint and receipts are the learner data.
                    $export[] = (object) [
                        'attemptno' => $attempt->attemptno,
                        'packageid' => $attempt->packageid,
                        'revision' => $attempt->revision,
                        'checkpoint' => json_decode($attempt->checkpoint),
                        'timecreated' => transform::datetime($attempt->timecreated),
                        'timemodified' => transform::datetime($attempt->timemodified),
                        'receipts' => array_values($DB->get_records(
                            'nextpool_scorm_receipt',
                            ['attemptid' => $attempt->id],
                            'revision',
                            'requestid, payloadhash, revision, timecreated'
                        )),
                    ];
                }
                writer::with_context($context)->export_data(
                    [get_string('scormdata', 'mod_nextpool')],
                    (object) ['attempts' => $export]
                );
            }
        }
    }

    #[\Override]
    public static function delete_data_for_all_users_in_context(\context $context): void {
        global $DB;
        if (!$context instanceof \context_module) {
            return;
        }
        $cm = get_coursemodule_from_id('nextpool', $context->instanceid);
        if (!$cm) {
            return;
        }
        \mod_nextpool\local\scorm\attempt::delete((int) $cm->instance);
    }

    #[\Override]
    public static function delete_data_for_user(approved_contextlist $contextlist): void {
        global $DB;
        $userid = $contextlist->get_user()->id;

        foreach ($contextlist->get_contexts() as $context) {
            if (!$context instanceof \context_module) {
                continue;
            }
            $cm = get_coursemodule_from_id('nextpool', $context->instanceid);
            if (!$cm) {
                continue;
            }
            self::delete_user_attempts($cm->instance, [$userid]);
        }
    }

    #[\Override]
    public static function delete_data_for_users(approved_userlist $userlist): void {
        $context = $userlist->get_context();
        if (!$context instanceof \context_module) {
            return;
        }
        $cm = get_coursemodule_from_id('nextpool', $context->instanceid);
        if (!$cm) {
            return;
        }
        self::delete_user_attempts($cm->instance, $userlist->get_userids());
    }

    /**
     * Delete the given users' SCORM attempts and receipts.
     *
     * @param int $nextpoolid Instance id.
     * @param int[] $userids Users to scrub.
     * @return void
     */
    private static function delete_user_attempts(int $nextpoolid, array $userids): void {
        global $DB;
        if (empty($userids)) {
            return;
        }
        \mod_nextpool\local\scorm\attempt::delete($nextpoolid, $userids);
    }
}
