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
 * Teacher package upload; replacement creates an immutable version.
 * @package mod_nextpool
 * @copyright 2026 eLeDia GmbH
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class scorm_import extends \moodleform {
    /**
     * Define the upload form.
     * @return void
     */
    protected function definition(): void {
        $form = $this->_form;
        $form->addElement('hidden', 'id', $this->_customdata['cmid']);
        $form->setType('id', PARAM_INT);
        $form->addElement(
            'filemanager',
            'draftid',
            get_string('scorm_package', 'mod_nextpool'),
            null,
            ['subdirs' => 0, 'maxfiles' => 1, 'accepted_types' => ['.zip'],
            'maxbytes' => \mod_nextpool\local\scorm\package::MAX_ZIP]
        );
        $form->addRule('draftid', null, 'required');
        $this->add_action_buttons(false, get_string('scorm_import', 'mod_nextpool'));
    }
}
