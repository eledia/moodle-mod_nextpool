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
 * Activity module entry points for mod_nextpool.
 *
 * @package   mod_nextpool
 * @copyright 2026 eLeDia GmbH
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use mod_nextpool\local\rules;

/**
 * Feature support check.
 *
 * @param string $feature FEATURE_xx constant to check.
 * @return mixed True if supported, null if unknown.
 */
function nextpool_supports($feature) {
    switch ($feature) {
        case FEATURE_MOD_INTRO:
        case FEATURE_SHOW_DESCRIPTION:
        case FEATURE_BACKUP_MOODLE2:
        case FEATURE_COMPLETION_TRACKS_VIEWS:
        case FEATURE_COMPLETION_HAS_RULES:
        case FEATURE_GRADE_HAS_GRADE:
        case FEATURE_GROUPS:
            // Group mode limits the progress overview to the teacher's groups (FR-M07-04, M07.AC04).
            return true;
        case FEATURE_MOD_PURPOSE:
            return MOD_PURPOSE_CONTENT;
        case FEATURE_MOD_ARCHETYPE:
            // Created by placing a catalogue item or by uploading a package in the activity form (M06).
            return MOD_ARCHETYPE_OTHER;
        default:
            return null;
    }
}

/**
 * Bring submitted instance data into the stored form.
 *
 * @param stdClass $data Data from mod_form or from the content type handler.
 */
function nextpool_prepare_instance_data(stdClass $data): void {
    $rules = rules::normalise((array) $data);
    $data->display = $rules['display'];
    $data->completionstatus = $rules['completionstatus'];
    $data->grademethod = $rules['grademethod'];
    $data->scormgrademethod = \mod_nextpool\local\scorm\results::normalise_method($data->scormgrademethod ?? null);
    $data->grade = isset($data->grade) ? max(0, (int) $data->grade) : rules::DEFAULT_GRADE;
    $data->timemodified = time();
}

/**
 * Add a new instance when the catalogue places an xAPI item (including a direct upload through M08).
 *
 * The separate upload page creates the item, version and activity through placement_manager::place().
 *
 * @param stdClass $data Instance data.
 * @param mod_nextpool_mod_form|null $mform Form instance.
 * @return int The new instance id.
 */
function nextpool_add_instance($data, $mform = null) {
    global $DB;
    nextpool_prepare_instance_data($data);
    $data->timecreated = $data->timemodified;
    $data->id = $DB->insert_record('nextpool', $data);
    $data->cmidnumber = $data->cmidnumber ?? '';
    nextpool_grade_item_update($data);
    return $data->id;
}

/**
 * Update an existing instance of the activity.
 *
 * A new package chosen in the form becomes a new published version of the uploaded catalogue item and is applied
 * at once (M06, TD-407). The rule that the item must still be available only in this course is checked again
 * here, so a forged request cannot upload into an item the editorial team made available to other courses.
 *
 * @param stdClass $data Form data from mod_form.
 * @param mod_nextpool_mod_form|null $mform Form instance.
 * @return bool True on success.
 */
function nextpool_update_instance($data, $mform = null) {
    global $DB;
    if (!empty($data->newpackage) && !empty($data->coursemodule)) {
        $cm = get_fast_modinfo((int) $data->course)->get_cm((int) $data->coursemodule);
        \mod_nextpool\local\upload::add_version_from_form($data, $cm);
    }
    nextpool_prepare_instance_data($data);
    $data->id = $data->instance;
    $before = $DB->get_record('nextpool', ['id' => $data->id], 'grade, grademethod, scormgrademethod', MUST_EXIST);
    $DB->update_record('nextpool', $data);
    $nextpool = $DB->get_record('nextpool', ['id' => $data->id], '*', MUST_EXIST);
    $nextpool->cmidnumber = $data->cmidnumber ?? '';
    nextpool_grade_item_update($nextpool);
    // Recalculate all grades only when the maximum grade or the grade rule changed, not on a rename (bug49).
    $rulechanged = (int) $before->grade !== (int) $nextpool->grade
        || (string) $before->grademethod !== (string) $nextpool->grademethod
        || (string) $before->scormgrademethod !== (string) $nextpool->scormgrademethod;
    if ($rulechanged) {
        nextpool_update_grades($nextpool);
    }
    return true;
}

