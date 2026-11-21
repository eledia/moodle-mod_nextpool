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
 * Shared SCORM access and input boundaries.
 *
 * @package mod_nextpool
 * @copyright 2026 eLeDia GmbH
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class guard {
    /** @var int Maximum checkpoint request size. */
    public const MAX_STATE = 2097152;

    /**
     * Reject a request without disclosing internal details.
     * @param string $reason Diagnostic code.
     * @return never
     */
    public static function reject(string $reason): never {
        throw new \moodle_exception('scormerror', 'mod_nextpool', '', null, $reason);
    }

    /**
     * Resolve an accessible module for a specific active user.
     * @param int $instance Activity instance.
     * @param int $userid User id, never taken from a client payload.
     * @param bool $manage Whether content management is required.
     * @return \cm_info
     */
    public static function module(int $instance, int $userid, bool $manage = false): \cm_info {
        global $DB;
        if (!get_config('mod_nextpool', 'scormenabled')) {
            self::reject('disabled');
        }
        $user = $DB->get_record('user', ['id' => $userid, 'deleted' => 0, 'suspended' => 0]);
        if (!$user || isguestuser($user)) {
            self::reject('access');
        }
        // The course-module row may outlive instance deletion until core finishes cleanup.
        if (!$DB->record_exists('nextpool', ['id' => $instance, 'playertype' => 'scorm2004'])) {
            self::reject('module');
        }
        $record = get_coursemodule_from_instance('nextpool', $instance, 0, false, MUST_EXIST);
        $cm = get_fast_modinfo($record->course, $userid)->get_cm($record->id);
        $context = \core\context\module::instance($cm->id);
        if (!$cm->uservisible || !has_capability('mod/nextpool:view', $context, $userid)) {
            self::reject('access');
        }
        $capability = $manage ? 'mod/nextpool:managecontent' : 'mod/nextpool:attempt';
        require_capability($capability, $context, $userid);
        if ($manage) {
            require_capability('moodle/course:manageactivities', $context, $userid);
        } else if (!is_enrolled($context, $userid, '', true)) {
            self::reject('enrolment');
        }
        return $cm;
    }

    /**
     * Validate a canonical relative package path, without repairing it.
     * @param string $path Relative path.
     * @return string
     */
    public static function path(string $path): string {
        if ($path === '' || strlen($path) > 1024 || preg_match('~[\\\\%\x00-\x20\x7f:#?]~', $path)) {
            self::reject('path');
        }
        foreach (explode('/', $path) as $part) {
            if ($part === '' || $part === '.' || $part === '..' || strlen($part) > 255) {
                self::reject('path');
            }
        }
        return $path;
    }

    /**
     * Acquire the common activity lock (imports, launches, checkpoints, deletion).
     * @param int $instance Activity instance.
     * @return \core\lock\lock
     */
    public static function lock(int $instance): \core\lock\lock {
        $lock = \core\lock\lock_config::get_lock_factory('mod_nextpool_scorm')->get_lock('module:' . $instance, 10);
        if (!$lock) {
            self::reject('busy');
        }
        return $lock;
    }

    /**
     * Canonicalise JSON objects so key order does not change request identity.
     * @param mixed $value JSON-compatible value.
     * @return string
     */
    public static function json(mixed $value): string {
        $normalise = static function ($item) use (&$normalise) {
            if (is_object($item)) {
                $fields = get_object_vars($item);
                ksort($fields);
                return (object) array_map($normalise, $fields);
            }
            return is_array($item) ? array_map($normalise, $item) : $item;
        };
        return json_encode($normalise($value), JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
    }
}
