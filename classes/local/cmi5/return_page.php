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

namespace mod_nextpool\local\cmi5;

/**
 * Return page of cmi5 units (q208), without Moodle session and theme.
 *
 * @package   mod_nextpool
 * @copyright 2026 eLeDia GmbH
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class return_page {
    /**
     * Send the headers and return the HTML of the page.
     *
     * @param int $cmid Course module id (the page only links to the activity; it shows no data of it).
     * @return string HTML.
     */
    public static function send(int $cmid): string {
        $nonce = base64_encode(random_bytes(24));
        if (!headers_sent()) {
            header('Content-Type: text/html; charset=utf-8');
            header('Cache-Control: private, no-store');
            header("Content-Security-Policy: default-src 'none'; script-src 'nonce-$nonce'; frame-ancestors 'self'");
            header('X-Content-Type-Options: nosniff');
            header('Referrer-Policy: no-referrer');
        }
        return self::html($cmid, $nonce);
    }

    /**
     * HTML of the page.
     *
     * @param int $cmid Course module id.
     * @param string $nonce Script nonce.
     * @return string
     */
    public static function html(int $cmid, string $nonce): string {
        $url = (new \moodle_url('/mod/nextpool/view.php', ['id' => $cmid]))->out(false);
        $script = "if (window.parent !== window) { window.parent.postMessage({type: 'nextpool-back'}, '*'); }";
        return '<!DOCTYPE html><html lang="' . s(current_language()) . '"><head><meta charset="utf-8">'
            . '<meta name="viewport" content="width=device-width, initial-scale=1">'
            . '<title>' . s(get_string('cmi5returntitle', 'mod_nextpool')) . '</title></head><body>'
            . '<main><p role="status">' . s(get_string('cmi5returnclose', 'mod_nextpool')) . '</p>'
            . '<p><a href="' . s($url) . '" target="_top">' . s(get_string('cmi5returnlink', 'mod_nextpool')) . '</a></p></main>'
            . '<script nonce="' . s($nonce) . '">' . $script . '</script></body></html>';
    }
}
