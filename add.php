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
 * Entry page when adding a Nextpool activity: from the catalogue or upload content (task170, q134 a).
 *
 * The activity form sends people here when both ways are open. The page takes the parameters of
 * course/modedit.php for adding and checks the same permissions.
 *
 * @package   mod_nextpool
 * @copyright 2026 eLeDia GmbH
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use mod_nextpool\local\add_choice;

require_once(__DIR__ . '/../../config.php');
require_once($CFG->dirroot . '/course/lib.php');
require_once($CFG->dirroot . '/course/modlib.php');

$courseid = required_param('course', PARAM_INT);
$sectionid = optional_param('sectionid', 0, PARAM_INT);
$sectionreturn = optional_param('sr', null, PARAM_INT);
$beforemod = optional_param('beforemod', 0, PARAM_INT);
if ($sectionreturn !== null && $sectionreturn < 0) {
    $sectionreturn = null;
}

$course = get_course($courseid);
if ($sectionid > 0) {
    $sectionnum = (int) get_fast_modinfo($course)->get_section_info_by_id($sectionid, MUST_EXIST)->sectionnum;
} else {
    $sectionnum = required_param('section', PARAM_INT);
}
require_login($course);
// The same check as course/modedit.php before the form for a new activity.
[$module, $context] = can_add_moduleinfo($course, 'nextpool', $sectionnum);

$way = add_choice::get_start_way((int) $course->id);
if ($way === add_choice::WAY_CATALOGUE) {
    redirect(add_choice::get_catalogue_url((int) $course->id, $sectionnum));
} else if ($way === add_choice::WAY_UPLOAD) {
    redirect(add_choice::get_upload_url((int) $course->id, $sectionnum, $sectionreturn, $beforemod));
}

$url = add_choice::get_entry_url((int) $course->id, $sectionnum, $sectionreturn, $beforemod);
$PAGE->set_url($url);
$PAGE->set_context($context);
$PAGE->set_pagelayout('admin');
$PAGE->add_body_class('limitedwidth');
navigation_node::override_active_url(course_get_url($course, $sectionnum));
$pageheading = get_string('addinganew', 'moodle', get_string('modulename', 'mod_nextpool'));
$PAGE->navbar->add($pageheading);
$PAGE->set_title($pageheading);
$PAGE->set_heading($course->fullname);

$ways = [];
foreach ([add_choice::WAY_CATALOGUE, add_choice::WAY_UPLOAD] as $id) {
    $ways[] = [
        'id' => $id,
        'title' => get_string('addmethod_' . $id, 'mod_nextpool'),
        'description' => get_string('addmethod_' . $id . '_desc', 'mod_nextpool'),
        'url' => ($id === add_choice::WAY_CATALOGUE
            ? add_choice::get_catalogue_url((int) $course->id, $sectionnum)
            : add_choice::get_upload_url((int) $course->id, $sectionnum, $sectionreturn, $beforemod))->out(false),
    ];
}

echo $OUTPUT->header();
echo $OUTPUT->heading_with_help($pageheading, 'modulename', 'mod_nextpool', 'monologo');
echo $OUTPUT->render_from_template('mod_nextpool/add_choice', [
    'heading' => get_string('addmethod', 'mod_nextpool'),
    'ways' => $ways,
    'cancelurl' => course_get_url($course, $sectionnum, $sectionreturn === null ? [] : ['sr' => $sectionreturn])->out(false),
]);
echo $OUTPUT->footer();
