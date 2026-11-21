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

namespace mod_nextpool\form;

defined('MOODLE_INTERNAL') || die();
global $CFG;
require_once($CFG->libdir . '/formslib.php');

/**
 * Explicit new-attempt or resume selection.
 * @package mod_nextpool
 * @copyright 2026 eLeDia GmbH
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class scorm_launch extends \moodleform {
    /**
     * Define the form.
     * @return void
     */
    protected function definition(): void {
        $form = $this->_form;
        $form->addElement('hidden', 'id', $this->_customdata['cmid']);
        $form->setType('id', PARAM_INT);
        $form->addElement('select', 'resume', get_string('scorm_attempt', 'mod_nextpool'), $this->_customdata['attempts']);
        $form->setType('resume', PARAM_INT);
        $form->setDefault('resume', $this->_customdata['default']);
        $this->add_action_buttons(false, get_string('scorm_launch', 'mod_nextpool'));
    }
}
