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
 * No-op xAPI receiver: acknowledges and discards data without a persistence dependency (F16 p176-a).
 *
 * @package   mod_nextpool
 * @copyright 2026 eLeDia GmbH
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class receiver {
    /** @var int Maximum request body, one MiB. */
    public const MAX_BODY = 1048576;

    /**
     * Answer a preview request. The endpoint verifies its capability before calling this method.
     *
     * @param string $method HTTP method.
     * @param string $resource xAPI resource.
     * @param array $params Query parameters.
     * @param string $body Request body.
     * @param string $version xAPI version header.
     * @param callable|null $launchdata For cmi5 units: function (string $activityid): ?array with LMS.LaunchData.
     * @return array Status, body and headers.
     */
    public static function dispatch(
        string $method,
        string $resource,
        array $params,
        string $body,
        string $version,
        ?callable $launchdata = null
    ): array {
        $head = $method === 'HEAD';
        $method = $head ? 'GET' : $method;
        $headers = [
            'X-Experience-API-Version' => '1.0.3', 'Access-Control-Allow-Origin' => '*',
            'Access-Control-Allow-Methods' => 'GET, POST, PUT, DELETE, OPTIONS',
            'Access-Control-Allow-Headers' => 'Authorization, Content-Type, If-Match, If-None-Match, X-Experience-API-Version',
            'Access-Control-Max-Age' => '86400',
            'Access-Control-Expose-Headers' => 'ETag, Last-Modified, X-Experience-API-Version, X-Experience-API-Consistent-Through',
            'Cache-Control' => 'no-store', 'Content-Type' => 'application/json; charset=utf-8',
        ];
        $response = static fn(int $status, mixed $value = null): array => [
            $status, $head || $value === null ? '' : json_encode($value, JSON_UNESCAPED_SLASHES), $headers,
        ];
        if ($method === 'OPTIONS') {
            return $response(204);
        }
        if ($method === 'GET' && $resource === 'about') {
            return $response(200, ['version' => ['1.0.0', '1.0.1', '1.0.2', '1.0.3']]);
        }
        // The cmi5 fetch URL (cmi5 8.2): stateless, so every POST gets the same preview token.
        if ($resource === 'fetch') {
            return $method === 'POST' ? $response(200, ['auth-token' => base64_encode('preview:preview')]) : $response(405);
        }
        if (!preg_match('/^1\.0\.[0-3]$/D', $version) || strlen($body) > self::MAX_BODY) {
            return $response(400);
        }
        if ($resource === 'statements') {
            if ($method === 'GET') {
                return isset($params['statementId']) || isset($params['voidedStatementId'])
                    ? $response(404) : $response(200, ['statements' => [], 'more' => '']);
            }
            if (in_array($method, ['PUT', 'POST'], true)) {
                $decoded = json_decode($body, true);
                if (!is_array($decoded) || json_last_error() !== JSON_ERROR_NONE) {
                    return $response(400);
                }
                $statements = array_is_list($decoded) ? $decoded : [$decoded];
                if ($method === 'PUT' && (!isset($params['statementId']) || count($statements) !== 1)) {
                    return $response(400);
                }
                $ids = [];
                foreach ($statements as $statement) {
                    if (!is_array($statement)) {
                        return $response(400);
                    }
                    if (
                        isset($statement['id']) && (!is_string($statement['id'])
                            || !preg_match('/^[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}$/iD', $statement['id']))
                    ) {
                        return $response(400);
                    }
                    $ids[] = $statement['id'] ?? \core\uuid::generate();
                }
                return $method === 'PUT' ? $response(204) : $response(200, $ids);
            }
        } else if ($resource === 'activities/state') {
            if (in_array($method, ['PUT', 'POST', 'DELETE'], true)) {
                return $response(204);
            }
            if ($method === 'GET') {
                $data = ($params['stateId'] ?? null) === 'LMS.LaunchData' && $launchdata !== null
                    ? $launchdata((string) ($params['activityId'] ?? '')) : null;
                if ($data !== null) {
                    return $response(200, $data);
                }
                return isset($params['stateId']) ? $response(404) : $response(200, []);
            }
        } else if ($resource === 'agents/profile') {
            if ($method !== 'GET') {
                return $response(204);
            }
            // The cmi5 learner preferences from the preview language (cmi5 11); other profiles do not exist here.
            return ($params['profileId'] ?? null) === 'cmi5LearnerPreferences'
                ? $response(200, ['languagePreference' => str_replace('_', '-', current_language())]) : $response(404);
        } else if ($resource === 'activities' && $method === 'GET') {
            return $response(200, ['objectType' => 'Activity', 'id' => (string) ($params['activityId'] ?? '')]);
        } else if ($resource === 'agents' && $method === 'GET') {
            $agent = json_decode((string) ($params['agent'] ?? '{}'), true);
            if (!is_array($agent)) {
                return $response(400);
            }
            $person = ['objectType' => 'Person'];
            foreach (['name', 'mbox', 'mbox_sha1sum', 'openid', 'account'] as $key) {
                if (isset($agent[$key])) {
                    $person[$key] = [$agent[$key]];
                }
            }
            return $response(200, $person);
        }
        return $response(404);
    }
}
