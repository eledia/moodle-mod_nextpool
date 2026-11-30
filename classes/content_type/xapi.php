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

namespace mod_nextpool\content_type;

use local_nextpool\local\placement_manager;
use local_nextpool\local\version_manager;
use mod_nextpool\local\package;
use mod_nextpool\local\rules;

/**
 * Content type 'xapi' as a Nextpool activity, updated in place (plan §4.3, M01).
 *
 * Registered with the catalogue through the hook collect_content_types. The placed version
 * is unpacked once into the file area xapipackage of local_nextpool; the activity always
 * launches the version applied to its placement.
 *
 * @package   mod_nextpool
 * @copyright 2026 eLeDia GmbH
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class xapi extends \local_nextpool\local\content_type\base {
    #[\Override]
    public function get_modname(): string {
        return 'nextpool';
    }

    #[\Override]
    public function supports_preview(): bool {
        return true;
    }

    #[\Override]
    public function get_preview(\stdClass $item, \stdClass $version, int $courseid): \local_nextpool\local\preview_result {
        // A cmi5 package with several units: one chapter per unit (task230).
        $manifest = package::extract($item, $version);
        if ($manifest['format'] === package::FORMAT_CMI5 && count($manifest['structure']['units']) > 1) {
            return new \local_nextpool\local\preview_result(
                'chapters',
                chapters: \mod_nextpool\local\preview\delivery::cmi5_chapters($item, $version, $courseid)
            );
        }
        return new \local_nextpool\local\preview_result(
            'frame',
            \mod_nextpool\local\preview\delivery::launch($item, $version, $courseid)->out(false)
        );
    }

    #[\Override]
    public function place(\stdClass $item, \stdClass $version, \stdClass $course, int $section, array $options = []): int {
        global $CFG;
        require_once($CFG->dirroot . '/course/lib.php');
        $manifest = package::extract($item, $version);

        $rules = rules::normalise($options + rules::get_defaults());
        // With cmi5, completion follows the moveOn rules of the package, not a rule of the teacher (q201).
        if ($manifest['format'] === package::FORMAT_CMI5 && $rules['completionstatus'] !== '') {
            $rules['completionstatus'] = rules::COMPLETION_CMI5;
        }
        $tracking = !empty($course->enablecompletion);
        $moduleinfo = create_module((object) [
            'modulename' => $this->get_modname(),
            'course' => $course->id,
            'section' => $section,
            'visible' => 1,
            'name' => $item->title,
            'introeditor' => $this->get_intro_editor($item),
            'showdescription' => 0,
            'cmidnumber' => '',
            'display' => $rules['display'],
            'grademethod' => $rules['grademethod'],
            'grade' => rules::DEFAULT_GRADE,
            // Completion from the reported status when the course tracks completion (M03.AC01).
            'completion' => $tracking ? COMPLETION_TRACKING_AUTOMATIC : COMPLETION_TRACKING_NONE,
            'completionstatus' => $tracking ? $rules['completionstatus'] : '',
        ]);
        return (int) $moduleinfo->coursemodule;
    }

    /**
     * Only TinCan packages become versions: checked on import from a storage location, on upload in the item
     * form and on direct upload in the activity (M06, TD-405), with the rules of {@see package::validate()}.
     *
     * @param string $path Local path of the file.
     * @throws \moodle_exception With the reason (error_package_*) if the file is not a valid package.
     */
    #[\Override]
    public function validate_package(string $path): void {
        package::validate_file($path);
    }

    #[\Override]
    public function read_upload_metadata(string $path, string $filename): array {
        $manifest = package::validate_file($path);
        $metadata = ['title' => $manifest['title'] ?? '', 'description' => $manifest['description'] ?? ''];
        // Shown after the type on the upload page: "xAPI package (cmi5)" (q212).
        if ($manifest['format'] === package::FORMAT_CMI5) {
            $metadata['standard'] = '(cmi5)';
        }
        return $metadata;
    }

    #[\Override]
    public function get_file_extensions(): array {
        // A cmi5 course structure may come alone, as cmi5.xml (q217).
        return ['zip', 'xml'];
    }

    #[\Override]
    public function get_expected_file(): string {
        return get_string('expectedfile_xapi', 'mod_nextpool');
    }

    #[\Override]
    public function check_update(\cm_info $cm, \stdClass $item, \stdClass $version): ?string {
        try {
            $next = package::validate(package::get_snapshot($version));
        } catch (\moodle_exception $e) {
            return get_string('noinplace_xapipackage', 'mod_nextpool', $e->getMessage());
        }
        $placement = placement_manager::get_by_cmid((int) $cm->id);
        if (!$placement) {
            return null;
        }
        $applied = version_manager::get((int) $placement->appliedversionid);
        $current = package::get_manifest($item, $applied);
        if ($current === null) {
            try {
                $current = package::validate(package::get_snapshot($applied));
            } catch (\moodle_exception $e) {
                // The applied version is broken; the new one can only be better.
                return null;
            }
        }
        // A cmi5 package may change its structure or come from TinCan (q211): units are recognised by their ids.
        $cmi5 = $current['format'] === package::FORMAT_CMI5 || $next['format'] === package::FORMAT_CMI5;
        // Statements of a different xAPI activity would no longer add up across versions.
        if (!$cmi5 && $current['activityid'] !== $next['activityid']) {
            return get_string('noinplace_xapiactivity', 'mod_nextpool', (object) [
                'from' => s($current['activityid']),
                'to' => s($next['activityid']),
            ]);
        }
        return null;
    }

    #[\Override]
    public function update_in_place(\cm_info $cm, \stdClass $item, \stdClass $version): void {
        if ($cm->modname !== $this->get_modname()) {
            throw new \moodle_exception('error_wrongmodule', 'local_nextpool');
        }
        // The next launch reads the applied version of the placement; learner data stays (M01.AC06).
        $manifest = package::extract($item, $version);
        self::follow_format((int) $cm->instance, $manifest['format']);
        rebuild_course_cache($cm->course, true);
        \core\event\course_module_updated::create_from_cm($cm, \context_module::instance($cm->id))->trigger();
    }

    /**
     * Adjust the completion rule when a version switches between TinCan and cmi5 (q201, q211).
     *
     * A cmi5 version completes by the rules of the package; a TinCan version gets the site default back. A rule
     * that is switched off stays off.
     *
     * @param int $instanceid Id of the nextpool record.
     * @param string $format Format of the new version.
     */
    private static function follow_format(int $instanceid, string $format): void {
        global $DB;
        $current = (string) $DB->get_field('nextpool', 'completionstatus', ['id' => $instanceid], MUST_EXIST);
        if ($current === '') {
            return;
        }
        if ($format === package::FORMAT_CMI5) {
            $wanted = rules::COMPLETION_CMI5;
        } else if ($current === rules::COMPLETION_CMI5) {
            $wanted = rules::get_defaults()['completionstatus'] ?: rules::COMPLETION_COMPLETEDORPASSED;
        } else {
            $wanted = $current;
        }
        if ($wanted !== $current) {
            $DB->set_field('nextpool', 'completionstatus', $wanted, ['id' => $instanceid]);
        }
    }

    #[\Override]
    public function extend_place_form(\MoodleQuickForm $form): void {
        $defaults = rules::get_defaults();
        $form->addElement('select', 'nextpool_display', get_string('display', 'mod_nextpool'), rules::get_display_menu());
        $form->addHelpButton('nextpool_display', 'display', 'mod_nextpool');
        $form->setDefault('nextpool_display', $defaults['display']);
        $form->addElement(
            'select',
            'nextpool_completionstatus',
            get_string('completionstatus', 'mod_nextpool'),
            rules::get_completion_menu()
        );
        $form->addHelpButton('nextpool_completionstatus', 'completionstatus', 'mod_nextpool');
        $form->setDefault('nextpool_completionstatus', $defaults['completionstatus']);
        $form->addElement('select', 'nextpool_grademethod', get_string('grademethod', 'mod_nextpool'), rules::get_grade_menu());
        $form->addHelpButton('nextpool_grademethod', 'grademethod', 'mod_nextpool');
        $form->setDefault('nextpool_grademethod', $defaults['grademethod']);
        foreach (['nextpool_display', 'nextpool_completionstatus', 'nextpool_grademethod'] as $name) {
            $form->setType($name, PARAM_ALPHA);
        }
    }

    /**
     * Activities with the xAPI player have learning data in the LRS (F15, q111); SCORM 2004 activities count as
     * without (pall-f, see {@see xapi_statistics}).
     *
     * @return bool
     */
    #[\Override]
    public function supports_learning_data(): bool {
        return true;
    }

    /**
     * Anonymous figures from the state of the learners of the placed activities (p110-a, p110-c, p110-d).
     *
     * @param \stdClass $item Item record.
     * @param int[] $cmids Course modules of the item's placements.
     * @return array|null See {@see \local_nextpool\local\content_type\base::get_learning_statistics()}.
     */
    #[\Override]
    public function get_learning_statistics(\stdClass $item, array $cmids): ?array {
        return xapi_statistics::compute($cmids);
    }

    #[\Override]
    public function get_place_options(\stdClass $data): array {
        return rules::normalise([
            'display' => $data->nextpool_display ?? null,
            'completionstatus' => $data->nextpool_completionstatus ?? null,
            'grademethod' => $data->nextpool_grademethod ?? null,
        ]);
    }
}
