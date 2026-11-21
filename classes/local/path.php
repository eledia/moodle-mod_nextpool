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

namespace mod_nextpool\local;

/**
 * Safe relative paths inside an xAPI package.
 *
 * @package   mod_nextpool
 * @copyright 2026 eLeDia GmbH
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class path {
    /**
     * Whether a path stays inside the package: relative, no "." or ".." segments, no empty segments,
     * no backslashes, no scheme and no control characters.
     *
     * A trailing slash (a directory entry in a ZIP file) is allowed.
     *
     * @param string $path Path as written in the package.
     * @return bool
     */
    public static function is_safe(string $path): bool {
        if ($path === '' || $path[0] === '/' || str_contains($path, '\\') || preg_match('/[\x00-\x1f\x7f]/', $path)) {
            return false;
        }
        if (preg_match('#^[a-z][a-z0-9+.-]*:#i', $path)) {
            return false;
        }
        $segments = explode('/', str_ends_with($path, '/') ? substr($path, 0, -1) : $path);
        foreach ($segments as $segment) {
            if ($segment === '' || $segment === '.' || $segment === '..') {
                return false;
            }
        }
        return true;
    }

    /**
     * Split a safe file path into the file path and file name of the file API.
     *
     * @param string $path Safe relative path, e.g. "assets/style.css".
     * @return array{0:string,1:string} File path ("/assets/") and file name ("style.css").
     */
    public static function split(string $path): array {
        $pos = strrpos($path, '/');
        if ($pos === false) {
            return ['/', $path];
        }
        return ['/' . substr($path, 0, $pos + 1), substr($path, $pos + 1)];
    }
}
