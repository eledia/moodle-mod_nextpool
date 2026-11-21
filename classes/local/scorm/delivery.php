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
 * Per-launch content origin and file authorisation.
 *
 * @package mod_nextpool
 * @copyright 2026 eLeDia GmbH
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class delivery {
    /**
     * Build the only allowed content origin for this launch.
     * @param string $launchid Random launch identifier.
     * @return string HTTPS origin.
     */
    public static function origin(string $launchid): string {
        $template = (string) get_config('mod_nextpool', 'scormorigin');
        if (!preg_match('/^[a-f0-9]{32}$/D', $launchid)) {
            guard::reject('content-origin');
        }
        $problem = self::template_problem($template);
        if ($problem !== null) {
            guard::reject($problem);
        }
        return str_replace('{launch}', $launchid, $template);
    }

    /**
     * Whether the content origin setting allows launches (bug83).
     * @return bool
     */
    public static function is_configured(): bool {
        return self::template_problem((string) get_config('mod_nextpool', 'scormorigin')) === null;
    }

    /**
     * Notice instead of the start button while the content origin is not usable (bug83).
     *
     * Learners read that the content is not available yet; people who manage the activity
     * also read why, with a link to the setting.
     *
     * @param \context $context Context of the activity.
     * @return string HTML.
     */
    public static function origin_notice(\context $context): string {
        global $OUTPUT;
        if (!has_capability('moodle/course:manageactivities', $context)) {
            return $OUTPUT->notification(get_string('scorm_notavailable', 'mod_nextpool'), 'info', false);
        }
        $url = new \moodle_url('/admin/settings.php', ['section' => 'modsettingnextpool'], 'admin-scormorigin');
        $link = \html_writer::link($url, get_string('scormorigin', 'mod_nextpool'));
        return $OUTPUT->notification(get_string('scorm_originmissing', 'mod_nextpool', $link), 'warning', false);
    }

    /**
     * Check a content origin template: HTTPS, wildcard host {launch} on a domain separate from Moodle.
     * @param string $template Template such as https://{launch}.content.example.
     * @return string|null Reason it is not usable (content-origin, content-domain, content-cookie-domain); null if usable.
     */
    public static function template_problem(string $template): ?string {
        global $CFG;
        if (!preg_match('~^https://\{launch\}\.([a-z0-9][a-z0-9.-]*[a-z0-9])$~D', $template, $matches)) {
            return 'content-origin';
        }
        $domain = $matches[1];
        if (strlen($domain) > 220 || !filter_var($domain, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME)) {
            return 'content-origin';
        }
        $moodlehost = strtolower((string) parse_url($CFG->wwwroot, PHP_URL_HOST));
        // Never share a cookie parent with Moodle; deployment must use a separate domain.
        $parts = explode('.', $moodlehost);
        $suffix = count($parts) > 1 ? implode('.', array_slice($parts, -2)) : $moodlehost;
        if (
            str_ends_with($domain, '.' . $suffix) || $domain === $suffix ||
                str_ends_with($moodlehost, '.' . $domain) || $domain === $moodlehost
        ) {
            return 'content-domain';
        }
        if (!empty($CFG->sessioncookiedomain)) {
            $cookie = ltrim(strtolower($CFG->sessioncookiedomain), '.');
            if ($domain === $cookie || str_ends_with($domain, '.' . $cookie)) {
                return 'content-cookie-domain';
            }
        }
        return null;
    }

    /**
     * Match the actual request host, not a client-controlled forwarded host.
     * @param string $launchid Launch identifier.
     * @param string $host HTTP Host.
     * @param bool $https Whether this request is HTTPS.
     * @param string $origin Optional Origin header on writes.
     * @return void
     */
    public static function require_origin(string $launchid, string $host, bool $https, string $origin = ''): void {
        $expected = self::origin($launchid);
        if (!$https || 'https://' . strtolower($host) !== $expected || ($origin !== '' && $origin !== $expected)) {
            guard::reject('origin');
        }
    }

    /**
     * Resolve a file belonging to the authorised attempt's immutable package.
     * @param \stdClass $attempt Authorised attempt.
     * @param string $path Exact package-relative path.
     * @return \stored_file
     */
    public static function file(\stdClass $attempt, string $path): \stored_file {
        if (!empty(json_decode($attempt->checkpoint)->transition)) {
            guard::reject('recovery-required');
        }
        $path = guard::path($path);
        $cm = guard::module((int) $attempt->nextpoolid, (int) $attempt->userid);
        $directory = dirname($path);
        $file = get_file_storage()->get_file(
            \core\context\module::instance($cm->id)->id,
            'mod_nextpool',
            package::FILEAREA,
            $attempt->packageid,
            $directory === '.' ? '/' : '/' . $directory . '/',
            basename($path)
        );
        if (!$file || $file->is_directory()) {
            guard::reject('file');
        }
        return $file;
    }
}
