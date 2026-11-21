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

/**
 * Real course backup/restore preserves an empty SCORM laboratory without accepting broken references.
 *
 * @package   mod_nextpool
 * @copyright 2026 eLeDia GmbH
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(\restore_nextpool_activity_structure_step::class)]
final class empty_scorm_restore_test extends \advanced_testcase {
    /** @var \stdClass Source course. */
    private \stdClass $course;
    /** @var \stdClass Laboratory with no imported package. */
    private \stdClass $module;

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
            'course' => $this->course->id, 'name' => 'Empty SCORM laboratory', 'playertype' => 'scorm2004',
        ]);
        require_once($CFG->dirroot . '/backup/util/includes/backup_includes.php');
        require_once($CFG->dirroot . '/backup/util/includes/restore_includes.php');
        $CFG->backup_file_logger_level = \backup::LOG_NONE;
        $CFG->keeptempdirectoriesonbackup = true;
    }

    /**
     * Back up the actual source course, including the module's current package binding.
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
        $id = $backup->get_backupid();
        $backup->execute_plan();
        $backup->destroy();
        return $id;
    }

    /**
     * Restore the actual backup plan into a fresh target course.
     *
     * @param string $id Backup id.
     * @return \stdClass Restored module.
     */
    private function restore(string $id): \stdClass {
        global $USER, $DB;
        $target = $this->getDataGenerator()->create_course();
        $restore = new \restore_controller(
            $id,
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
            \restore_controller_dbops::drop_restore_temp_tables($restore->get_restoreid());
            throw $exception;
        } finally {
            $restore->destroy();
        }
        return $DB->get_record('nextpool', ['course' => $target->id], '*', MUST_EXIST);
    }

    /**
     * Change only the binding in a genuine backup, keeping its package rows and archive intact.
     *
     * @param string $id Backup id.
     * @param int $packageid Replacement original package id.
     */
    private function change_package_binding(string $id, int $packageid): void {
        global $CFG;
        $files = glob($CFG->tempdir . '/backup/' . $id . '/activities/nextpool_*/nextpool.xml');
        $this->assertCount(1, $files);
        $xml = new \DOMDocument();
        $xml->load($files[0]);
        $field = $xml->getElementsByTagName('scormpackageid');
        $this->assertCount(1, $field);
        $field->item(0)->nodeValue = (string) $packageid;
        $xml->save($files[0]);
    }

    /**
     * A module that has never imported a package remains a usable empty laboratory after restore.
     */
    public function test_empty_scorm_laboratory_can_be_restored(): void {
        global $DB;
        $this->assertEquals(0, $this->module->scormpackageid);
        $this->assertFalse($DB->record_exists('nextpool_scorm_package', ['nextpoolid' => $this->module->id]));
        $restored = $this->restore($this->backup());
        $this->assertNotEquals($this->module->id, $restored->id);
        $this->assertNotEquals($this->course->id, $restored->course);
        $this->assertSame('scorm2004', $restored->playertype);
        $this->assertEquals(0, $restored->scormpackageid);
        $this->assertSame('Empty SCORM laboratory', $restored->name);
        $this->assertFalse($DB->record_exists('nextpool_scorm_package', ['nextpoolid' => $restored->id]));
        $this->assertFalse($DB->record_exists('nextpool_scorm_attempt', ['nextpoolid' => $restored->id]));
        $this->assertNotFalse(get_coursemodule_from_instance('nextpool', $restored->id));
    }

    /**
     * Invalid bindings must not become valid empty activities when mapping falls back to zero.
     *
     * @return array Test cases.
     */
    public static function invalid_bindings(): array {
        return ['unmapped positive id' => [987654321], 'negative id' => [-1]];
    }

    /**
     * A nonzero original binding must resolve to a valid package of this activity.
     *
     * @param int $packageid Invalid original binding.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('invalid_bindings')]
    public function test_invalid_binding_is_rejected(int $packageid): void {
        $id = $this->backup();
        $this->change_package_binding($id, $packageid);
        try {
            $this->restore($id);
            $this->fail('A missing package must not be restored as an empty laboratory.');
        } catch (\moodle_exception $exception) {
            $this->assertSame('scormerror', $exception->errorcode);
            $this->assertSame('restore-current-package', $exception->debuginfo);
        }
    }

    /**
     * Package rows with a zero current binding are contradictory rather than a valid empty laboratory.
     */
    public function test_zero_binding_with_packages_is_rejected(): void {
        $this->getDataGenerator()->get_plugin_generator('mod_nextpool')->create_scorm_package($this->module->id);
        $id = $this->backup();
        $this->change_package_binding($id, 0);
        try {
            $this->restore($id);
            $this->fail('A package needs a valid current binding.');
        } catch (\moodle_exception $exception) {
            $this->assertSame('scormerror', $exception->errorcode);
            $this->assertSame('restore-current-package', $exception->debuginfo);
        }
    }
}
