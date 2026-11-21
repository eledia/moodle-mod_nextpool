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

namespace mod_nextpool\admin;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/adminlib.php');

use mod_nextpool\local\scorm\delivery;

/**
 * Setting of the isolated content origin of SCORM launches, checked on save (bug83).
 *
 * Empty is allowed: SCORM packages then cannot be started, and the player says so.
 * Anything else must be an HTTPS origin with the wildcard host {launch} on a domain
 * that shares no cookies with Moodle.
 *
 * @package   mod_nextpool
 * @copyright 2026 eLeDia GmbH
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class setting_scormorigin extends \admin_setting_configtext {
    /**
     * Constructor.
     *
     * @param string $name Setting name, e.g. mod_nextpool/scormorigin.
     * @param string $visiblename Label.
     * @param string $description Description.
     */
    public function __construct(string $name, string $visiblename, string $description) {
        parent::__construct($name, $visiblename, $description, '', PARAM_RAW_TRIMMED);
    }

    #[\Override]
    public function validate($data) {
        $valid = parent::validate($data);
        if ($valid !== true) {
            return $valid;
        }
        $data = trim((string) $data);
        if ($data === '') {
            return true;
        }
        $problem = delivery::template_problem($data);
        return $problem === null ? true : get_string('scormorigin_invalid_' . str_replace('-', '', $problem), 'mod_nextpool');
    }
}
