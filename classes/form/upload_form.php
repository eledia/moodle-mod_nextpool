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

use local_nextpool\local\direct_upload;
use local_nextpool\local\item_types;
use local_nextpool\local\license_info;
use mod_nextpool\local\upload;

defined('MOODLE_INTERNAL') || die();
require_once($CFG->libdir . '/formslib.php');

/**
 * Check a direct upload, then name and place its content (M08, task193).
 *
 * @package   mod_nextpool
 * @copyright 2026 eLeDia GmbH
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class upload_form extends \moodleform {
    #[\Override]
    protected function definition() {
        global $CFG, $USER;
        require_once($CFG->libdir . '/licenselib.php');
        $mform = $this->_form;
        if (upload::can_use_catalogue($this->_customdata['courseid'])) {
            $mform->addElement('static', 'changesource', '', \html_writer::link(
                $this->_customdata['entryurl'],
                get_string('changesource', 'mod_nextpool')
            ));
        }
        $detection = $this->_customdata['detection'];
        $type = $this->_customdata['type'];
        $metadata = $detection?->candidates[$type] ?? [];
        $mform->addElement('filepicker', 'package', get_string('uploadfile', 'mod_nextpool'), null, [
            'accepted_types' => '*', 'maxbytes' => $this->_customdata['maxbytes'],
        ]);
        $mform->addHelpButton('package', 'uploadfile', 'mod_nextpool');
        $mform->addElement('submit', 'checkfile', get_string('checkfile', 'mod_nextpool'), [], false);
        $mform->registerNoSubmitButton('checkfile');
        $mform->addElement('hidden', 'checkedhash', $this->_customdata['checkedhash']);
        $mform->setType('checkedhash', PARAM_ALPHANUM);
        // A changed file is never silently accepted as the previously checked upload.
        $mform->setConstant('checkedhash', $this->_customdata['checkedhash']);
        if ($detection && $type) {
            $mform->addElement('static', 'detection', '', \html_writer::div(
                s(get_string('type_' . $type, 'local_nextpool')) . ' ' . s($metadata['standard'] ?? '') . '. '
                    . s(get_string('uploadrecognised', 'mod_nextpool', get_string('modulename', 'mod_'
                    . item_types::get_handler($type)->get_modname()))) . ' '
                    . s($detection->get_learning_data_notice($type)),
                '',
                ['role' => 'status']
            ));
            $allowed = $detection->get_allowed_types();
            if (count($allowed) > 1) {
                $choices = [];
                foreach ($allowed as $candidate) {
                    $choices[] = $mform->createElement(
                        'radio',
                        'type',
                        '',
                        get_string('type_' . $candidate, 'local_nextpool') . ' — '
                        . get_string('modulename', 'mod_' . item_types::get_handler($candidate)->get_modname()),
                        $candidate
                    );
                }
                $mform->addGroup($choices, 'types', get_string('itemtype', 'local_nextpool'), '<br>', false);
                $mform->setType('type', PARAM_ALPHA);
                $mform->setDefault('type', $type);
            } else {
                $mform->addElement('hidden', 'type', $type);
                $mform->setType('type', PARAM_ALPHA);
                $mform->setConstant('type', $type);
            }
            foreach ($detection->reasons as $rejected => $reason) {
                $mform->addElement('static', 'reason' . $rejected, '', s($reason));
            }
            $mform->addElement('text', 'name', get_string('name'), ['size' => 64, 'maxlength' => 255]);
            $mform->setType('name', PARAM_TEXT);
            $mform->setDefault('name', $metadata['title'] ?? '');
            $mform->addRule('name', null, 'required', null, 'client');
            $mform->addElement(
                'editor',
                'description_editor',
                get_string('description'),
                null,
                ['maxfiles' => 0, 'context' => $this->_customdata['context']]
            );
            $mform->setType('description_editor', PARAM_RAW);
            $mform->setDefault('description_editor', [
                'text' => upload::description_to_html($metadata['description'] ?? ''), 'format' => FORMAT_HTML,
            ]);
            $mform->addElement(
                'select',
                'visible',
                get_string('availability'),
                [1 => get_string('show'), 0 => get_string('hide')]
            );
            $mform->setType('visible', PARAM_INT);
            $mform->setDefault('visible', 1);
            item_types::get_handler($type)->extend_place_form($mform);
            $mform->addElement('select', 'license', get_string('license'), \license_manager::get_active_licenses_as_array());
            $mform->setType('license', PARAM_TEXT);
            $mform->setDefault('license', license_info::default_for_new());
            $mform->addRule('license', null, 'required', null, 'client');
            $mform->addElement('text', 'author', get_string('packageauthor', 'mod_nextpool'), ['size' => 64]);
            $mform->setType('author', PARAM_TEXT);
            $mform->setDefault('author', fullname($USER));
            $mform->addRule('author', null, 'required', null, 'client');
            $mform->addElement('static', 'responsibility', '', get_string('packageresponsibility', 'mod_nextpool'));
            $this->add_action_buttons(true, get_string('savechangesandreturntocourse'));
        } else {
            $mform->addElement('cancel');
        }
    }

    #[\Override]
    public function definition_after_data() {
        $mform = $this->_form;
        $type = $this->_customdata['type'];
        $metadata = $this->_customdata['detection']?->candidates[$type] ?? [];
        if ($type && trim((string) $mform->getElementValue('name')) === '') {
            $mform->getElement('name')->setValue(\core_text::substr($metadata['title'] ?? '', 0, 255));
        }
        if ($type) {
            $description = $mform->getElement('description_editor')->getValue();
            if (trim(strip_tags($description['text'] ?? '')) === '' && !empty($metadata['description'])) {
                $description['text'] = upload::description_to_html($metadata['description']);
                $description['format'] = FORMAT_HTML;
                $mform->getElement('description_editor')->setValue($description);
            }
        }
        if ($this->_customdata['error'] !== null) {
            $this->_form->setElementError('package', $this->_customdata['error']);
        }
    }

    #[\Override]
    public function validation($data, $files) {
        global $USER;
        $errors = parent::validation($data, $files);
        $file = upload::get_draft_file((int) ($data['package'] ?? 0));
        if (
            !$file || !$this->_customdata['detection'] || $this->_customdata['error'] !== null
                || $file->get_contenthash() !== ($data['checkedhash'] ?? '')
        ) {
            $errors['package'] = $this->_customdata['error'] ?? get_string('uploadcheckrequired', 'mod_nextpool');
            return $errors;
        }
        $allowed = $this->_customdata['detection']->get_allowed_types();
        if (!in_array($data['type'] ?? '', $allowed, true)) {
            $errors['package'] = get_string('uploadcheckrequired', 'mod_nextpool');
        } else if ($reason = direct_upload::check_allowed($data['type'], $this->_customdata['courseid'], $USER->id)) {
            $errors['package'] = $reason;
        } else if ($reason = upload::check_storage_location()) {
            $errors['package'] = $reason;
        }
        if (trim($data['name'] ?? '') === '') {
            $errors['name'] = get_string('required');
        }
        return $errors;
    }
}
