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
 * Authenticated, fixed runtime assets on the isolated content origin.
 * @package mod_nextpool
 * @copyright 2026 eLeDia GmbH
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class player {
    /**
     * Read an allowlisted local runtime asset, also during a pending recovery.
     * @param string $name Fixed asset identifier.
     * @return string
     */
    public static function asset(string $name): string {
        $files = ['engine' => '/thirdparty/scorm-again/scorm2004.min.js',
            'adapter' => '/scorm/adapter.js', 'runtime' => '/scorm/runtime.js', 'style' => '/scorm/runtime.css'];
        if (!isset($files[$name])) {
            guard::reject('runtime-asset');
        }
        return file_get_contents(dirname(__DIR__, 3) . $files[$name]);
    }

    /**
     * Render the isolated player without Moodle cookies, AMD loader or remote resources.
     * @return string
     */
    public static function html(): string {
        global $OUTPUT;
        $strings = [];
        foreach (['saved', 'unsaved', 'saving', 'error', 'ended', 'suspended', 'content'] as $key) {
            $strings[$key] = get_string('scorm_' . $key, 'mod_nextpool');
        }
        return $OUTPUT->render_from_template('mod_nextpool/scorm_runtime', [
            'language' => str_replace('_', '-', current_language()),
            'configuration' => json_encode(['strings' => $strings], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_QUOT),
        ]);
    }
}
