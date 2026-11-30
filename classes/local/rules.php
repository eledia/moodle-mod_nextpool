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

/**
 * Display, completion and grade rules of a Nextpool activity (q11, q12, q15).
 *
 * @package   mod_nextpool
 * @copyright 2026 eLeDia GmbH
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class rules {
    /** @var string The package runs inside the activity page. */
    public const DISPLAY_EMBED = 'embed';
    /** @var string The package opens in a new window. */
    public const DISPLAY_WINDOW = 'window';

    /** @var string Complete when the package reports completed. */
    public const COMPLETION_COMPLETED = 'completed';
    /** @var string Complete when the package reports passed. */
    public const COMPLETION_PASSED = 'passed';
    /** @var string Complete when the package reports completed or passed (default). */
    public const COMPLETION_COMPLETEDORPASSED = 'completedorpassed';
    /** @var string cmi5: complete when every unit meets the moveOn rule of the package (q201, M09). */
    public const COMPLETION_CMI5 = 'cmi5';

    /** @var string Grade from the highest score (default). */
    public const GRADE_HIGHEST = 'highest';
    /** @var string Grade from the latest score. */
    public const GRADE_LATEST = 'latest';
    /** @var string Grade from the first score. */
    public const GRADE_FIRST = 'first';

    /** @var int Default maximum grade. */
    public const DEFAULT_GRADE = 100;

    /**
     * Display options.
     *
     * @return array<string,string> Localised labels by value.
     */
    public static function get_display_menu(): array {
        return [
            self::DISPLAY_EMBED => get_string('display_embed', 'mod_nextpool'),
            self::DISPLAY_WINDOW => get_string('display_window', 'mod_nextpool'),
        ];
    }

    /**
     * Completion rule options.
     *
     * @return array<string,string> Localised labels by value.
     */
    public static function get_completion_menu(): array {
        return [
            self::COMPLETION_COMPLETEDORPASSED => get_string('completionstatus_completedorpassed', 'mod_nextpool'),
            self::COMPLETION_COMPLETED => get_string('completionstatus_completed', 'mod_nextpool'),
            self::COMPLETION_PASSED => get_string('completionstatus_passed', 'mod_nextpool'),
        ];
    }

    /**
     * Grade rule options.
     *
     * @return array<string,string> Localised labels by value.
     */
    public static function get_grade_menu(): array {
        return [
            self::GRADE_HIGHEST => get_string('grademethod_highest', 'mod_nextpool'),
            self::GRADE_LATEST => get_string('grademethod_latest', 'mod_nextpool'),
            self::GRADE_FIRST => get_string('grademethod_first', 'mod_nextpool'),
        ];
    }

    /**
     * Site defaults for new placements (settings.php).
     *
     * @return array{display:string,completionstatus:string,grademethod:string}
     */
    public static function get_defaults(): array {
        $config = get_config('mod_nextpool');
        return self::normalise([
            'display' => $config->display ?? self::DISPLAY_EMBED,
            'completionstatus' => $config->completionstatus ?? self::COMPLETION_COMPLETEDORPASSED,
            'grademethod' => $config->grademethod ?? self::GRADE_HIGHEST,
        ]);
    }

    /**
     * Replace unknown rule values by the defaults.
     *
     * An empty completion rule stays empty: the teacher switched the rule off.
     *
     * @param array $rules Keys display, completionstatus, grademethod (each optional).
     * @return array{display:string,completionstatus:string,grademethod:string}
     */
    public static function normalise(array $rules): array {
        $display = (string) ($rules['display'] ?? '');
        $completion = (string) ($rules['completionstatus'] ?? self::COMPLETION_COMPLETEDORPASSED);
        $grade = (string) ($rules['grademethod'] ?? '');
        return [
            'display' => array_key_exists($display, self::get_display_menu()) ? $display : self::DISPLAY_EMBED,
            'completionstatus' => $completion === '' || $completion === self::COMPLETION_CMI5
                    || array_key_exists($completion, self::get_completion_menu())
                ? $completion : self::COMPLETION_COMPLETEDORPASSED,
            'grademethod' => array_key_exists($grade, self::get_grade_menu()) ? $grade : self::GRADE_HIGHEST,
        ];
    }
}
