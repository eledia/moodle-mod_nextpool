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

use local_eledia_lrs\api;
use local_nextpool\local\item_manager;
use local_nextpool\local\placement_manager;
use local_nextpool\local\version_manager;

/**
 * Launch of a Nextpool activity and delivery of its package files (plan §5.3).
 *
 * The domain layer: callers check login and capabilities.
 *
 * @package   mod_nextpool
 * @copyright 2026 eLeDia GmbH
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class launcher {
    /**
     * Placement, item and applied version of an activity.
     *
     * @param int $cmid Course module id.
     * @return \stdClass|null Object with placement, item and version; null if the activity has no placement
     *     or its item or version is gone (e.g. after a restore on another site).
     */
    public static function get_target(int $cmid): ?\stdClass {
        $placement = placement_manager::get_by_cmid($cmid);
        if (!$placement) {
            return null;
        }
        try {
            $item = item_manager::get((int) $placement->itemid);
            $version = version_manager::get((int) $placement->appliedversionid);
        } catch (\dml_missing_record_exception $e) {
            return null;
        }
        return (object) ['placement' => $placement, 'item' => $item, 'version' => $version];
    }

    /**
     * Why an activity has nothing to launch (U-21).
     *
     * @param int $cmid Course module id.
     * @return string|null One of noplacement, itemmissing or versionmissing; null if there is a target.
     */
    public static function get_unavailable_reason(int $cmid): ?string {
        $placement = placement_manager::get_by_cmid($cmid);
        if (!$placement) {
            return 'noplacement';
        }
        try {
            item_manager::get((int) $placement->itemid);
        } catch (\dml_missing_record_exception $e) {
            return 'itemmissing';
        }
        try {
            version_manager::get((int) $placement->appliedversionid);
        } catch (\dml_missing_record_exception $e) {
            return 'versionmissing';
        }
        return null;
    }

    /**
     * Start the content for a user: unpack the applied version if needed, create a launch credential
     * and build the TinCan launch URL.
     *
     * @param \cm_info $cm Course module.
     * @param int $userid Learner.
     * Triggers content_launched with version and display mode (bug50, task19).
     *
     * @return \stdClass Object with url (\moodle_url, contains the credential secret), key (public key of the
     *     launch credential), title (item title) and restarted (true if saved progress was discarded after
     *     an update, q13).
     * @throws \moodle_exception contentunavailable if there is nothing to launch.
     */
    public static function start(\cm_info $cm, int $userid): \stdClass {
        $target = self::get_target((int) $cm->id);
        if ($target === null) {
            throw new \moodle_exception('contentunavailable', 'mod_nextpool');
        }
        $manifest = package::extract($target->item, $target->version);
        $restarted = results::restart_if_updated($userid, $cm, (int) $target->version->versionnr);
        $launch = api::create_launch(
            $userid,
            (int) $cm->id,
            (string) $target->item->uuid,
            (int) $target->version->versionnr
        );
        \mod_nextpool\event\content_launched::create([
            'context' => \context_module::instance((int) $cm->id),
            'objectid' => (int) $cm->instance,
            'userid' => $userid,
            'other' => [
                'versionnr' => (int) $target->version->versionnr,
                'restarted' => $restarted,
                'display' => self::get_display((int) $cm->instance),
            ],
        ])->trigger();
        return (object) [
            'url' => self::build_url((int) $cm->id, $launch, $manifest),
            'key' => self::get_key($launch),
            'title' => (string) $target->item->title,
            'restarted' => $restarted,
        ];
    }

    /**
     * Display mode of an activity as logged with a start (task19).
     *
     * @param int $instanceid Id of the nextpool record.
     * @return string rules::DISPLAY_EMBED or rules::DISPLAY_WINDOW.
     */
    private static function get_display(int $instanceid): string {
        global $DB;
        $display = (string) $DB->get_field('nextpool', 'display', ['id' => $instanceid]);
        return $display === rules::DISPLAY_WINDOW ? rules::DISPLAY_WINDOW : rules::DISPLAY_EMBED;
    }

    /**
     * Public key of the launch credential.
     *
     * @param array $launch Result of api::create_launch().
     * @return string
     */
    private static function get_key(array $launch): string {
        [$key] = explode(':', (string) base64_decode(substr($launch['auth'], strlen('Basic '))), 2);
        return $key;
    }

    /**
     * Message for a start that failed.
     *
     * Learners get a general message; people who manage the activity also see why, e.g. that the
     * package is invalid or its snapshot is missing (bug63, Q-21).
     *
     * @param \moodle_exception $e Exception thrown by start().
     * @param \context_module $context Context of the activity.
     * @return string
     */
    public static function get_error_message(\moodle_exception $e, \context_module $context): string {
        if ($e->errorcode === 'contentunavailable') {
            return get_string('contentunavailable', 'mod_nextpool');
        }
        // An external cmi5 unit whose address was taken off the list (q216): learners see that it is unavailable.
        $key = $e->errorcode === 'cmi5externalblocked' ? 'cmi5unitunavailable' : 'error_launch';
        $message = get_string($key, 'mod_nextpool');
        if (has_capability('moodle/course:manageactivities', $context)) {
            $message .= ' ' . get_string('error_launch_reason', 'mod_nextpool', s($e->getMessage()));
        }
        return $message;
    }

    /**
     * TinCan launch URL: content.php/<cmid>/<key>/<launch path>?endpoint=…&auth=…&actor=…&registration=…&activity_id=….
     *
     * @param int $cmid Course module id.
     * @param array $launch Result of api::create_launch().
     * @param array $manifest Launch data of the package, see package::validate().
     * @return \moodle_url
     */
    public static function build_url(int $cmid, array $launch, array $manifest): \moodle_url {
        $key = self::get_key($launch);
        return self::build_package_url('/mod/nextpool/content.php/' . $cmid . '/' . $key, $launch, $manifest);
    }

    /**
     * Build the same package URL for a course launch and an anonymous preview, including query and hash route.
     *
     * @param string $basepath Path of the content endpoint and its capability.
     * @param array $launch Endpoint, auth, actor and registration.
     * @param array $manifest Validated manifest.
     * @return \moodle_url
     */
    public static function build_package_url(string $basepath, array $launch, array $manifest): \moodle_url {
        $launchfile = package::strip_query($manifest['launch']);
        $params = [];
        $query = (string) parse_url('x:/' . $manifest['launch'], PHP_URL_QUERY);
        if ($query !== '') {
            parse_str($query, $params);
        }
        $params = [
            'endpoint' => $launch['endpoint'],
            'auth' => $launch['auth'],
            'actor' => json_encode($launch['actor'], JSON_UNESCAPED_SLASHES),
            'registration' => $launch['registration'],
            // The package reports on the activity of its own manifest; the credential ties it to the course module.
            'activity_id' => $manifest['activityid'],
        ] + $params;
        $path = rtrim($basepath, '/') . '/' . implode('/', array_map('rawurlencode', explode('/', $launchfile)));
        // Always as path: relative links inside the package resolve against it, whatever slasharguments says.
        $url = new \moodle_url($path, $params);
        // Single-page packages start on a route of the launch file, e.g. index.html#/start (bug47).
        $fragment = parse_url('x:/' . $manifest['launch'], PHP_URL_FRAGMENT);
        if (is_string($fragment) && $fragment !== '') {
            $url->set_anchor(rawurldecode($fragment));
        }
        return $url;
    }

    /**
     * Browser cache lifetime of package files in seconds: one year (bug46).
     *
     * The URL holds the key of one launch and the files of a launched version never change, so the
     * browser may keep them; never in shared caches (private). Not for HTML pages, see get_file_lifetime().
     */
    public const FILE_LIFETIME = YEARSECS;

    /**
     * Browser cache lifetime of a package file in seconds (bug46, bug233).
     *
     * HTML pages are rewritten on delivery (compatibility script, bug99), so their content can change
     * under the same URL with a plugin upgrade: they are not cached (send_file() then sends no-cache
     * headers, over HTTPS at most a few seconds). All other files keep the long cache.
     *
     * @param string $filename File name in the package.
     * @return int Seconds; 0 for no browser cache.
     */
    public static function get_file_lifetime(string $filename): int {
        return self::is_html_page($filename) ? 0 : self::FILE_LIFETIME;
    }

    /**
     * Find the package file a launch asks for.
     *
     * Only while the launch credential is active and belongs to this course module (M01.AC05): the
     * credential is checked on every request, also when the target comes from the cache.
     * Files come from the version that was launched, so an update during a session does not mix versions.
     * The resolved target is cached per launch key (cache contenttarget, bug46), so that a package file
     * needs two database reads: the credential and the file.
     *
     * @param int $cmid Course module id from the URL.
     * @param string $key Public key of the launch credential from the URL.
     * @param string $path Relative path in the package.
     * @return \stored_file|null
     * @throws \moodle_exception versiongone if the launched version no longer exists: never fall back to
     *     another version (bug92).
     */
    public static function find_file(int $cmid, string $key, string $path): ?\stored_file {
        $sessionuuid = cmi5\launcher::session_from_key($key);
        $credential = $sessionuuid === null ? api::get_launch($key) : self::get_cmi5_target($sessionuuid);
        if (!$credential || (int) $credential->cmid !== $cmid) {
            return null;
        }
        $cache = \cache::make('mod_nextpool', 'contenttarget');
        $cached = $cache->get($key);
        if (is_array($cached) && (int) $cached['cmid'] === $cmid) {
            $file = package::get_file((object) ['contextid' => $cached['contextid']], (int) $cached['versionid'], $path);
            if ($file) {
                return $file;
            }
            // Missing file, or the package moved or is gone: resolve again instead of trusting the cache.
            $cache->delete($key);
        }
        $resolved = self::resolve_launched_version($cmid, $credential);
        if ($resolved === null) {
            return null;
        }
        [$item, $versionid] = $resolved;
        $cache->set($key, ['cmid' => $cmid, 'contextid' => (int) $item->contextid, 'versionid' => $versionid]);
        return package::get_file($item, $versionid, $path);
    }

    /**
     * Whether the applied version of an activity is a cmi5 package (M09).
     *
     * @param \cm_info $cm Course module.
     * @return bool False also if there is nothing to launch.
     */
    public static function is_cmi5(\cm_info $cm): bool {
        $target = self::get_target((int) $cm->id);
        if ($target === null) {
            return false;
        }
        $manifest = package::get_manifest($target->item, $target->version) ?? package::extract($target->item, $target->version);
        return $manifest['format'] === package::FORMAT_CMI5;
    }

    /**
     * Launch data of a cmi5 session for the delivery of unit files (p220-k): learner, course module and version.
     *
     * Files are delivered while the session is not abandoned and not older than the launch lifetime. The session key
     * in the URL holds no permission for the LRS: the unit fetches its credential separately (fetch.php).
     *
     * @param string $sessionuuid Session id from the content key.
     * @return \stdClass|null Object with cmid, userid and versionnr; null if the session cannot deliver files.
     */
    private static function get_cmi5_target(string $sessionuuid): ?\stdClass {
        $session = api::get_cmi5_session($sessionuuid);
        $ttl = \local_eledia_lrs\local\credential_manager::get_launch_ttl();
        if (!$session || $session->state === 'abandoned' || (int) $session->timelaunched + $ttl < time()) {
            return null;
        }
        return (object) ['cmid' => (int) $session->cmid, 'userid' => (int) $session->userid, 'versionnr' => $session->versionnr];
    }

    /**
     * Item and version id of the version a launch delivers.
     *
     * The version comes from the launch credential (bug146): after an update, a launch in a second tab
     * changes the registration, but the first tab keeps the files of the version it started with.
     * Credentials from before the LRS kept the version fall back to the registration.
     *
     * @param int $cmid Course module id.
     * @param \stdClass $credential Active launch credential (api::get_launch()).
     * @return array|null [item record, version id]; null if the activity has nothing to launch.
     * @throws \moodle_exception versiongone if the launched version no longer exists (bug92).
     */
    private static function resolve_launched_version(int $cmid, \stdClass $credential): ?array {
        $target = self::get_target($cmid);
        if ($target === null) {
            return null;
        }
        $versionid = (int) $target->version->id;
        $versionnr = isset($credential->versionnr) ? (int) $credential->versionnr
            : api::get_launched_versionnr((int) $credential->userid, $cmid);
        if ($versionnr && $versionnr !== (int) $target->version->versionnr) {
            $versionid = null;
            // Through the API of local_nextpool, not its table (bug45).
            foreach (version_manager::get_versions((int) $target->item->id) as $version) {
                if ((int) $version->versionnr === $versionnr) {
                    $versionid = (int) $version->id;
                    break;
                }
            }
            if ($versionid === null) {
                throw new \moodle_exception('versiongone', 'mod_nextpool');
            }
        }
        return [$target->item, $versionid];
    }

    /**
     * Options for send_file() of a package file (bug46, bug233).
     *
     * Long browser cache under the URL of the launch, only in the browser (private, never public).
     * HTML pages are never immutable: they are rewritten on delivery (bug99).
     *
     * @param string $filename File name in the package.
     * @return array
     */
    public static function get_send_options(string $filename): array {
        return ['cacheability' => 'private', 'immutable' => !self::is_html_page($filename)];
    }

    /**
     * Whether a package file is an HTML page that gets the sandbox compatibility script (bug99).
     *
     * @param string $filename File name in the package.
     * @return bool
     */
    public static function is_html_page(string $filename): bool {
        return (bool) preg_match('/\.html?$/i', $filename);
    }

    /**
     * Script that keeps authoring-tool packages running in the opaque origin of the sandbox (bug99).
     *
     * Without allow-same-origin, reading navigator.serviceWorker, document.cookie, localStorage or
     * sessionStorage throws a SecurityError. Packages such as Articulate Rise read them unguarded while
     * loading and stop with an empty page. The script replaces only what throws: no service worker,
     * cookies and storage in memory for this page. Nothing leaves the page, and the sandbox stays as it is.
     *
     * @return string Inline script element.
     */
    public static function get_compat_script(): string {
        return '<script>/* mod_nextpool sandbox compatibility (bug99) */(function(){' .
            'function throws(read){try{read();return false;}catch(e){return true;}}' .
            'function memory(){var d={};return{' .
            'getItem:function(k){k=String(k);return Object.prototype.hasOwnProperty.call(d,k)?d[k]:null;},' .
            'setItem:function(k,v){d[String(k)]=String(v);},' .
            'removeItem:function(k){delete d[String(k)];},' .
            'clear:function(){d={};},' .
            'key:function(i){var k=Object.keys(d);return i<k.length?k[i]:null;},' .
            'get length(){return Object.keys(d).length;}};}' .
            'if(throws(function(){return navigator.serviceWorker;})){' .
            'Object.defineProperty(Navigator.prototype,"serviceWorker",{configurable:true,get:function(){return undefined;}});}' .
            'if(throws(function(){return document.cookie;})){var jar={};' .
            'Object.defineProperty(Document.prototype,"cookie",{configurable:true,' .
            'get:function(){return Object.keys(jar).map(function(k){return k+"="+jar[k];}).join("; ");},' .
            'set:function(v){var p=String(v).split(";")[0],i=p.indexOf("=");if(i>0){jar[p.slice(0,i).trim()]=p.slice(i+1);}}});}' .
            '["localStorage","sessionStorage"].forEach(function(n){' .
            'if(throws(function(){return window[n];})){var s=memory();' .
            'Object.defineProperty(window,n,{configurable:true,get:function(){return s;}});}});' .
            '})();</script>';
    }

    /**
     * Put the compatibility script before every other script of an HTML page (bug99).
     *
     * Right after the opening head element; without one after the html element; otherwise at the start.
     * A leading byte order mark or doctype stays in front.
     *
     * @param string $html Content of the page.
     * @return string
     */
    public static function add_compat_script(string $html): string {
        return self::insert_script($html, self::get_compat_script());
    }

    /**
     * Insert trusted runtime scripts before package scripts while preserving the document mode.
     *
     * @param string $html Package page.
     * @param string $script Trusted script markup.
     * @return string
     */
    public static function insert_script(string $html, string $script): string {
        foreach (['/<head(\s[^>]*)?>/i', '/<html(\s[^>]*)?>/i'] as $pattern) {
            if (preg_match($pattern, $html, $match, PREG_OFFSET_CAPTURE)) {
                $end = $match[0][1] + strlen($match[0][0]);
                return substr($html, 0, $end) . $script . substr($html, $end);
            }
        }
        preg_match('/^(\xEF\xBB\xBF)?\s*(<!doctype[^>]*>)?/i', $html, $match);
        $end = strlen($match[0] ?? '');
        return substr($html, 0, $end) . $script . substr($html, $end);
    }

    /**
     * Page shown instead of a package file when the launched version is gone (bug92).
     *
     * The parent handles a fixed back-navigation message; the content sandbox stays intact.
     *
     * @param int $cmid Course module id.
     * @param string $nonce Nonce authorised by the error response CSP.
     * @return string Complete HTML document.
     */
    public static function get_version_gone_page(int $cmid, string $nonce = ''): string {
        $url = new \moodle_url('/mod/nextpool/view.php', ['id' => $cmid]);
        $message = s(get_string('versiongone', 'mod_nextpool'));
        $lang = s(str_replace('_', '-', current_language()));
        $link = \html_writer::link($url, get_string('versiongone_link', 'mod_nextpool'), ['id' => 'nextpool-back']);
        return '<!DOCTYPE html><html lang="' . $lang . '"><head><meta charset="utf-8"><title>' . $message .
            '</title></head><body><main><p>' . $message . '</p><p>' . $link . '</p></main>' .
            '<script nonce="' . s($nonce) . '">document.getElementById("nextpool-back").addEventListener("click",function(e){' .
            'if(window.parent!==window){e.preventDefault();window.parent.postMessage({type:"nextpool-back"},"*");}' .
            '});</script></body></html>';
    }

    /**
     * Headers of every package file response (bug06: active content never in the Moodle origin).
     *
     * The sandbox without allow-same-origin gives the package an opaque origin: it reaches neither
     * Moodle cookies nor the DOM of the Moodle page. CORS is open because the package then loads
     * its own files and reports to the LRS from that opaque origin.
     *
     * @return array<string,string>
     */
    public static function get_headers(): array {
        return [
            'Content-Security-Policy' => "sandbox allow-scripts allow-forms allow-popups allow-modals; frame-ancestors 'self'",
            'X-Content-Type-Options' => 'nosniff',
            'Referrer-Policy' => 'no-referrer',
            'Access-Control-Allow-Origin' => '*',
        ];
    }
}
