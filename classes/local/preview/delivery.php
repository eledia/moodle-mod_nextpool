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

namespace mod_nextpool\local\preview;

use local_nextpool\local\item_manager;
use local_nextpool\local\status;
use local_nextpool\local\version_manager;
use mod_nextpool\local\launcher;
use mod_nextpool\local\package;

/**
 * Package delivery without a course module or learner launch (F16 p176-c).
 *
 * @package   mod_nextpool
 * @copyright 2026 eLeDia GmbH
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class delivery {
    /**
     * Find the still-published version addressed by a signed token.
     *
     * @param string $value Signed token.
     * @return array|null Item, version and token payload, or null.
     */
    public static function resolve(string $value): ?array {
        global $DB;
        $payload = token::verify($value);
        if ($payload === null) {
            return null;
        }
        $version = $DB->get_record(version_manager::TABLE, ['id' => $payload['versionid'], 'status' => status::PUBLISHED]);
        $item = $version ? $DB->get_record(item_manager::TABLE, ['id' => $version->itemid, 'status' => status::PUBLISHED]) : false;
        return $item ? [$item, $version, $payload] : null;
    }

    /**
     * Resolve a safe package path. Version binding survives later publications until expiry.
     *
     * @param string $value Signed token.
     * @param string $path Package path.
     * @return \stored_file|null
     */
    public static function find_file(string $value, string $path): ?\stored_file {
        $target = self::resolve($value);
        if (!$target) {
            return null;
        }
        if ($target[0]->type === 'scorm') {
            return scorm::find_file($target[0], (int) $target[1]->id, $path);
        }
        return $target[0]->type === 'xapi' ? package::get_file($target[0], (int) $target[1]->id, $path) : null;
    }

    /**
     * Build an anonymous, no-op launch without calling the LRS.
     *
     * @param \stdClass $item Published item.
     * @param \stdClass $version Published version.
     * @param int $courseid Course id.
     * @return \moodle_url
     */
    public static function launch(\stdClass $item, \stdClass $version, int $courseid): \moodle_url {
        global $CFG;
        $value = token::issue($item, $version, $courseid);
        $manifest = package::extract($item, $version);
        return launcher::build_package_url('/mod/nextpool/preview_content.php/' . $value, [
            'endpoint' => (new \moodle_url('/mod/nextpool/preview_lrs.php/' . $value . '/'))->out(false),
            'auth' => 'Basic ' . base64_encode('preview:preview'),
            'actor' => ['objectType' => 'Agent', 'account' => ['homePage' => $CFG->wwwroot, 'name' => 'preview']],
            'registration' => \core\uuid::generate(),
        ], $manifest);
    }

    /**
     * Escape closes the containing modal; changing tabs pauses media without resetting the package.
     *
     * @param string $html Package HTML.
     * @param bool $scorm Include the no-network SCORM runtime.
     * @return string
     */
    public static function prepare_html(string $html, bool $scorm = false): string {
        $script = '<script>(function(){'
            . 'window.addEventListener("keydown",function(e){if(e.key==="Escape"){setTimeout(function(){'
            . 'if(!e.defaultPrevented){parent.postMessage({source:"local_nextpool_preview",type:"escape"},"*");}},0);}});'
            . 'window.addEventListener("message",function(e){if(!e.data){return;}'
            . 'if(e.source===parent&&e.data.type==="pause"){'
            . 'document.querySelectorAll("video,audio").forEach(function(m){m.pause();});'
            . 'document.querySelectorAll("iframe").forEach(function(f){'
            . 'if(f.contentWindow){f.contentWindow.postMessage({type:"pause"},"*");}});'
            . '}else if(e.data.source==="local_nextpool_preview"&&e.data.type==="escape"&&'
            . 'Array.from(document.querySelectorAll("iframe")).some(function(f){return f.contentWindow===e.source;})){'
            . 'parent.postMessage({source:"local_nextpool_preview",type:"escape"},"*");}});'
            . '})();</script>';
        if ($scorm) {
            $script .= scorm::runtime_script();
        }
        return launcher::add_compat_script(launcher::insert_script($html, $script));
    }
}