/**
 * Delete an instance (q17). Placement and learning records go with the course module
 * through the observers of local_nextpool and local_eledia_lrs.
 *
 * @param int $id Instance id.
 * @return bool True on success.
 */
function nextpool_delete_instance($id) {
    global $DB;
    if (!$nextpool = $DB->get_record('nextpool', ['id' => $id])) {
        return false;
    }
    nextpool_grade_item_delete($nextpool);
    \mod_nextpool\local\scorm\attempt::delete((int) $id, null, true);
    return true;
}

/**
 * Create, update or reset the grade item of an instance.
 *
 * @param stdClass $nextpool Instance record, with cmidnumber if known.
 * @param mixed $grades Grades to write, 'reset' to reset them, null for none.
 * @return int GRADE_UPDATE_OK or an error code.
 */
function nextpool_grade_item_update($nextpool, $grades = null) {
    global $CFG;
    require_once($CFG->libdir . '/gradelib.php');
    $params = ['itemname' => $nextpool->name];
    if (isset($nextpool->cmidnumber)) {
        $params['idnumber'] = $nextpool->cmidnumber;
    }
    // SCORM and xAPI share the scale: 0 to the maximum grade of the activity (q41: negative scores count as 0).
    if ((int) $nextpool->grade > 0) {
        $params['gradetype'] = GRADE_TYPE_VALUE;
        $params['grademax'] = (int) $nextpool->grade;
        $params['grademin'] = 0;
    } else {
        $params['gradetype'] = GRADE_TYPE_NONE;
    }
    if ($grades === 'reset') {
        $params['reset'] = true;
        $grades = null;
    }
    return grade_update('mod/nextpool', $nextpool->course, 'mod', 'nextpool', $nextpool->id, 0, $grades, $params);
}

/**
 * Delete the grade item of an instance.
 *
 * @param stdClass $nextpool Instance record.
 * @return int GRADE_UPDATE_OK or an error code.
 */
function nextpool_grade_item_delete($nextpool) {
    global $CFG;
    require_once($CFG->libdir . '/gradelib.php');
    return grade_update('mod/nextpool', $nextpool->course, 'mod', 'nextpool', $nextpool->id, 0, null, ['deleted' => 1]);
}

/**
 * Recalculate grades from the launch statements (M03), for one user or everyone.
 *
 * @param stdClass $nextpool Instance record.
 * @param int $userid User id, 0 for all users.
 * @param bool $nullifnone Unused; users without a score lose their grade anyway.
 */
function nextpool_update_grades($nextpool, $userid = 0, $nullifnone = true) {
    if (($nextpool->playertype ?? '') !== 'scorm2004') {
        \mod_nextpool\local\results::update_grades($nextpool, (int) $userid);
        return;
    }
    global $DB;
    $users = $userid ? [$userid] : $DB->get_fieldset_select(
        'nextpool_scorm_attempt',
        'DISTINCT userid',
        'nextpoolid = ?',
        [$nextpool->id]
    );
    foreach ($users as $id) {
        try {
            \mod_nextpool\local\scorm\results::sync((int) $nextpool->id, (int) $id);
        } catch (\moodle_exception $e) {
            if ($e->errorcode !== 'scormerror' || $e->a !== 'results') {
                throw $e;
            }
            // Core invokes this callback while unlocking a still-locked grade item.
            // Do not prevent the unlock; the durable checkpoint remains available for reconciliation.
        }
    }
}

/**
 * Course module information: the completion rule for the custom completion class.
 *
 * @param stdClass $coursemodule Course module record.
 * @return cached_cm_info|false
 */
