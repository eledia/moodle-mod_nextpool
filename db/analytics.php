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
 * Analytics models of mod_nextpool: learning hints for LernHive Care (L07, plan 21 p108-b).
 *
 * One static model per kind of hint, so each can be switched on and off on its own (FR-L07-01). Both are installed
 * disabled (FR-L07-02) and calculated for the past week.
 *
 * @package   mod_nextpool
 * @copyright 2026 eLeDia GmbH
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$models = [
    [
        'target' => '\\mod_nextpool\\analytics\\target\\content_stalled',
        'indicators' => [
            '\\mod_nextpool\\analytics\\indicator\\content_stalled',
        ],
        'timesplitting' => '\\core\\analytics\\time_splitting\\past_week',
        'enabled' => false,
    ],
    [
        'target' => '\\mod_nextpool\\analytics\\target\\content_not_passed',
        'indicators' => [
            '\\mod_nextpool\\analytics\\indicator\\content_not_passed',
            '\\mod_nextpool\\analytics\\indicator\\failed_attempts',
        ],
        'timesplitting' => '\\core\\analytics\\time_splitting\\past_week',
        'enabled' => false,
    ],
];
