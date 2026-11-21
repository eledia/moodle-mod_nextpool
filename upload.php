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
 * Direct upload through the catalogue placement path (M08, task193).
 *
 * @package   mod_nextpool
 * @copyright 2026 eLeDia GmbH
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use local_nextpool\local\direct_upload;
use local_nextpool\local\item_types;
use mod_nextpool\local\add_choice;
use mod_nextpool\local\upload;

require_once(__DIR__ . '/../../config.php');
require_once($CFG->dirroot . '/course/lib.php');
require_once($CFG->dirroot . '/course/modlib.php');

$courseid = required_param('course', PARAM_INT);
$sectionid = optional_param('sectionid', 0, PARAM_INT);
$sectionnum = optional_param('section', 0, PARAM_INT);
$sectionreturn = optional_param('sr', null, PARAM_INT);
$beforemod = optional_param('beforemod', 0, PARAM_INT);
$course = get_course($courseid);
require_login($course);
if ($sectionid) {
    $sectionnum = (int) get_fast_modinfo($course)->get_section_info_by_id($sectionid, MUST_EXIST)->sectionnum;
}
[$module, $context] = can_add_moduleinfo($course, 'nextpool', $sectionnum);
if (!upload::is_available()) {
    redirect(add_choice::get_catalogue_url($courseid, $sectionnum));
}
$url = add_choice::get_upload_url($courseid, $sectionnum, $sectionreturn, $beforemod);
$returnurl = course_get_url($course, $sectionnum, $sectionreturn === null ? [] : ['sr' => $sectionreturn]);
$PAGE->set_url($url);
$PAGE->set_context($context);
$PAGE->set_pagelayout('incourse');
$PAGE->set_title(get_string('addmethod_upload', 'mod_nextpool'));
$PAGE->set_heading($course->fullname);
$PAGE->navbar->add(get_string('addmethod_upload', 'mod_nextpool'));

$detection = null;
$error = null;
$type = null;
$file = null;
$checkedhash = optional_param('checkedhash', '', PARAM_ALPHANUM);
if (data_submitted() && confirm_sesskey()) {
    $file = upload::get_draft_file(optional_param('package', 0, PARAM_INT));
    if ($file) {
        $path = make_request_directory() . '/upload';
        $file->copy_content_to($path);
        try {
            $detection = direct_upload::detect($path, $file->get_filename(), $courseid, $USER->id);
            $requested = optional_param('type', '', PARAM_ALPHA);
            $type = in_array($requested, $detection->get_allowed_types(), true) ? $requested : $detection->get_type();
            if ($type === null) {
                $error = implode(' ', $detection->reasons);
            } else if (optional_param('checkfile', '', PARAM_TEXT) !== '') {
                $checkedhash = $file->get_contenthash();
            }
        } catch (moodle_exception $e) {
            $error = $e->getMessage();
        }
    } else {
        $error = get_string('uploadcheckrequired', 'mod_nextpool');
    }
}
$form = new \mod_nextpool\form\upload_form($url, [
    'detection' => $detection, 'type' => $type, 'error' => $error, 'checkedhash' => $checkedhash,
    'courseid' => $courseid, 'context' => $context,
    'entryurl' => add_choice::get_entry_url($courseid, $sectionnum, $sectionreturn, $beforemod),
    'maxbytes' => get_user_max_upload_file_size($context, $CFG->maxbytes, $course->maxbytes),
]);
if ($form->is_cancelled()) {
    redirect($returnurl);
} else if ($data = $form->get_data()) {
    $placement = direct_upload::create_and_place(
        $courseid,
        $sectionnum,
        $beforemod,
        $path,
        $file->get_filename(),
        $data->type,
        (object) [
            'title' => $data->name,
            'description' => $data->description_editor['text'],
            'descriptionformat' => $data->description_editor['format'],
            'license' => $data->license,
            'authors' => upload::get_authors($data->author, $USER),
            'visible' => $data->visible,
        ],
        item_types::get_handler($data->type)->get_place_options($data),
        $USER->id
    );
    $returnurl->set_anchor('module-' . $placement->cmid);
    redirect($returnurl, get_string('changessaved'), null, \core\output\notification::NOTIFY_SUCCESS);
}
echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('addmethod_upload', 'mod_nextpool'));
$form->display();
echo $OUTPUT->footer();
