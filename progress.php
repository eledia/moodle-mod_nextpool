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
 * Progress of the learners in a Nextpool activity (M07): overview (?id=) and attempts of one person (?id=&userid=).
 *
 * For people with local/eledia_lrs:viewcourse, independent of detail reporting (FR-M07-01, FR-M07-02, q103). Only
 * activities with the xAPI player have learning data (pall-f).
 *
 * @package   mod_nextpool
 * @copyright 2026 eLeDia GmbH
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');

use mod_nextpool\local\learner_state;
use mod_nextpool\local\progress_overview;
use mod_nextpool\output\progress_summary;
use mod_nextpool\table\progress_table;

$id = required_param('id', PARAM_INT);
$userid = optional_param('userid', 0, PARAM_INT);
$filter = optional_param('status', progress_overview::FILTER_ALL, PARAM_ALPHA);
if (!in_array($filter, progress_overview::FILTERS, true)) {
    $filter = progress_overview::FILTER_ALL;
}

[$course, $cm] = get_course_and_cm_from_cmid($id, 'nextpool');
require_login($course, false, $cm);
$context = context_module::instance($cm->id);
require_capability(progress_overview::CAPABILITY, $context);
$viewurl = new moodle_url('/mod/nextpool/view.php', ['id' => $cm->id]);
if (!learner_state::applies($cm)) {
    throw new moodle_exception('progress_unavailable', 'mod_nextpool', $viewurl);
}

$baseurl = new moodle_url('/mod/nextpool/progress.php', ['id' => $cm->id]);
$PAGE->set_url($userid ? new moodle_url($baseurl, ['userid' => $userid]) : new moodle_url($baseurl, ['status' => $filter]));
$PAGE->set_heading(format_string($course->fullname));
$PAGE->add_body_class('path-mod-nextpool');
$PAGE->set_secondary_active_tab('mod_nextpool_progress');
$appliedversionnr = progress_overview::applied_versionnr($cm);

if ($userid) {
    // Attempts of one learner (US-M07-4, q107): only learners the viewer may see (p109-b).
    if (!progress_overview::is_visible_learner($cm, $userid)) {
        throw new moodle_exception('progress_nolearner', 'mod_nextpool', $baseurl);
    }
    $user = core_user::get_user($userid, '*', MUST_EXIST);
    $name = fullname($user, has_capability('moodle/site:viewfullnames', $context));
    $title = get_string('progress_attemptsof', 'mod_nextpool', $name);
    $PAGE->set_title($title . moodle_page::TITLE_SEPARATOR . format_string($cm->name));
    $PAGE->navbar->add(get_string('progress', 'mod_nextpool'), $baseurl);
    $PAGE->navbar->add($name);
    $attempts = [];
    foreach (progress_overview::attempts($cm, $userid) as $attempt) {
        $attempts[] = [
            'number' => $attempt->number,
            'start' => userdate($attempt->start, get_string('strftimedatetimeshort', 'langconfig')),
            'version' => $attempt->versionnr === null ? progress_table::none('progress_novalue') : progress_table::version(
                $attempt->versionnr,
                $appliedversionnr !== null && $attempt->versionnr < $appliedversionnr
            ),
            'result' => get_string('progress_result_' . ($attempt->result ?? 'none'), 'mod_nextpool'),
            'score' => $attempt->score === null ? progress_table::none('progress_noscore')
                : get_string('percents', 'moodle', format_float($attempt->score, 2, true, true)),
        ];
    }

    // A cmi5 package: state of each unit (M09, task229, FR-M09-19).
    $units = [];
    $structure = \mod_nextpool\local\cmi5\satisfaction::get_structure((int) $cm->id);
    if ($structure !== null) {
        $grademethod = (string) $DB->get_field('nextpool', 'grademethod', ['id' => $cm->instance], MUST_EXIST);
        $evaluation = \mod_nextpool\local\cmi5\satisfaction::evaluate($userid, (int) $cm->id, $grademethod, $structure);
        foreach ($structure['units'] as $unit) {
            $state = $evaluation->units[$unit['hash']];
            $key = $state->satisfied ? 'cmi5unit_satisfied' : ($state->started ? 'cmi5unit_started' : 'cmi5unit_notstarted');
            $units[] = [
                'title' => \mod_nextpool\local\cmi5\course_structure::text($unit['title']),
                'state' => get_string($key, 'mod_nextpool'),
                'score' => $state->score === null ? progress_table::none('progress_noscore')
                    : get_string('percents', 'moodle', format_float($state->score, 2, true, true)),
            ];
        }
    }

    echo $OUTPUT->header();
    echo $OUTPUT->heading($title, 2);
    echo $OUTPUT->render_from_template('mod_nextpool/progress_attempts', [
        'caption' => $title,
        'hasattempts' => !empty($attempts),
        'attempts' => $attempts,
        'units' => $units,
        'hasunits' => !empty($units),
        'profileurl' => (new moodle_url('/user/view.php', ['id' => $userid, 'course' => $course->id]))->out(false),
        'backurl' => $baseurl->out(false),
    ]);
    echo $OUTPUT->footer();
    exit;
}

$PAGE->set_title(get_string('progress', 'mod_nextpool') . moodle_page::TITLE_SEPARATOR . format_string($cm->name));
$groupmenu = groups_print_activity_menu($cm, new moodle_url($baseurl, ['status' => $filter]), true);
$groupid = progress_overview::visible_group($cm, true);
$rows = progress_overview::rows($cm, $groupid, $appliedversionnr);
$filtered = progress_overview::filter($rows, $filter);
$canmessage = !empty($CFG->messaging)
    && has_capability('moodle/course:bulkmessaging', context_course::instance($course->id))
    && has_capability('moodle/site:sendmessage', context_system::instance());

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('progress', 'mod_nextpool'), 2);
echo $groupmenu;
echo $OUTPUT->render(new progress_summary(progress_overview::summary($rows)));

// Filter by status: a GET form with a visible label (M07.AC08, plan §4.4).
$options = [];
foreach (progress_overview::FILTERS as $value) {
    $options[$value] = get_string('progress_filter_' . $value, 'mod_nextpool');
}
$form = html_writer::input_hidden_params($baseurl)
    . html_writer::label(get_string('progress_filter', 'mod_nextpool'), 'mod_nextpool-status-' . $cm->id, true)
    . html_writer::select($options, 'status', $filter, false, ['id' => 'mod_nextpool-status-' . $cm->id])
    . html_writer::tag('button', get_string('progress_apply', 'mod_nextpool'), [
        'type' => 'submit',
        'class' => 'btn btn-secondary',
    ]);
echo html_writer::tag('form', $form, [
    'method' => 'get',
    'action' => $baseurl->out_omit_querystring(),
    'class' => 'mod_nextpool-progressfilter d-flex flex-wrap align-items-center gap-2 mb-3',
]);

$table = new progress_table($cm, new moodle_url($baseurl, ['status' => $filter]), $canmessage);
if ($rows && !$filtered) {
    $table->emptystring = 'progress_nomatch';
}
$table->out_rows($filtered);
if ($filtered) {
    echo html_writer::tag('p', get_string('progress_legend', 'mod_nextpool'), ['class' => 'small text-muted mt-2']);
    if ($canmessage) {
        echo $OUTPUT->render_from_template('mod_nextpool/progress_actions', ['cmid' => $cm->id]);
    }
}
echo $OUTPUT->footer();
