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
 * Cookie-free content-origin endpoint. Route only this script on the wildcard vhost.
 *
 * @package mod_nextpool
 * @copyright 2026 eLeDia GmbH
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use mod_nextpool\local\scorm\attempt;
use mod_nextpool\local\scorm\delivery;
use mod_nextpool\local\scorm\guard;
use mod_nextpool\local\scorm\http;

define('NO_MOODLE_COOKIES', true);
define('NO_DEBUG_DISPLAY', true);
define('ABORT_AFTER_CONFIG', true);
require_once(__DIR__ . '/../../config.php');

// Continue Moodle's supported two-stage bootstrap without a wwwroot redirect.
// This applies only to this cookie-free endpoint; exact host/token checks follow.
$incominghost = strtolower($_SERVER['HTTP_HOST'] ?? '');
$incominghttps = !empty($_SERVER['HTTPS']) && strtolower($_SERVER['HTTPS']) !== 'off';
if (!$incominghttps || $incominghost === strtolower((string) parse_url($CFG->wwwroot, PHP_URL_HOST))) {
    http_response_code(403);
    header('Cache-Control: no-store');
    exit;
}
$CFG->reverseproxy = true;
$CFG->config_php_settings['reverseproxy'] = true;
define('ABORT_AFTER_CONFIG_CANCEL', true);
require($CFG->libdir . '/setup.php');

try {
    $parts = explode('/', ltrim((string) get_file_argument(), '/'), 3);
    if (count($parts) !== 3) {
        guard::reject('route');
    }
    [$launchid, $token, $path] = $parts;
    $action = optional_param('action', 'file', PARAM_ALPHA);
    $origin = $_SERVER['HTTP_ORIGIN'] ?? '';
    delivery::require_origin($launchid, $incominghost, $incominghttps, $origin);
    $record = attempt::authorise($launchid, $token);
    if ($action === 'commit') {
        http::require_post();
        if ($origin !== delivery::origin($launchid)) {
            guard::reject('origin');
        }
        $ack = attempt::commit($launchid, $token, http::body());
        try {
            \mod_nextpool\local\scorm\results::sync((int) $record->nextpoolid, (int) $record->userid);
        } catch (\Throwable $e) {
            // Checkpoint is durable. The scheduled reconciliation retries the derived result.
            $ack['resultspending'] = true;
        }
        http::respond($ack);
    }
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
        guard::reject('method');
    }
    if ($action === 'state') {
        $package = $DB->get_record('nextpool_scorm_package', ['id' => $record->packageid], '*', MUST_EXIST);
        http::respond(['revision' => (int) $record->revision, 'packageid' => (int) $record->packageid,
            'checkpoint' => json_decode($record->checkpoint), 'manifest' => json_decode($package->manifestjson)]);
    }

    $moodleorigin = (new \moodle_url($CFG->wwwroot))->get_scheme() . '://' .
        (new \moodle_url($CFG->wwwroot))->get_host();
    $port = (new \moodle_url($CFG->wwwroot))->get_port();
    if ($port) {
        $moodleorigin .= ':' . $port;
    }
    header_remove('X-Frame-Options');
    // Response CSP cannot be removed by package scripts manipulating iframe attributes.
    header('Content-Security-Policy: ' . \mod_nextpool\local\scorm\policy::content(
        $moodleorigin,
        delivery::origin($record->launchid)
    ));
    header('Referrer-Policy: no-referrer');
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: no-store');
    // Moodle's HTTPS file sender otherwise replaces no-store with max-age=10.
    header_register_callback(static function (): void {
        header('Cache-Control: private, no-store');
    });
    if ($action === 'asset') {
        $name = required_param('name', PARAM_ALPHA);
        header('Content-Type: ' . ($name === 'style' ? 'text/css' : 'text/javascript') . '; charset=utf-8');
        echo \mod_nextpool\local\scorm\player::asset($name);
        exit;
    }
    if ($action === 'player') {
        header('Content-Type: text/html; charset=utf-8');
        force_current_language($DB->get_field('user', 'lang', ['id' => $record->userid]));
        echo \mod_nextpool\local\scorm\player::html();
        exit;
    }
    if ($action !== 'file') {
        guard::reject('action');
    }
    $file = delivery::file($record, $path);
    send_stored_file($file, 0, 0, false, ['dontforcesvgdownload' => true]);
} catch (\Throwable $e) {
    http::respond(['result' => 'false', 'errorCode' => 101], 403);
}
