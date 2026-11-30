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
use mod_nextpool\local\cmi5\course_structure;
use mod_nextpool\local\cmi5\external_hosts;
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
        if ($manifest['format'] === package::FORMAT_CMI5) {
            $url = self::cmi5_url($value, $manifest['structure']['units'][0]);
            if ($url === null) {
                throw new \moodle_exception('cmi5externalblocked', 'mod_nextpool', '', '');
            }
            return $url;
        }
        return launcher::build_package_url('/mod/nextpool/preview_content.php/' . $value, [
            'endpoint' => (new \moodle_url('/mod/nextpool/preview_lrs.php/' . $value . '/'))->out(false),
            'auth' => 'Basic ' . base64_encode('preview:preview'),
            'actor' => ['objectType' => 'Agent', 'account' => ['homePage' => $CFG->wwwroot, 'name' => 'preview']],
            'registration' => \core\uuid::generate(),
        ], $manifest);
    }

    /**
     * Preview chapters of a cmi5 package with several units, one frame per unit (FR-M09-20, task230).
     *
     * External units whose address is not allowed any more are left out.
     *
     * @param \stdClass $item Published item.
     * @param \stdClass $version Published version.
     * @param int $courseid Course id.
     * @return array[] Each with title, url and frame (true).
     */
    public static function cmi5_chapters(\stdClass $item, \stdClass $version, int $courseid): array {
        $value = token::issue($item, $version, $courseid);
        $manifest = package::extract($item, $version);
        $chapters = [];
        foreach ($manifest['structure']['units'] as $unit) {
            $url = self::cmi5_url($value, $unit);
            if ($url !== null) {
                $chapters[] = ['title' => course_structure::text($unit['title']), 'url' => $url->out(false), 'frame' => true];
            }
        }
        return $chapters;
    }

    /**
     * Preview launch URL of a cmi5 unit: the stateless receiver plays fetch URL and LRS, the unit runs in Browse mode.
     *
     * @param string $value Signed token.
     * @param array $unit Unit of the course structure.
     * @return \moodle_url|null Null for an external unit whose address is not allowed.
     */
    public static function cmi5_url(string $value, array $unit): ?\moodle_url {
        global $CFG;
        if ($unit['external'] && !external_hosts::is_allowed($unit['url'])) {
            return null;
        }
        $query = [];
        $own = $unit['external'] ? parse_url($unit['url'], PHP_URL_QUERY) : parse_url('x:/' . $unit['url'], PHP_URL_QUERY);
        parse_str((string) $own, $query);
        $path = package::strip_query($unit['url']);
        $base = $unit['external'] ? $path : (new \moodle_url('/mod/nextpool/preview_content.php/' . $value . '/'
            . implode('/', array_map('rawurlencode', explode('/', $path)))))->out(false);
        $lrs = (new \moodle_url('/mod/nextpool/preview_lrs.php/' . $value . '/'))->out(false);
        return new \moodle_url($base, $query + [
            'endpoint' => $lrs,
            'fetch' => $lrs . 'fetch',
            'actor' => json_encode(['objectType' => 'Agent', 'account' => ['homePage' => $CFG->wwwroot, 'name' => 'preview']]),
            'registration' => \core\uuid::generate(),
            'activityId' => self::cmi5_activity_id($unit['hash']),
        ]);
    }

    /**
     * Activity id of a unit in the preview.
     *
     * @param string $hash Unit hash.
     * @return string
     */
    public static function cmi5_activity_id(string $hash): string {
        return (new \moodle_url('/mod/nextpool/preview_lrs.php', ['au' => $hash]))->out(false);
    }

    /**
     * Launch data of a unit in the preview: Browse mode, the unit's rule, a fresh session id (cmi5 10).
     *
     * @param \stdClass $item Published item.
     * @param \stdClass $version Published version.
     * @param string $activityid Activity id the unit asks for.
     * @return array|null Null if it is no unit of the version.
     */
    public static function cmi5_launch_data(\stdClass $item, \stdClass $version, string $activityid): ?array {
        $manifest = package::get_manifest($item, $version);
        if ($manifest === null || $manifest['format'] !== package::FORMAT_CMI5) {
            return null;
        }
        foreach ($manifest['structure']['units'] as $unit) {
            if (self::cmi5_activity_id($unit['hash']) !== $activityid) {
                continue;
            }
            $data = [
                'contextTemplate' => [
                    'contextActivities' => ['grouping' => [['id' => $unit['id'], 'objectType' => 'Activity']]],
                    'extensions' => ['https://w3id.org/xapi/cmi5/context/extensions/sessionid' => \core\uuid::generate()],
                ],
                'launchMode' => 'Browse',
                'moveOn' => $unit['moveon'],
            ];
            if ($unit['masteryscore'] !== null) {
                $data['masteryScore'] = $unit['masteryscore'];
            }
            if ($unit['launchparameters'] !== null) {
                $data['launchParameters'] = $unit['launchparameters'];
            }
            return $data;
        }
        return null;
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
