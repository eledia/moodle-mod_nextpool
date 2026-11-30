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

/**
 * Acknowledge and discard preview xAPI data. No launch, statement or state is stored (F16).
 *
 * @package   mod_nextpool
 * @copyright 2026 eLeDia GmbH
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('NO_MOODLE_COOKIES', true);
define('NO_DEBUG_DISPLAY', true);
require(__DIR__ . '/../../config.php');

use mod_nextpool\local\preview\delivery;
use mod_nextpool\local\preview\receiver;

$parts = explode('/', ltrim(get_file_argument(), '/'), 2);
header('Access-Control-Allow-Origin: *');
header('Cache-Control: no-store');
if (count($parts) !== 2 || delivery::resolve($parts[0]) === null) {
    http_response_code(401);
    header('WWW-Authenticate: Basic realm="Nextpool preview"');
    die;
}
$input = fopen('php://input', 'rb');
$body = stream_get_contents($input, receiver::MAX_BODY + 1);
fclose($input);
$params = [];
foreach (['statementId', 'voidedStatementId', 'stateId', 'activityId', 'agent', 'registration', 'profileId'] as $name) {
    $value = optional_param($name, null, PARAM_RAW);
    if ($value !== null) {
        $params[$name] = $value;
    }
}
[$status, $response, $headers] = receiver::dispatch(
    $_SERVER['REQUEST_METHOD'] ?? 'GET',
    $parts[1],
    $params,
    $body,
    $_SERVER['HTTP_X_EXPERIENCE_API_VERSION'] ?? '',
    function (string $activityid) use ($parts): ?array {
        [$item, $version] = delivery::resolve($parts[0]) ?? [null, null];
        return $item ? delivery::cmi5_launch_data($item, $version, $activityid) : null;
    }
);
http_response_code($status);
foreach ($headers as $name => $value) {
    header($name . ': ' . $value);
}
echo $response;
