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

/**
 * Signed, anonymous, stateless preview capability (F16 p176-b).
 *
 * @package   mod_nextpool
 * @copyright 2026 eLeDia GmbH
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class token {
    /**
     * Issue only after checking catalogue access. Does not create a launch or registration.
     *
     * @param \stdClass $item Published item.
     * @param \stdClass $version Published version.
     * @param int $courseid Course context.
     * @return string
     */
    public static function issue(\stdClass $item, \stdClass $version, int $courseid): string {
        global $CFG;
        \local_nextpool\local\access::require_preview($item, $courseid);
        if (
            (int) $item->currentversionid !== (int) $version->id
                || (int) $version->itemid !== (int) $item->id
                || $version->status !== \local_nextpool\local\status::PUBLISHED
        ) {
            throw new \moodle_exception('previewunavailable', 'local_nextpool');
        }
        $secret = get_config('mod_nextpool', 'previewsecret');
        if (!$secret) {
            $secret = bin2hex(random_bytes(32));
            set_config('previewsecret', $secret, 'mod_nextpool');
        }
        $payload = self::encode(json_encode([
            'versionid' => (int) $version->id, 'courseid' => $courseid,
            'expires' => time() + min(7200, max(1, (int) ($CFG->sessiontimeout ?? 7200))),
            'nonce' => bin2hex(random_bytes(16)),
        ]));
        return $payload . '.' . hash_hmac('sha256', $payload, $secret);
    }

    /**
     * Check signature and expiry without touching sessions, launch tables or caches.
     *
     * @param string $value Signed token.
     * @return array|null Payload, or null when invalid.
     */
    public static function verify(string $value): ?array {
        $secret = get_config('mod_nextpool', 'previewsecret');
        if (!$secret || strlen($value) > 1024 || !preg_match('/^([A-Za-z0-9_-]+)\.([0-9a-f]{64})$/D', $value, $parts)) {
            return null;
        }
        if (!hash_equals(hash_hmac('sha256', $parts[1], $secret), $parts[2])) {
            return null;
        }
        $payload = json_decode(base64_decode(strtr($parts[1], '-_', '+/'), true), true);
        if (
            !is_array($payload) || !is_int($payload['expires'] ?? null) || $payload['expires'] <= time()
                || !is_int($payload['versionid'] ?? null) || $payload['versionid'] <= 0
                || !is_int($payload['courseid'] ?? null) || $payload['courseid'] <= 0
                || !is_string($payload['nonce'] ?? null) || !preg_match('/^[0-9a-f]{32}$/D', $payload['nonce'])
        ) {
            return null;
        }
        return $payload;
    }

    /**
     * URL-safe unpadded base64.
     *
     * @param string $value Payload.
     * @return string
     */
    private static function encode(string $value): string {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }
}
