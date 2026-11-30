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
 * Deliver the files of a launched xAPI package (plan §5.3).
 *
 * URL: content.php/<cmid>/<launch key or cmi5 session key>/<path in the package>. Works without a Moodle session:
 * the package runs in an opaque origin (CSP sandbox) and sends no cookies. Files are delivered
 * only while the launch credential is active and belongs to the course module, checked on every
 * request. Browsers may cache the files privately for a year (bug46): the URL holds the launch key,
 * and the files of a launched version never change. HTML pages are the exception: content.php
 * rewrites them (bug99), so they are not cached (bug233).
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

$parts = explode('/', ltrim(get_file_argument(), '/'), 3);
$file = null;
// The second part is the key of a TinCan launch credential, or s + the id of a cmi5 session (p220-k).
if (count($parts) === 3 && ctype_digit($parts[0]) && preg_match('/^s?[0-9a-f]{32}$/', $parts[1])) {
    try {
        $file = launcher::find_file((int) $parts[0], $parts[1], $parts[2]);
    } catch (moodle_exception $e) {
        if ($e->errorcode !== 'versiongone') {
            throw $e;
        }
        // The launched version is gone: say so instead of delivering another version (bug92).
        http_response_code(410);
        header('Content-Type: text/html; charset=utf-8');
        header('Cache-Control: private, no-store');
        $nonce = base64_encode(random_bytes(24));
        header("Content-Security-Policy: default-src 'none'; script-src 'nonce-$nonce'; frame-ancestors 'self'");
        header('X-Content-Type-Options: nosniff');
        header('Referrer-Policy: no-referrer');
        echo launcher::get_version_gone_page((int) $parts[0], $nonce);
        die;
    }
}
if (!$file) {
    send_header_404();
    die;
}

foreach (launcher::get_headers() as $name => $value) {
    header($name . ': ' . $value);
}
$filename = $file->get_filename();
// HTML pages get the sandbox compatibility script before their own scripts (bug99).
$ishtml = launcher::is_html_page($filename);
// The files of a launched version never change: the browser may keep them under the launch URL (bug46).
// HTML pages are rewritten here and may change with an upgrade: not cached (bug233).
send_file(
    $ishtml ? launcher::add_compat_script($file->get_content()) : $file,
    $filename,
    launcher::get_file_lifetime($filename),
    0,
    $ishtml,
    false,
    mimeinfo('type', $filename),
    false,
    launcher::get_send_options($filename)
);