function nextpool_get_coursemodule_info($coursemodule) {
    global $DB;
    $fields = 'id, name, intro, introformat, completionstatus, playertype';
    $nextpool = $DB->get_record('nextpool', ['id' => $coursemodule->instance], $fields);
    if (!$nextpool) {
        return false;
    }
    $info = new cached_cm_info();
    $info->name = $nextpool->name;
    if ($coursemodule->showdescription) {
        $info->content = format_module_intro('nextpool', $nextpool, $coursemodule->id, false);
    }
    if ($coursemodule->completion == COMPLETION_TRACKING_AUTOMATIC && $nextpool->playertype === 'scorm2004') {
        $info->customdata['customcompletionrules']['scormcompleted'] = 1;
    } else if ($coursemodule->completion == COMPLETION_TRACKING_AUTOMATIC && $nextpool->completionstatus !== '') {
        $info->customdata['customcompletionrules']['completionstatus'] = $nextpool->completionstatus;
    }
    return $info;
}

/**
 * Elements of the course reset form.
 *
 * @param MoodleQuickForm $mform Reset form.
 */
function nextpool_reset_course_form_definition(&$mform) {
    $mform->addElement('header', 'nextpoolheader', get_string('modulenameplural', 'mod_nextpool'));
    $mform->addElement('static', 'nextpoolresetinfo', '', get_string('resetinfo', 'mod_nextpool'));
}

/**
 * Course reset: deleting the grades also deletes the learning data of the activities (q37, bug31).
 *
 * Grades come back from the learning data (nextpool_update_grades() runs after the module resets),
 * so the learning data goes first: launch statements, registrations and states in the LRS, the
 * attempts of SCORM activities. Statements the LRS translated from Moodle events stay.
 *
 * @param stdClass $data Reset form data.
 * @return array Status entries.
 */
function nextpool_reset_userdata($data) {
    global $DB;
    $status = [];
    if (!empty($data->reset_gradebook_grades)) {
        $instances = $DB->get_records('nextpool', ['course' => $data->courseid]);
        foreach ($instances as $nextpool) {
            nextpool_delete_learning_data($nextpool);
            nextpool_grade_item_update($nextpool, 'reset');
        }
        $status[] = [
            'component' => get_string('modulenameplural', 'mod_nextpool'),
            'item' => get_string('resetlearningdata', 'mod_nextpool'),
            'error' => false,
        ];
    }
    return $status;
}

/**
 * Delete the learning data of an activity for everyone (q37).
 *
 * @param stdClass $nextpool Instance record.
 */
function nextpool_delete_learning_data(stdClass $nextpool): void {
    global $DB;
    $cm = get_coursemodule_from_instance('nextpool', $nextpool->id, $nextpool->course, false, MUST_EXIST);
    \local_eledia_lrs\api::delete_launch_data((int) $cm->id);
    $attemptids = $DB->get_fieldset_select('nextpool_scorm_attempt', 'id', 'nextpoolid = ?', [$nextpool->id]);
    foreach (array_chunk($attemptids, 500) as $chunk) {
        $DB->delete_records_list('nextpool_scorm_receipt', 'attemptid', $chunk);
    }
    $DB->delete_records('nextpool_scorm_attempt', ['nextpoolid' => $nextpool->id]);
}

/**
 * Activity chooser entry (F05, M06).
 *
 * With a storage location for direct uploads, the standard entry opens the activity form, which offers both ways:
 * choose from the catalogue or upload a package (TD-406). Without one, the entry opens the catalogue as before
 * (the chooser appends the section to the link), and only for people who may browse it.
 *
 * @param \core_course\local\entity\content_item $defaultmodulecontentitem Default entry of this module.
 * @param stdClass $user User the chooser is built for.
 * @param stdClass $course Course.
 * @return \core_course\local\entity\content_item[]
 */
