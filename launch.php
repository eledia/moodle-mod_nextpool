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
 * Start the content of a Nextpool activity (M01, plan §5.3).
 *
 * POST with sesskey creates a launch credential (launcher::start()) and redirects (Post/Redirect/Get, bug50):
 * content that opens in a new window goes straight to the TinCan launch URL; otherwise the launch is kept in
 * the session and this page shows it on GET, so a reload shows the same player instead of asking to send the
 * form again. A GET without an active launch of this activity goes back to the info page.
 *
 * cmi5 packages (M09): the parameter au names the assignable unit (hash of its id; empty for the only unit). The
 * launch URL carries no credential (the unit fetches it once); a unit that asks for its own window, or an activity
 * shown in a new window, goes straight to the unit.
 *
 * @package   mod_nextpool
 * @copyright 2026 eLeDia GmbH
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');

use mod_nextpool\local\launcher;
use mod_nextpool\local\rules;

$id = required_param('id', PARAM_INT);
$au = optional_param('au', '', PARAM_ALPHANUM);
[$course, $cm] = get_course_and_cm_from_cmid($id, 'nextpool');
$nextpool = $DB->get_record('nextpool', ['id' => $cm->instance], '*', MUST_EXIST);

require_login($course, false, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/nextpool:view', $context);
$viewurl = new moodle_url('/mod/nextpool/view.php', ['id' => $cm->id]);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_sesskey();
    try {
        if (launcher::is_cmi5($cm)) {
            $launch = \mod_nextpool\local\cmi5\launcher::start($cm, (int) $USER->id, $au);
            if ($launch->window && !$launch->restarted) {
                redirect($launch->url);
            }
            $launch->key = null;
        } else {
            $launch = launcher::start($cm, (int) $USER->id);
        }
    } catch (moodle_exception $e) {
        redirect($viewurl, launcher::get_error_message($e, $context), null, \core\output\notification::NOTIFY_ERROR);
    }
    if ($nextpool->display === rules::DISPLAY_WINDOW && !$launch->restarted) {
        redirect($launch->url);
    }
    // The launch URL carries the credential secret: it stays on the server, in the session.
    if (!isset($SESSION->mod_nextpool_launch) || !is_array($SESSION->mod_nextpool_launch)) {
        $SESSION->mod_nextpool_launch = [];
    }
    $SESSION->mod_nextpool_launch[(int) $cm->id] = (object) [
        'url' => $launch->url->out(false),
        'key' => $launch->key,
        'session' => $launch->session ?? null,
        'window' => $launch->window ?? ($nextpool->display === rules::DISPLAY_WINDOW),
        'title' => $launch->title,
        'restarted' => $launch->restarted,
    ];
    redirect(new moodle_url('/mod/nextpool/launch.php', ['id' => $cm->id]));
}

$launch = $SESSION->mod_nextpool_launch[(int) $cm->id] ?? null;
if ($launch && !empty($launch->session)) {
    // A cmi5 launch is shown while its session is open.
    $session = \local_eledia_lrs\api::get_cmi5_session($launch->session);
    $active = $session && $session->state === 'open' && (int) $session->userid === (int) $USER->id;
} else {
    $active = $launch && (int) (\local_eledia_lrs\api::get_launch($launch->key)->userid ?? 0) === (int) $USER->id;
}
if (!$active) {
    // Nothing started here, or the credential expired or was revoked: start again from the info page.
    redirect($viewurl);
}
$restarted = $launch->restarted;
// The notice belongs to the start, not to every reload.
$launch->restarted = false;

$PAGE->set_url('/mod/nextpool/launch.php', ['id' => $cm->id]);
$PAGE->set_title(format_string($nextpool->name));
$PAGE->set_heading(format_string($course->fullname));
$PAGE->set_activity_record($nextpool);
$PAGE->add_body_class('path-mod-nextpool');
$PAGE->activityheader->set_attrs(['description' => '']);

if ($launch->window ?? ($nextpool->display === rules::DISPLAY_WINDOW)) {
    // The content page is not a Moodle page, so the new window shows the notice first (q13, bug35).
    echo $OUTPUT->header();
    if ($restarted) {
        echo $OUTPUT->notification(get_string('restarted', 'mod_nextpool'), \core\output\notification::NOTIFY_INFO, false);
    }
    echo html_writer::link(
        $launch->url,
        $OUTPUT->pix_icon('i/externallink', '') . get_string('windowopen', 'mod_nextpool'),
        ['class' => 'btn btn-primary']
    );
    echo $OUTPUT->footer();
    die();
}

if ($restarted) {
    \core\notification::info(get_string('restarted', 'mod_nextpool'));
}

echo $OUTPUT->header();
echo $OUTPUT->render_from_template('mod_nextpool/player', [
    'url' => $launch->url,
    'title' => format_string($launch->title, true, ['escape' => false]),
    'height' => max(200, (int) get_config('mod_nextpool', 'frameheight') ?: 600),
    'backurl' => $viewurl->out(false),
]);
echo $OUTPUT->footer();
