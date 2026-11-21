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

namespace mod_nextpool;

use mod_nextpool\local\scorm\attempt;

/**
 * Restored prototype state is checked against its real archive (bug133).
 *
 * @package   mod_nextpool
 * @copyright 2026 eLeDia GmbH
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(\restore_nextpool_activity_structure_step::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_nextpool\local\scorm\package::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(attempt::class)]
final class scorm_restore_hardening_test extends \advanced_testcase {
    /** @var \stdClass Source course. */
    private \stdClass $course;
    /** @var \stdClass Source module. */
    private \stdClass $module;
    /** @var \stdClass Source package. */
    private \stdClass $package;

    #[\Override]
    protected function setUp(): void {
        global $CFG;
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        set_config('scormenabled', 1, 'mod_nextpool');
        set_config('scormorigin', 'https://{launch}.nextpool-content.invalid', 'mod_nextpool');
        $this->course = $this->getDataGenerator()->create_course();
        $this->module = $this->getDataGenerator()->create_module('nextpool', [
            'course' => $this->course->id, 'playertype' => 'scorm2004',
        ]);
        $this->package = $this->getDataGenerator()->get_plugin_generator('mod_nextpool')->create_scorm_package($this->module->id);
        $learner = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $this->setUser($learner);
        $launch = attempt::launch($this->module->id);
        attempt::commit($launch['launchid'], $launch['token'], (object) [
            'requestid' => \core\uuid::generate(), 'revision' => 0, 'packageid' => (int) $this->package->id,
            'checkpoint' => (object) ['scos' => (object) ['a' => (object) ['location' => 'page2']],
                'sequencing' => new \stdClass(), 'activity' => 'a', 'status' => 'active', 'transition' => null],
        ]);
        $this->setAdminUser();
        require_once($CFG->dirroot . '/backup/util/includes/backup_includes.php');
        require_once($CFG->dirroot . '/backup/util/includes/restore_includes.php');
        $CFG->backup_file_logger_level = \backup::LOG_NONE;
        $CFG->keeptempdirectoriesonbackup = true;
    }

    /**
     * Back up the source with its learner row and files.
     *
     * @return string Backup id.
     */
    private function backup(): string {
        global $USER;
        $backup = new \backup_controller(
            \backup::TYPE_1COURSE,
            $this->course->id,
            \backup::FORMAT_MOODLE,
            \backup::INTERACTIVE_NO,
            \backup::MODE_GENERAL,
            $USER->id
        );
        $backupid = $backup->get_backupid();
        $backup->execute_plan();
        $backup->destroy();
        return $backupid;
    }

    /**
     * Restore a test archive to a new course.
     *
     * @param string $backupid Backup id.
     * @return \stdClass Target instance.
     */
    private function restore(string $backupid): \stdClass {
        global $USER, $DB;
        $target = $this->getDataGenerator()->create_course();
        $restore = new \restore_controller(
            $backupid,
            $target->id,
            \backup::INTERACTIVE_NO,
            \backup::MODE_GENERAL,
            $USER->id,
            \backup::TARGET_CURRENT_ADDING
        );
        try {
            $this->assertTrue($restore->execute_precheck());
            $restore->execute_plan();
        } catch (\Throwable $exception) {
            // Failed restore plans do not reach Core's final temporary-table cleanup step.
            \restore_controller_dbops::drop_restore_temp_tables($restore->get_restoreid());
            throw $exception;
        } finally {
            $restore->destroy();
        }
        return $DB->get_record('nextpool', ['course' => $target->id], '*', MUST_EXIST);
    }

    /**
     * Replace a field in the synthetic archive's activity XML.
     *
     * @param string $backupid Backup id.
     * @param string $field Field name.
     * @param string $value New value.
     */
    private function change_field(string $backupid, string $field, string $value): void {
        global $CFG;
        foreach (glob($CFG->tempdir . '/backup/' . $backupid . '/activities/nextpool_*/nextpool.xml') as $file) {
            $dom = new \DOMDocument();
            $dom->load($file);
            $nodes = $dom->getElementsByTagName($field);
            $this->assertGreaterThan(0, $nodes->length);
            $nodes->item(0)->nodeValue = $value;
            $dom->save($file);
        }
    }

    /**
     * Forged manifest metadata and unpacked files are replaced by the validated archive.
     */
    public function test_manifest_and_unpacked_files_are_derived_from_archive(): void {
        global $CFG, $DB;
        $backupid = $this->backup();
        $this->change_field($backupid, 'manifestjson', '{"activities":{"a":{"href":"https://example.org/evil"}}}');
        $sourcefile = get_file_storage()->get_file(
            \context_module::instance($this->module->cmid)->id,
            'mod_nextpool',
            'scormpackage',
            $this->package->id,
            '/',
            'a.html'
        );
        $hash = $sourcefile->get_contenthash();
        file_put_contents(
            $CFG->tempdir . '/backup/' . $backupid . '/files/' . substr($hash, 0, 2) . '/' . $hash,
            '<script>untrusted backup file</script>'
        );
        $module = $this->restore($backupid);
        $package = $DB->get_record('nextpool_scorm_package', ['id' => $module->scormpackageid], '*', MUST_EXIST);
        $this->assertSame($this->package->manifestjson, $package->manifestjson);
        $cm = get_coursemodule_from_instance('nextpool', $module->id);
        $file = get_file_storage()->get_file(
            \context_module::instance($cm->id)->id,
            'mod_nextpool',
            'scormpackage',
            $package->id,
            '/',
            'a.html'
        );
        $this->assertSame('<p>A</p>', $file->get_content());
    }

    /**
     * A checkpoint cannot name an activity outside the restored archive.
     */
    public function test_checkpoint_is_validated_against_archive(): void {
        $backupid = $this->backup();
        $this->change_field($backupid, 'checkpoint', '{"scos":{},"sequencing":{},"activity":"foreign",'
            . '"status":"active","transition":null}');
        try {
            $this->restore($backupid);
            $this->fail('A checkpoint naming a foreign activity must be rejected.');
        } catch (\moodle_exception $exception) {
            $this->assertSame('scormerror', $exception->errorcode);
            $this->assertSame('activity', $exception->debuginfo);
        }
    }

    /**
     * Unsupported player types fail before a restored instance can use them.
     */
    public function test_unknown_player_type_is_rejected(): void {
        $backupid = $this->backup();
        $this->change_field($backupid, 'playertype', 'unexpected');
        try {
            $this->restore($backupid);
            $this->fail('An unsupported player type must be rejected.');
        } catch (\moodle_exception $exception) {
            $this->assertSame('scormerror', $exception->errorcode);
            $this->assertSame('restore-playertype', $exception->debuginfo);
        }
    }
}