function nextpool_get_course_content_items(
    \core_course\local\entity\content_item $defaultmodulecontentitem,
    stdClass $user,
    stdClass $course
): array {
    if (\mod_nextpool\local\upload::is_available()) {
        return [nextpool_form_content_item($defaultmodulecontentitem)];
    }
    if (!has_capability('local/nextpool:viewcatalogue', context_course::instance($course->id), $user)) {
        return [];
    }
    return [nextpool_catalogue_content_item(
        $defaultmodulecontentitem,
        new moodle_url('/local/nextpool/catalogue.php', ['courseid' => $course->id])
    )];
}

/**
 * All chooser entries of this module, for the site-wide recommendations page.
 *
 * @param \core_course\local\entity\content_item $defaultmodulecontentitem Default entry of this module.
 * @return \core_course\local\entity\content_item[]
 */
function nextpool_get_all_content_items(\core_course\local\entity\content_item $defaultmodulecontentitem): array {
    if (\mod_nextpool\local\upload::is_available()) {
        return [nextpool_form_content_item($defaultmodulecontentitem)];
    }
    return [nextpool_catalogue_content_item($defaultmodulecontentitem, new moodle_url('/local/nextpool/catalogue.php'))];
}

/**
 * The module's default chooser entry with a help text for both ways of the form (M06).
 *
 * @param \core_course\local\entity\content_item $default Default entry of this module.
 * @return \core_course\local\entity\content_item
 */
function nextpool_form_content_item(\core_course\local\entity\content_item $default) {
    return new \core_course\local\entity\content_item(
        $default->get_id(),
        $default->get_name(),
        $default->get_title(),
        $default->get_link(),
        $default->get_icon(),
        get_string('chooser_help', 'mod_nextpool'),
        $default->get_archetype(),
        $default->get_component_name(),
        $default->get_purpose(),
        $default->is_branded()
    );
}

/**
 * Build the catalogue chooser entry from the module's default entry.
 *
 * @param \core_course\local\entity\content_item $default Default entry of this module.
 * @param moodle_url $link Link to the catalogue.
 * @return \core_course\local\entity\content_item
 */
function nextpool_catalogue_content_item(\core_course\local\entity\content_item $default, moodle_url $link) {
    return new \core_course\local\entity\content_item(
        $default->get_id(),
        $default->get_name(),
        new \core_course\local\entity\lang_string_title('chooser_catalogue', 'mod_nextpool'),
        $link,
        $default->get_icon(),
        get_string('chooser_catalogue_help', 'mod_nextpool'),
        $default->get_archetype(),
        $default->get_component_name(),
        $default->get_purpose(),
        $default->is_branded()
    );
}

/**
 * Package files are available only through the scoped player endpoints.
 * @param stdClass $course Course.
 * @param stdClass $cm Course module.
 * @param context $context Context.
 * @param string $filearea File area.
 * @param array $args Path arguments.
 * @param bool $forcedownload Download flag.
 * @param array $options File options.
 * @return bool Always false; core handles the standard intro area.
 */
function nextpool_pluginfile($course, $cm, $context, $filearea, $args, $forcedownload, array $options = []) {
    return false;
}

/**
 * System status checks (Site administration > Reports > System status).
 *
 * @return \core\check\check[]
 */
function nextpool_status_checks(): array {
    return [new \mod_nextpool\check\slasharguments()];
}

/**
 * Settings navigation of the activity: the node "Progress" for people who may see the progress of the learners
 * (M07, p109-e). It appears in the secondary navigation of the activity.
 *
 * @param settings_navigation $settings Settings navigation.
 * @param navigation_node $nextpoolnode Node of this activity.
 */
function nextpool_extend_settings_navigation(settings_navigation $settings, navigation_node $nextpoolnode): void {
    $cm = $settings->get_page()->cm;
    if (!$cm || !\mod_nextpool\local\progress_overview::can_view($cm)) {
        return;
    }
    $nextpoolnode->add(
        get_string('progress', 'mod_nextpool'),
        new moodle_url('/mod/nextpool/progress.php', ['id' => $cm->id]),
        navigation_node::TYPE_SETTING,
        null,
        'mod_nextpool_progress',
        new pix_icon('i/report', '')
    );
}
