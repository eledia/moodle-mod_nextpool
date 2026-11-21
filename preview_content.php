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
 * Anonymous version-bound package delivery for catalogue previews (F16).
 *
 * @package   mod_nextpool
 * @copyright 2026 eLeDia GmbH
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('NO_MOODLE_COOKIES', true);
define('NO_DEBUG_DISPLAY', true);
require(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/filelib.php');

use mod_nextpool\local\launcher;
use mod_nextpool\local\preview\delivery;

$parts = explode('/', ltrim(get_file_argument(), '/'), 2);
$target = count($parts) === 2 ? delivery::resolve($parts[0]) : null;
$file = $target ? delivery::find_file($parts[0], $parts[1]) : null;
if (!$file) {
    http_response_code(404);
    header('Cache-Control: no-store');
    header("Content-Security-Policy: default-src 'none'; frame-ancestors 'self'");
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: no-referrer');
    if (isset($parts[1]) && launcher::is_html_page($parts[1])) {
        header('Content-Type: text/html; charset=utf-8');
        echo '<!doctype html><html><head><meta charset="utf-8"><title>'
            . s(get_string('previewexpired', 'mod_nextpool')) . '</title></head><body><p>'
            . s(get_string('previewexpired', 'mod_nextpool')) . '</p></body></html>';
    }
    die;
}
foreach (launcher::get_headers() as $name => $value) {
    header($name . ': ' . $value);
}
$filename = $file->get_filename();
$ishtml = launcher::is_html_page($filename);
$payload = $target[2];
$lifetime = max(0, $payload['expires'] - time());
send_file(
    $ishtml ? delivery::prepare_html($file->get_content(), $target[0]->type === 'scorm') : $file,
    $filename,
    $lifetime,
    0,
    $ishtml,
    false,
    mimeinfo('type', $filename),
    false,
    ['cacheability' => 'private', 'immutable' => false]
);
