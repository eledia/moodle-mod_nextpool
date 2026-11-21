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

/**
 * Whole-number setting with a lowest allowed value, checked on save.
 *
 * @package   mod_nextpool
 * @copyright 2026 eLeDia GmbH
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class setting_wholenumber extends \admin_setting_configtext {
    /** @var int Lowest allowed value. */
    private int $minimum;

    /**
     * Constructor.
     *
     * @param string $name Setting name, e.g. mod_nextpool/frameheight.
     * @param string $visiblename Label.
     * @param string $description Description.
     * @param int $default Default value.
     * @param int $minimum Lowest allowed value.
     */
    public function __construct(string $name, string $visiblename, string $description, int $default, int $minimum = 0) {
        $this->minimum = $minimum;
        parent::__construct($name, $visiblename, $description, $default, PARAM_INT, 6);
    }

    #[\Override]
    public function validate($data) {
        $valid = parent::validate($data);
        if ($valid !== true) {
            return $valid;
        }
        if (trim((string) $data) === '' || (int) $data < $this->minimum) {
            return get_string('settings_number_min', 'mod_nextpool', $this->minimum);
        }
        return true;
    }
}
