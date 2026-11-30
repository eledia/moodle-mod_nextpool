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
 * Info page of a Nextpool activity: description, start, own progress, licence and authors,
 * and for teachers the version (M04, plan §6.1).
 *
 * @package   mod_nextpool
 * @copyright 2026 eLeDia GmbH
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');

use mod_nextpool\local\launcher;

$id = optional_param('id', 0, PARAM_INT);
$n = optional_param('n', 0, PARAM_INT);
if ($id) {
    [$course, $cm] = get_course_and_cm_from_cmid($id, 'nextpool');
} else {
    $instance = $DB->get_record('nextpool', ['id' => $n], 'id, course', MUST_EXIST);
    [$course, $cm] = get_course_and_cm_from_instance($instance->id, 'nextpool', $instance->course);
}
$nextpool = $DB->get_record('nextpool', ['id' => $cm->instance], '*', MUST_EXIST);

require_login($course, true, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/nextpool:view', $context);

if (($nextpool->playertype ?? '') === 'scorm2004') {
    redirect(new moodle_url('/mod/nextpool/scorm_player.php', ['id' => $cm->id]));
}

$event = \mod_nextpool\event\course_module_viewed::create([
    'objectid' => $nextpool->id,
    'context'  => $context,
]);
$event->add_record_snapshot('course_modules', $cm->get_course_module_record());
$event->add_record_snapshot('course', $course);
$event->add_record_snapshot('nextpool', $nextpool);
$event->trigger();
(new completion_info($course))->set_module_viewed($cm);

$PAGE->set_url('/mod/nextpool/view.php', ['id' => $cm->id]);
$PAGE->set_title(format_string($nextpool->name));
$PAGE->set_heading(format_string($course->fullname));
$PAGE->set_activity_record($nextpool);
$PAGE->add_body_class('path-mod-nextpool');

$status = \mod_nextpool\local\results::get_status((int) $USER->id, $cm, $nextpool);
// A cmi5 package: its units, or the window and server of its only unit (M09, task228).
$cmi5 = null;
$structure = \mod_nextpool\local\cmi5\satisfaction::get_structure((int) $cm->id);
if ($structure !== null) {
    if (count($structure['units']) > 1) {
        $evaluation = \mod_nextpool\local\cmi5\satisfaction::evaluate(
            (int) $USER->id,
            (int) $cm->id,
            (string) $nextpool->grademethod,
            $structure
        );
        $units = new \mod_nextpool\output\cmi5_units(
            $cm,
            $structure,
            $evaluation->units,
            (string) $nextpool->display,
            optional_param('block', '', PARAM_ALPHANUM),
            optional_param('page', 0, PARAM_INT)
        );
        // Exported before the page header: the core renderer of the page, not the bootstrap $OUTPUT.
        $cmi5 = ['units' => $units->export_for_template($PAGE->get_renderer('core'))];
    } else {
        $unit = $structure['units'][0];
        $cmi5 = ['unit' => [
            'window' => \mod_nextpool\local\cmi5\launcher::opens_window($unit, (string) $nextpool->display),
            'host' => $unit['external'] ? \mod_nextpool\local\cmi5\external_hosts::get_host($unit['url']) : null,
        ]];
    }
}
$page = new \mod_nextpool\output\view_page($cm, $nextpool, launcher::get_target((int) $cm->id), $status, $cmi5);

echo $OUTPUT->header();
// Progress of the learners for people who may see it (M07, p109-e); outside view_page to keep it separate.
$progresssummary = \mod_nextpool\output\progress_summary::for_view($cm);
if ($progresssummary) {
    echo $OUTPUT->render($progresssummary);
}
echo $OUTPUT->render_from_template('mod_nextpool/view', $page->export_for_template($OUTPUT));
echo $OUTPUT->footer();
