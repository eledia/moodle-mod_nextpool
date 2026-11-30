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
 * Settings form of a Nextpool activity.
 *
 * @package   mod_nextpool
 * @copyright 2026 eLeDia GmbH
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

require_once($CFG->dirroot . '/course/moodleform_mod.php');

use local_nextpool\local\direct_upload;
use mod_nextpool\local\add_choice;
use mod_nextpool\local\cmi5\course_structure;
use mod_nextpool\local\cmi5\satisfaction;
use mod_nextpool\local\rules;
use mod_nextpool\local\upload;

/**
 * Edit form: name, description, display, completion and grade rule.
 *
 * A new activity comes from the catalogue or from an uploaded package (M06, TD-406). When both ways are open, the
 * form sends whoever opens it to add an activity to the entry page add.php (task170, q134 a), which leads to the
 * catalogue browser or the separate upload page (M08). Without a storage
 * location for direct uploads, the form sends people to the catalogue as before. Editing an activity
 * with an uploaded package offers a new version, or explains how to propose one once the item is available
 * outside the course (TD-407).
 *
 * @package   mod_nextpool
 * @copyright 2026 eLeDia GmbH
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class mod_nextpool_mod_form extends moodleform_mod {
    /** @var cm_info|null The activity being edited, if a new version can be uploaded (TD-407). */
    protected ?cm_info $packagecm = null;
    /** @var array|null Launch data of a new version checked in definition_after_data(). */
    protected ?array $newversion = null;
    /** @var string|null Why the chosen new version cannot be saved. */
    protected ?string $newversionerror = null;

    #[\Override]
    public function definition() {
        global $CFG;
        $mform = $this->_form;
        $adding = empty($this->_instance);
        if ($adding) {
            $way = add_choice::get_start_way((int) $this->current->course);
            if ($way === add_choice::WAY_CATALOGUE) {
                $this->redirect_to_catalogue();
            } else if ($way === add_choice::WAY_CHOICE && !add_choice::is_upload_requested()) {
                redirect($this->get_entry_url());
            }
            redirect(add_choice::get_upload_url(
                (int) $this->current->course,
                (int) ($this->current->section ?? 0),
                isset($this->current->sr) ? (int) $this->current->sr : null,
                (int) ($this->current->beforemod ?? 0)
            ));
        }

        $mform->addElement('header', 'general', get_string('general', 'form'));
        $mform->addElement('text', 'name', get_string('name'), ['size' => '64']);
        $mform->setType('name', empty($CFG->formatstringstriptags) ? PARAM_CLEANHTML : PARAM_TEXT);
        $mform->addRule('name', null, 'required', null, 'client');
        $mform->addRule('name', get_string('maximumchars', '', 255), 'maxlength', 255, 'client');
        $this->standard_intro_elements();
        if (!$adding) {
            $this->add_new_version_elements();
        }

        $scorm = ($this->current->playertype ?? '') === 'scorm2004';
        if ($scorm) {
            $mform->addElement('static', 'scormpolicy', '', get_string('scorm_completed', 'mod_nextpool'));
        } else {
            $mform->addElement('header', 'displayheader', get_string('appearance'));
            $mform->addElement('select', 'display', get_string('display', 'mod_nextpool'), rules::get_display_menu());
            $mform->addHelpButton('display', 'display', 'mod_nextpool');
        }

        $mform->addElement('header', 'gradeheader', get_string('gradenoun'));
        $mform->addElement('text', 'grade', get_string('maximumgrade', 'mod_nextpool'), ['size' => '5']);
        $mform->setType('grade', PARAM_INT);
        $mform->setDefault('grade', rules::DEFAULT_GRADE);
        $mform->addHelpButton('grade', 'maximumgrade', 'mod_nextpool');
        if ($scorm) {
            // SCORM result rules (q41): last finished or best attempt, chosen per activity.
            $mform->addElement(
                'select',
                'scormgrademethod',
                get_string('scormgrademethod', 'mod_nextpool'),
                \mod_nextpool\local\scorm\results::get_grade_menu()
            );
            $mform->setDefault('scormgrademethod', \mod_nextpool\local\scorm\results::GRADE_LATEST);
            $mform->addHelpButton('scormgrademethod', 'scormgrademethod', 'mod_nextpool');
            $mform->hideIf('scormgrademethod', 'grade', 'eq', 0);
        } else {
            $mform->addElement('select', 'grademethod', get_string('grademethod', 'mod_nextpool'), rules::get_grade_menu());
            $mform->addHelpButton('grademethod', 'grademethod', 'mod_nextpool');
            $mform->hideIf('grademethod', 'grade', 'eq', 0);
        }

        $this->standard_coursemodule_elements();
        $this->add_action_buttons();
    }

    /**
     * The entry page with both ways, with the course, section and position the activity was meant for (task170).
     *
     * @return moodle_url
     */
    protected function get_entry_url(): moodle_url {
        return add_choice::get_entry_url(
            (int) $this->current->course,
            (int) ($this->current->section ?? 0),
            isset($this->current->sr) ? (int) $this->current->sr : null,
            (int) ($this->current->beforemod ?? 0)
        );
    }

    /**
     * Send the person to the catalogue browser of the course, with the section the activity was meant for.
     */
    protected function redirect_to_catalogue(): void {
        $section = isset($this->current->section) ? (int) $this->current->section : null;
        redirect(
            add_choice::get_catalogue_url((int) $this->current->course, $section),
            get_string('addfromcatalogue', 'mod_nextpool'),
            null,
            \core\output\notification::NOTIFY_INFO
        );
    }

    /**
     * Section "Package" when editing an activity with an uploaded package (M06.AC06–AC08, TD-407).
     *
     * A new version while the item is available only in this course; otherwise a note on asking the editorial
     * team, with a link where the user can open one.
     */
    protected function add_new_version_elements(): void {
        global $CFG;
        $mform = $this->_form;
        $cm = get_fast_modinfo($this->current->course)->get_cm((int) $this->get_coursemodule()->id);
        $item = upload::get_uploaded_item($cm);
        if ($item === null) {
            return;
        }
        $mform->addElement('header', 'packageheader', get_string('package', 'mod_nextpool'));
        $mform->setExpanded('packageheader');
        if (!direct_upload::can_upload($cm)) {
            $note = get_string('packagelocked', 'mod_nextpool');
            $url = upload::get_propose_url($cm);
            if ($url !== null) {
                $note .= ' ' . html_writer::link($url, get_string('packagelocked_link', 'mod_nextpool'));
            }
            $mform->addElement('static', 'packagelocked', get_string('newpackage', 'mod_nextpool'), html_writer::div(
                $note,
                'alert alert-info mb-0'
            ));
            return;
        }
        $this->packagecm = $cm;
        $applied = upload::get_applied($cm)['version'];
        $mform->addElement('static', 'currentpackage', get_string('currentpackage', 'mod_nextpool'), get_string(
            'currentpackage_value',
            'mod_nextpool',
            (object) ['versionnr' => (int) $applied->versionnr, 'filename' => s($applied->filename)]
        ));
        $maxbytes = get_user_max_upload_file_size($this->context, $CFG->maxbytes, (int) $this->get_course()->maxbytes);
        $mform->addElement('filepicker', 'newpackage', get_string('newpackage', 'mod_nextpool'), null, [
            'accepted_types' => ['.zip', '.xml'],
            'maxbytes' => $maxbytes,
        ]);
        $mform->addHelpButton('newpackage', 'newpackage', 'mod_nextpool');
        $label = get_string('newpackagechangelog', 'mod_nextpool');
        $mform->addElement('editor', 'changelog_editor', $label, ['rows' => 4], ['maxfiles' => 0]);
        $mform->setType('changelog_editor', PARAM_RAW);
        $mform->addHelpButton('changelog_editor', 'newpackagechangelog', 'mod_nextpool');
        // Shown by definition_after_data() only when the new package describes another xAPI activity (M06.AC07).
        $mform->addElement('checkbox', 'confirmactivitychange', '', get_string('confirmactivitychange', 'mod_nextpool'));
    }

    /**
     * Check the chosen new version once, and keep the confirmation only when its activity id differs (M06.AC07).
     */
    protected function new_version_after_data(): void {
        $mform = $this->_form;
        $this->newversion = null;
        $this->newversionerror = null;
        if ($this->packagecm === null) {
            return;
        }
        $file = upload::get_draft_file((int) $mform->getElementValue('newpackage'));
        if ($file !== null) {
            try {
                $this->newversion = upload::check_new_version($this->packagecm, $file);
            } catch (\moodle_exception $e) {
                $this->newversionerror = $e->getMessage();
            }
        }
        if (empty($this->newversion['activitychanged'])) {
            $mform->removeElement('confirmactivitychange');
        }
    }

    #[\Override]
    public function definition_after_data() {
        parent::definition_after_data();
        $this->new_version_after_data();
    }

    #[\Override]
    public function add_completion_rules() {
        if (($this->current->playertype ?? '') === 'scorm2004') {
            $this->_form->addElement('static', 'scormcompletioninfo', '', get_string('scorm_completed', 'mod_nextpool'));
            return [];
        }
        $mform = $this->_form;
        $suffix = $this->get_suffix();
        $enabled = 'completionstatusenabled' . $suffix;
        $rule = 'completionstatus' . $suffix;
        $group = 'completionstatusgroup' . $suffix;
        $label = get_string('completionstatus', 'mod_nextpool');
        $structure = $this->get_cmi5_structure();
        if ($structure !== null) {
            // With cmi5, the rule comes from the package and cannot be changed here (q201, M09.AC09).
            $mform->addGroup([
                $mform->createElement('checkbox', $enabled, '', get_string('completionstatusenabled', 'mod_nextpool')),
                $mform->createElement('static', $rule . 'info', '', s(course_structure::rules_summary($structure))),
            ], $group, $label, ' ', false);
            $mform->addHelpButton($group, 'completionstatus_cmi5', 'mod_nextpool');
            return [$group];
        }
        $mform->addGroup([
            $mform->createElement('checkbox', $enabled, '', get_string('completionstatusenabled', 'mod_nextpool')),
            $mform->createElement('select', $rule, $label, rules::get_completion_menu()),
        ], $group, get_string('completionstatus', 'mod_nextpool'), ' ', false);
        $mform->addHelpButton($group, 'completionstatus', 'mod_nextpool');
        $mform->disabledIf($rule, $enabled, 'notchecked');
        return [$group];
    }

    /**
     * Course structure of the applied version if the activity plays a cmi5 package (M09).
     *
     * @return array|null Null when adding, for TinCan or without content.
     */
    private function get_cmi5_structure(): ?array {
        if (empty($this->_cm)) {
            return null;
        }
        return satisfaction::get_structure((int) $this->_cm->id);
    }

    #[\Override]
    public function completion_rule_enabled($data) {
        if (($this->current->playertype ?? '') === 'scorm2004') {
            return true;
        }
        return !empty($data['completionstatusenabled' . $this->get_suffix()]);
    }

    #[\Override]
    public function data_preprocessing(&$defaultvalues) {
        parent::data_preprocessing($defaultvalues);
        $suffix = $this->get_suffix();
        $status = (string) ($defaultvalues['completionstatus'] ?? '');
        $defaultvalues['completionstatusenabled' . $suffix] = $status === '' ? 0 : 1;
        $defaultvalues['completionstatus' . $suffix] = $status === '' ? rules::COMPLETION_COMPLETEDORPASSED : $status;
    }

    #[\Override]
    public function data_postprocessing($data) {
        parent::data_postprocessing($data);
        $suffix = $this->get_suffix();
        if (empty($data->completionunlocked) && isset($this->current->completionstatus)) {
            // Locked completion: the frozen group exports nothing, and core keeps the other completion settings,
            // so the stored rule stays as well (bug142).
            $data->completionstatus = (string) $this->current->completionstatus;
            return;
        }
        $automatic = isset($data->{'completion' . $suffix})
            && (int) $data->{'completion' . $suffix} === COMPLETION_TRACKING_AUTOMATIC;
        $rule = $this->get_cmi5_structure() !== null
            ? rules::COMPLETION_CMI5 : (string) ($data->{'completionstatus' . $suffix} ?? '');
        $data->completionstatus = $automatic && !empty($data->{'completionstatusenabled' . $suffix}) ? $rule : '';
    }

    #[\Override]
    public function validation($data, $files) {
        $errors = parent::validation($data, $files);
        if (!empty($data['instance']) && $this->packagecm !== null) {
            if ($this->newversionerror !== null) {
                $errors['newpackage'] = $this->newversionerror;
            } else if (!empty($this->newversion['activitychanged']) && empty($data['confirmactivitychange'])) {
                $errors['newpackage'] = get_string('error_activitychanged', 'mod_nextpool', (object) [
                    'from' => s($this->newversion['previousactivityid']),
                    'to' => s($this->newversion['activityid']),
                ]);
            }
        }
        if ((int) ($data['grade'] ?? 0) < 0) {
            $errors['grade'] = get_string('error_grade', 'mod_nextpool');
        }
        return $errors;
    }
}
