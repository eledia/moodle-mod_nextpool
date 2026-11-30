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
 * Addresses from which cmi5 units outside the package may be loaded (q207, FR-M09-23 to -26, p220-i).
 *
 * Administrators keep the list in the setting cmi5externalhosts, one entry per line: https://host[:port][/path].
 * An address is allowed when it uses https and matches an entry by host (case-insensitive), port and path prefix
 * at segment boundaries. There are no wildcards. An empty list allows nothing.
 *
 * @package   mod_nextpool
 * @copyright 2026 eLeDia GmbH
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class external_hosts {
    /**
     * Entries of the setting that are valid https addresses.
     *
     * @param string|null $setting Setting value; null for the stored one.
     * @return array[] Each with host, port and path (without trailing slash, '' for the root).
     */
    public static function get_entries(?string $setting = null): array {
        $setting = $setting ?? (string) get_config('mod_nextpool', 'cmi5externalhosts');
        $entries = [];
        foreach (preg_split('/\R/', $setting) as $line) {
            $entry = self::parse(trim($line));
            if ($entry !== null) {
                $entries[] = $entry;
            }
        }
        return $entries;
    }

    /**
     * Whether a unit may be loaded from an address.
     *
     * @param string $url Absolute address of the unit.
     * @param string|null $setting Setting value; null for the stored one.
     * @return bool
     */
    public static function is_allowed(string $url, ?string $setting = null): bool {
        $target = self::parse($url);
        if ($target === null) {
            return false;
        }
        foreach (self::get_entries($setting) as $entry) {
            if ($entry['host'] !== $target['host'] || $entry['port'] !== $target['port']) {
                continue;
            }
            $below = str_starts_with($target['path'], $entry['path'] . '/');
            if ($entry['path'] === '' || $target['path'] === $entry['path'] || $below) {
                return true;
            }
        }
        return false;
    }

    /**
     * Host of an address, for the notice on the activity page (q215).
     *
     * @param string $url Address.
     * @return string Host, with port if not 443; '' if the address has none.
     */
    public static function get_host(string $url): string {
        $host = (string) parse_url($url, PHP_URL_HOST);
        $port = parse_url($url, PHP_URL_PORT);
        return $host . ($port !== null && $port !== 443 ? ':' . $port : '');
    }

    /**
     * Whether an address is absolute (has a scheme).
     *
     * @param string $url Address from a course structure.
     * @return bool
     */
    public static function is_absolute(string $url): bool {
        return (bool) preg_match('~^[a-z][a-z0-9+.-]*:~i', $url);
    }

    /**
     * Host, port and path of an https address.
     *
     * @param string $url Address.
     * @return array|null Null if it is not a valid https address.
     */
    private static function parse(string $url): ?array {
        if ($url === '' || !preg_match('~^https://~i', $url)) {
            return null;
        }
        $parts = parse_url($url);
        if ($parts === false || empty($parts['host']) || isset($parts['user']) || isset($parts['pass'])) {
            return null;
        }
        $path = rtrim((string) ($parts['path'] ?? ''), '/');
        return [
            'host' => strtolower($parts['host']),
            'port' => (int) ($parts['port'] ?? 443),
            'path' => $path,
        ];
    }
}
