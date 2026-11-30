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

use local_eledia_lrs\api;
use mod_nextpool\local\launcher as tincan_launcher;
use mod_nextpool\local\package;
use mod_nextpool\local\results;
use mod_nextpool\local\rules;

/**
 * Launch of a cmi5 assignable unit (cmi5 8, 10; M09, task226, adr34, adr35).
 *
 * The LRS starts the session (abandons the open one, writes LMS.LaunchData and launched); the launch URL carries
 * endpoint, fetch, actor, registration and activityId (cmi5 8.1), but no credential: the unit fetches it once
 * (fetch.php). Units in the package are delivered by content.php under the session key s<session id without dashes>
 * (p220-k); external units are loaded from their own address after the address list was checked again (q216).
 *
 * @package   mod_nextpool
 * @copyright 2026 eLeDia GmbH
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class launcher {
    /**
     * Id the platform generates for a unit, block or the course (adr35).
     *
     * @param int $cmid Course module id.
     * @param string $kind au, block or cmi5course.
     * @param string $hash Hash of the publisher id, see course_structure::hash().
     * @return string IRI.
     */
    public static function object_iri(int $cmid, string $kind, string $hash): string {
        return (new \moodle_url('/mod/nextpool/view.php', ['id' => $cmid, $kind => $hash]))->out(false);
    }

    /**
     * Launch mode of a person (q203): Normal with the attempt capability, else Browse.
     *
     * @param \context_module $context Context of the activity.
     * @param int $userid User.
     * @return string
     */
    public static function get_launch_mode(\context_module $context, int $userid): string {
        return has_capability('mod/nextpool:attempt', $context, $userid, false) ? 'Normal' : 'Browse';
    }

    /**
     * The unit to launch: the given one, or the only unit of the package.
     *
     * @param array $structure Course structure.
     * @param string $hash Unit hash; '' for the only unit.
     * @return array
     * @throws \moodle_exception cmi5unitmissing if there is no such unit or no hash for a package with several.
     */
    public static function get_unit(array $structure, string $hash): array {
        if ($hash === '' && count($structure['units']) === 1) {
            return $structure['units'][0];
        }
        $unit = $hash === '' ? null : course_structure::get_unit($structure, $hash);
        if ($unit === null) {
            throw new \moodle_exception('cmi5unitmissing', 'mod_nextpool');
        }
        return $unit;
    }

    /**
     * Whether a unit opens in its own window: when the unit asks for it or the activity is shown in a new window.
     *
     * @param array $unit Unit.
     * @param string $display Display of the activity.
     * @return bool
     */
    public static function opens_window(array $unit, string $display): bool {
        return $display === rules::DISPLAY_WINDOW || $unit['launchmethod'] === course_structure::LAUNCH_OWNWINDOW;
    }

    /**
     * Launch a unit for a learner.
     *
     * @param \cm_info $cm Course module of the activity.
     * @param int $userid Learner.
     * @param string $hash Unit hash; '' for the only unit.
     * @return \stdClass url (\moodle_url, no credential), title, window (bool), restarted (bool), session (id).
     * @throws \moodle_exception contentunavailable, cmi5unitmissing or cmi5externalblocked.
     */
    public static function start(\cm_info $cm, int $userid, string $hash): \stdClass {
        global $DB;
        $target = tincan_launcher::get_target((int) $cm->id);
        if ($target === null) {
            throw new \moodle_exception('contentunavailable', 'mod_nextpool');
        }
        $manifest = package::extract($target->item, $target->version);
        if ($manifest['format'] !== package::FORMAT_CMI5) {
            throw new \moodle_exception('contentunavailable', 'mod_nextpool');
        }
        $unit = self::get_unit($manifest['structure'], $hash);
        if ($unit['external'] && !external_hosts::is_allowed($unit['url'])) {
            throw new \moodle_exception('cmi5externalblocked', 'mod_nextpool', '', external_hosts::get_host($unit['url']));
        }
        $context = \context_module::instance((int) $cm->id);
        $versionnr = (int) $target->version->versionnr;
        $restarted = results::restart_if_updated($userid, $cm, $versionnr);
        $sessionuuid = \core\uuid::generate();
        [$base, $query] = self::split_url($unit, (int) $cm->id, $sessionuuid);
        $launch = api::start_cmi5_session($userid, (int) $cm->id, (string) $target->item->uuid, $versionnr, [
            'auiri' => self::object_iri((int) $cm->id, 'au', $unit['hash']),
            'publisherid' => $unit['id'],
            'launchmode' => self::get_launch_mode($context, $userid),
            'moveon' => $unit['moveon'],
            'masteryscore' => $unit['masteryscore'],
            'launchurl' => $base,
            'returnurl' => (new \moodle_url('/mod/nextpool/return.php', ['id' => $cm->id]))->out(false),
            'launchparameters' => $unit['launchparameters'],
            'entitlementkey' => $unit['entitlementkey'],
            'sessionuuid' => $sessionuuid,
        ]);
        $nextpool = $DB->get_record('nextpool', ['id' => $cm->instance], 'id, display', MUST_EXIST);
        $window = self::opens_window($unit, (string) $nextpool->display);
        \mod_nextpool\event\content_launched::create([
            'context' => $context,
            'objectid' => (int) $cm->instance,
            'userid' => $userid,
            'other' => [
                'versionnr' => $versionnr,
                'restarted' => $restarted,
                'display' => $window ? rules::DISPLAY_WINDOW : rules::DISPLAY_EMBED,
            ],
        ])->trigger();
        $query += [
            'endpoint' => $launch['endpoint'],
            'fetch' => $launch['fetch'],
            'actor' => json_encode($launch['actor'], JSON_UNESCAPED_SLASHES),
            'registration' => $launch['registration'],
            'activityId' => $launch['activityid'],
        ];
        $url = new \moodle_url($base, $query);
        // Single-page units may start on a route of their file, e.g. index.html#/start (as bug47 for TinCan).
        $fragment = parse_url($unit['url'], PHP_URL_FRAGMENT);
        if (is_string($fragment) && $fragment !== '') {
            $url->set_anchor(rawurldecode($fragment));
        }
        return (object) [
            'url' => $url,
            'title' => course_structure::text($unit['title']) ?: (string) $target->item->title,
            'window' => $window,
            'restarted' => $restarted,
            'session' => $launch['session'],
        ];
    }

    /**
     * Content key of a session for content.php (p220-k).
     *
     * @param string $sessionuuid Session id.
     * @return string s followed by 32 hex characters.
     */
    public static function content_key(string $sessionuuid): string {
        return 's' . str_replace('-', '', strtolower($sessionuuid));
    }

    /**
     * Session id from a content key, see content_key().
     *
     * @param string $key Content key.
     * @return string|null Null if it is no session key.
     */
    public static function session_from_key(string $key): ?string {
        if (!preg_match('~^s([0-9a-f]{8})([0-9a-f]{4})([0-9a-f]{4})([0-9a-f]{4})([0-9a-f]{12})$~', $key, $m)) {
            return null;
        }
        return implode('-', array_slice($m, 1));
    }

    /**
     * Launch URL of a unit without the cmi5 parameters, and the unit's own query parameters (cmi5 8.1, 13.1.4).
     *
     * @param array $unit Unit.
     * @param int $cmid Course module id.
     * @param string $sessionuuid Session id.
     * @return array{0:string,1:array} Absolute URL without query string; query parameters of the unit's URL.
     */
    private static function split_url(array $unit, int $cmid, string $sessionuuid): array {
        $url = $unit['url'];
        $query = [];
        $own = $unit['external'] ? parse_url($url, PHP_URL_QUERY) : parse_url('x:/' . $url, PHP_URL_QUERY);
        parse_str((string) $own, $query);
        $path = package::strip_query($url);
        if ($unit['external']) {
            return [$path, $query];
        }
        // Always as path: relative links inside the package resolve against it, whatever slasharguments says.
        $segments = array_map('rawurlencode', explode('/', $path));
        $base = (new \moodle_url('/mod/nextpool/content.php/' . $cmid . '/' . self::content_key($sessionuuid) . '/'
            . implode('/', $segments)))->out(false);
        return [$base, $query];
    }
}
