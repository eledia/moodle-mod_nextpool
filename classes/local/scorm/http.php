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
 * JSON transport boundaries shared by session and cookie-free content endpoints.
 *
 * @package mod_nextpool
 * @copyright 2026 eLeDia GmbH
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class http {
    /**
     * Read one bounded JSON object.
     * @return \stdClass
     */
    public static function body(): \stdClass {
        $raw = file_get_contents('php://input', false, null, 0, guard::MAX_STATE + 1);
        if (strlen($raw) > guard::MAX_STATE) {
            guard::reject('state-size');
        }
        try {
            $request = json_decode($raw, false, 128, JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            guard::reject('json');
        }
        if (!$request instanceof \stdClass) {
            guard::reject('json-object');
        }
        return $request;
    }

    /**
     * Require POST for every mutation.
     * @return void
     */
    public static function require_post(): void {
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
            guard::reject('method');
        }
    }

    /**
     * Send a bounded response with no cache or error-details leakage.
     * @param array $value Response.
     * @param int $status HTTP status.
     * @return never
     */
    public static function respond(array $value, int $status = 200): never {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        header('Referrer-Policy: no-referrer');
        header('X-Content-Type-Options: nosniff');
        echo json_encode($value, JSON_THROW_ON_ERROR);
        exit;
    }
}
