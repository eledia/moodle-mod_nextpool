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
 * Moodle-side launcher. Tokens are only sent to the authorised isolated iframe.
 * @package mod_nextpool
 * @copyright 2026 eLeDia GmbH
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../config.php');

$id = required_param('id', PARAM_INT);
$cm = get_coursemodule_from_id('nextpool', $id, 0, false, MUST_EXIST);
$course = get_course($cm->course);
require_login($course, false, $cm);
$context = \core\context\module::instance($id);
require_capability('mod/nextpool:view', $context);
if (!get_config('mod_nextpool', 'scormenabled')) {
    \mod_nextpool\local\scorm\guard::reject('disabled');
}
$instance = $DB->get_record('nextpool', ['id' => $cm->instance], '*', MUST_EXIST);
if ($instance->playertype !== 'scorm2004') {
    \mod_nextpool\local\scorm\guard::reject('module');
}
$event = \mod_nextpool\event\course_module_viewed::create(['objectid' => $instance->id, 'context' => $context]);
$event->add_record_snapshot('course_modules', $cm);
$event->add_record_snapshot('course', $course);
$event->add_record_snapshot('nextpool', $instance);
$event->trigger();
$completion = new completion_info($course);
$completion->set_module_viewed($cm);
$PAGE->set_url('/mod/nextpool/scorm_player.php', ['id' => $id]);
$PAGE->set_context($context);
$PAGE->set_title(format_string($instance->name));
$PAGE->set_heading(format_string($course->fullname));
$PAGE->set_activity_record($instance);
$PAGE->add_body_class('path-mod-nextpool');
$PAGE->activityheader->set_description('');
header('Cache-Control: private, no-store');
header('Referrer-Policy: no-referrer');

$importform = null;
if (has_capability('mod/nextpool:managecontent', $context) && has_capability('moodle/course:manageactivities', $context)) {
    $importform = new \mod_nextpool\form\scorm_import($PAGE->url, ['cmid' => $id]);
    if ($data = $importform->get_data()) {
        \mod_nextpool\local\scorm\guard::module((int) $instance->id, (int) $USER->id, true);
        $files = get_file_storage()->get_area_files(
            \core\context\user::instance($USER->id)->id,
            'user',
            'draft',
            $data->draftid,
            'id',
            false
        );
        if (count($files) !== 1) {
            \mod_nextpool\local\scorm\guard::reject('draft');
        }
        \mod_nextpool\local\scorm\package::import((int) $instance->id, reset($files));
        redirect($PAGE->url);
    }
}
$launchform = null;
$launchurl = null;
$play = optional_param('play', false, PARAM_BOOL);
if ($play) {
    $savedlaunch = $SESSION->mod_nextpool_scorm_launch[$id] ?? null;
    if ($savedlaunch && $savedlaunch->expires > time()) {
        $launchurl = $savedlaunch->url;
        header('Content-Security-Policy: ' . \mod_nextpool\local\scorm\policy::launcher($savedlaunch->origin), false);
    }
}
// Without a usable content origin a launch can only fail: no start button, but a notice (bug83).
$originready = \mod_nextpool\local\scorm\delivery::is_configured();
if ($instance->scormpackageid && $originready && has_capability('mod/nextpool:attempt', $context)) {
    $attempts = [0 => get_string('scorm_new', 'mod_nextpool')];
    $default = 0;
    foreach (
        $DB->get_records('nextpool_scorm_attempt', ['nextpoolid' => $instance->id,
            'userid' => $USER->id], 'attemptno DESC') as $record
    ) {
        $checkpoint = json_decode($record->checkpoint);
        if ($checkpoint->status !== 'terminated') {
            $attempts[$record->id] = get_string('scorm_resume', 'mod_nextpool', $record->attemptno);
            $default = $default ?: $record->id;
        }
    }
    $launchform = new \mod_nextpool\form\scorm_launch(
        $PAGE->url,
        ['cmid' => $id, 'attempts' => $attempts, 'default' => $default]
    );
    if ($data = $launchform->get_data()) {
        $launch = \mod_nextpool\local\scorm\attempt::launch((int) $instance->id, (int) $data->resume);
        $launchurl = $launch['origin'] . '/mod/nextpool/scorm_content.php/' .
            $launch['launchid'] . '/' . $launch['token'] . '/runtime?action=player';
        if (!isset($SESSION->mod_nextpool_scorm_launch)) {
            $SESSION->mod_nextpool_scorm_launch = [];
        }
        $SESSION->mod_nextpool_scorm_launch[$id] = (object) [
            'url' => $launchurl, 'origin' => $launch['origin'], 'expires' => $launch['expires'],
        ];
        redirect(new moodle_url('/mod/nextpool/scorm_player.php', ['id' => $id, 'play' => 1]));
    }
}
echo $OUTPUT->header();
if (!$launchurl && trim((string) $instance->intro) !== '') {
    echo html_writer::div(format_module_intro('nextpool', $instance, $id), 'mb-3');
}
if ($importform && !$launchurl) {
    echo $OUTPUT->notification(get_string('scorm_lab', 'mod_nextpool'), 'info');
}
if ($launchurl) {
    echo $OUTPUT->render_from_template('mod_nextpool/scorm_player', [
        'url' => $launchurl, 'title' => format_string($instance->name, true, ['escape' => false]),
        'backurl' => (new moodle_url('/mod/nextpool/scorm_player.php', ['id' => $id]))->out(false),
        'height' => max(200, (int) get_config('mod_nextpool', 'frameheight') ?: 600), 'isolated' => true,
    ]);
} else if ($launchform) {
    echo $OUTPUT->notification(get_string('scorm_learnernotice', 'mod_nextpool'), 'info', false);
    $launchform->display();
} else if (!$originready && $instance->scormpackageid) {
    echo \mod_nextpool\local\scorm\delivery::origin_notice($context);
} else if (
    $instance->scormpackageid &&
    has_any_capability(['mod/nextpool:managecontent', 'moodle/course:manageactivities'], $context)
) {
    // Teachers usually cannot attempt: confirm the import instead of "no attempt available" (bug90).
    $versionnr = \mod_nextpool\local\scorm\package::version_number((int) $instance->id, (int) $instance->scormpackageid);
    echo $OUTPUT->notification(get_string('scorm_imported', 'mod_nextpool', $versionnr), 'success', false);
} else {
    echo $OUTPUT->notification(get_string($importform ? 'scorm_nolaunch' : 'unavailable_learner', 'mod_nextpool'), 'info');
}
if ($importform && !$launchurl) {
    $importform->display();
}
echo $OUTPUT->footer();
