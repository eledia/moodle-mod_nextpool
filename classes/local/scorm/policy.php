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

namespace mod_nextpool\local\scorm;

/**
 * Response-enforced isolation for the SCORM runtime and its package documents.
 * @package mod_nextpool
 * @copyright 2026 eLeDia GmbH
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class policy {
    /**
     * Restrict frame navigation to the guarded content endpoint on this launch host.
     * @param string $origin Validated origin from delivery::origin().
     * @return string CSP header value.
     */
    public static function launcher(string $origin): string {
        return "frame-src " . $origin . "/mod/nextpool/scorm_content.php/; object-src 'none'";
    }

    /**
     * Sandbox every served document, including when opened directly or reloaded.
     * Same-origin scripting is required between engine and SCO, never with Moodle.
     * @param string $moodleorigin Trusted Moodle origin without a path.
     * @param string $contentorigin Validated per-launch origin.
     * @return string CSP header value.
     */
    public static function content(string $moodleorigin, string $contentorigin): string {
        return "default-src 'self'; script-src 'self' 'unsafe-inline' 'unsafe-eval'; " .
            "img-src 'self' data:; media-src 'self' blob:; connect-src 'self'; object-src 'none'; " .
            "base-uri 'none'; form-action 'none'; frame-ancestors " . $moodleorigin . " 'self'; " .
            "frame-src " . $contentorigin . "/mod/nextpool/scorm_content.php/; " .
            "sandbox allow-scripts allow-same-origin";
    }
}
