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

use local_nextpool\local\item_types;
use local_nextpool\local\placement_manager;
use local_nextpool\local\version_manager;
use mod_nextpool\content_type\xapi;
use mod_nextpool\local\package;
use mod_nextpool\local\rules;

/**
 * Tests for the content type handler xapi: place, check and apply updates (task47, M01.AC01, M01.AC06).
 *
 * @package   mod_nextpool
 * @copyright 2026 eLeDia GmbH
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(xapi::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(hook_callbacks::class)]
final class content_type_xapi_test extends \advanced_testcase {
    /** @var \mod_nextpool_generator */
    private \mod_nextpool_generator $generator;

    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        item_types::reset_cache();
        $this->generator = $this->getDataGenerator()->get_plugin_generator('mod_nextpool');
    }

    /**
     * Replace the snapshot of a version with a package without tincan.xml, as a version imported before the
     * handler checked packages (task78d) may have.
     *
     * @param \stdClass $version Version record.
     */
    private function break_snapshot(\stdClass $version): void {
        $file = version_manager::get_file((int) $version->id);
        $record = [
            'contextid' => $file->get_contextid(),
            'component' => $file->get_component(),
            'filearea' => $file->get_filearea(),
            'itemid' => $file->get_itemid(),
            'filepath' => $file->get_filepath(),
            'filename' => $file->get_filename(),
        ];
        $file->delete();
        get_file_storage()->create_file_from_string($record, $this->generator->create_package(['tincan.xml' => null]));
    }

    /**
     * The module registers itself as handler of xapi items through the catalogue hook.
     */
    public function test_registered_through_hook(): void {
        $this->assertTrue(item_types::is_placeable('xapi'));
        $this->assertInstanceOf(xapi::class, item_types::get_handler('xapi'));
    }

    /**
     * The item description reaches the course only purified: core shows intros without cleaning (bug41).
     */
    public function test_place_purifies_intro(): void {
        global $DB;
        $course = $this->getDataGenerator()->create_course();
        $item = $this->generator->create_xapi_item([
            'description' => '<p onclick="alert(1)">Safe text</p><script>alert(2)</script>',
            'descriptionformat' => FORMAT_HTML,
        ]);

        $placement = $this->generator->place($item, $course);

        $cm = get_fast_modinfo($course)->get_cm((int) $placement->cmid);
        $instance = $DB->get_record('nextpool', ['id' => $cm->instance], 'intro, introformat', MUST_EXIST);
        $this->assertStringContainsString('Safe text', $instance->intro);
        $this->assertStringNotContainsString('<script', $instance->intro);
        $this->assertStringNotContainsString('onclick', $instance->intro);
        $this->assertEquals(FORMAT_HTML, $instance->introformat);
    }

    /**
     * Placing creates a Nextpool activity with the item title and version 1 (M01.AC01).
     */
    public function test_place_creates_activity(): void {
        global $DB;
        $course = $this->getDataGenerator()->create_course(['enablecompletion' => 1]);
        $item = $this->generator->create_xapi_item(['title' => 'Fire safety basics']);

        $placement = $this->generator->place($item, $course, 'auto', [
            'display' => rules::DISPLAY_WINDOW,
            'completionstatus' => rules::COMPLETION_PASSED,
            'grademethod' => rules::GRADE_LATEST,
        ]);

        $cm = get_fast_modinfo($course)->get_cm((int) $placement->cmid);
        $this->assertSame('nextpool', $cm->modname);
        $this->assertSame('Fire safety basics', $cm->name);
        $this->assertSame(1, (int) version_manager::get((int) $placement->appliedversionid)->versionnr);
        $instance = $DB->get_record('nextpool', ['id' => $cm->instance], '*', MUST_EXIST);
        $this->assertSame(rules::DISPLAY_WINDOW, $instance->display);
        $this->assertSame(rules::COMPLETION_PASSED, $instance->completionstatus);
        $this->assertSame(rules::GRADE_LATEST, $instance->grademethod);
        $this->assertEquals(rules::DEFAULT_GRADE, $instance->grade);
        $this->assertEquals(COMPLETION_TRACKING_AUTOMATIC, $cm->completion);
        $this->assertNotNull(package::get_file($item, (int) $placement->appliedversionid, 'index.html'));
    }

    /**
     * Without completion tracking in the course the activity has no completion rule.
     */
    public function test_place_without_completion_tracking(): void {
        global $DB;
        $course = $this->getDataGenerator()->create_course(['enablecompletion' => 0]);
        $placement = $this->generator->place($this->generator->create_xapi_item(), $course);
        $cm = get_fast_modinfo($course)->get_cm((int) $placement->cmid);
        $this->assertEquals(COMPLETION_TRACKING_NONE, $cm->completion);
        $this->assertSame('', $DB->get_field('nextpool', 'completionstatus', ['id' => $cm->instance]));
    }

    /**
     * An invalid package cannot be placed; no activity is left behind.
     */
    public function test_place_rejects_invalid_package(): void {
        global $DB;
        $course = $this->getDataGenerator()->create_course();
        $item = $this->generator->create_xapi_item();
        $this->break_snapshot(version_manager::get((int) $item->currentversionid));
        try {
            $this->generator->place($item, $course);
            $this->fail('An invalid package was placed.');
        } catch (\moodle_exception $e) {
            $this->assertSame('error_package_notincan', $e->errorcode);
        }
        $this->assertSame(0, $DB->count_records('nextpool', ['course' => $course->id]));
    }

    /**
     * A file that is no valid TinCan package never becomes a version (M06, task78d).
     */
    public function test_import_rejects_invalid_package(): void {
        global $DB;
        try {
            $this->generator->create_xapi_item(['title' => 'Broken'], ['tincan.xml' => null]);
            $this->fail('An invalid package became a version.');
        } catch (\moodle_exception $e) {
            $this->assertSame('error_package_notincan', $e->errorcode);
        }
        $itemid = (int) $DB->get_field('local_nextpool_item', 'id', ['title' => 'Broken'], MUST_EXIST);
        $this->assertSame([], version_manager::get_versions($itemid));
    }

    /**
     * The placement form gets display, completion and grade rule; the options go to place().
     */
    public function test_place_form_options(): void {
        $form = new \MoodleQuickForm('test', 'post', '');
        $handler = new xapi();
        $handler->extend_place_form($form);
        foreach (['nextpool_display', 'nextpool_completionstatus', 'nextpool_grademethod'] as $name) {
            $this->assertTrue($form->elementExists($name), $name);
        }
        $this->assertSame([
            'display' => rules::DISPLAY_WINDOW,
            'completionstatus' => rules::COMPLETION_COMPLETED,
            'grademethod' => rules::GRADE_HIGHEST,
        ], $handler->get_place_options((object) [
            'nextpool_display' => rules::DISPLAY_WINDOW,
            'nextpool_completionstatus' => rules::COMPLETION_COMPLETED,
            'nextpool_grademethod' => 'unknown',
        ]));
    }

    /**
     * Updates with another xAPI activity id or an invalid package are refused with a reason.
     */
    public function test_check_update(): void {
        $course = $this->getDataGenerator()->create_course();
        $item = $this->generator->create_xapi_item();
        $placement = $this->generator->place($item, $course, 'notify');
        $cm = get_fast_modinfo($course)->get_cm((int) $placement->cmid);
        $handler = new xapi();

        $same = $this->generator->publish_xapi_version((int) $item->id, ['assets/style.css' => 'body { color: red; }']);
        $this->assertNull($handler->check_update($cm, $item, $same));

        $other = $this->generator->publish_xapi_version((int) $item->id, [
            'tincan.xml' => $this->generator->create_manifest('https://example.com/xapi/other'),
        ]);
        $this->assertSame(get_string('noinplace_xapiactivity', 'mod_nextpool', (object) [
            'from' => 'https://example.com/xapi/nextpool-fixture',
            'to' => 'https://example.com/xapi/other',
        ]), $handler->check_update($cm, $item, $other));

        $broken = $this->generator->publish_xapi_version((int) $item->id, ['assets/style.css' => 'body { color: blue; }']);
        $this->break_snapshot($broken);
        $reason = get_string('noinplace_xapipackage', 'mod_nextpool', get_string('error_package_notincan', 'mod_nextpool'));
        $this->assertSame($reason, $handler->check_update($cm, $item, $broken));
    }

    /**
     * An automatic update keeps the course module and unpacks the new version (M01.AC06).
     */
    public function test_update_in_place_keeps_cm(): void {
        // Placements get the version from an observer that runs after the commit (bug164).
        $this->preventResetByRollback();
        $course = $this->getDataGenerator()->create_course();
        $item = $this->generator->create_xapi_item();
        $placement = $this->generator->place($item, $course, 'auto');

        $version = $this->generator->publish_xapi_version((int) $item->id, ['assets/style.css' => 'body { color: red; }']);
        $this->expectOutputRegex('/updated to version 2/');
        $this->runAdhocTasks(\local_nextpool\task\distribute_version::class);
        $this->runAdhocTasks();

        $updated = placement_manager::get((int) $placement->id);
        $this->assertSame((int) $placement->cmid, (int) $updated->cmid);
        $this->assertSame((int) $version->id, (int) $updated->appliedversionid);
        $file = package::get_file($item, (int) $version->id, 'assets/style.css');
        $this->assertSame('body { color: red; }', $file->get_content());
    }

    /**
     * An update with another activity id is offered to the teacher instead of applied.
     */
    public function test_changed_activity_is_downgraded(): void {
        // Placements get the version from an observer that runs after the commit (bug164).
        $this->preventResetByRollback();
        $course = $this->getDataGenerator()->create_course();
        $item = $this->generator->create_xapi_item();
        $placement = $this->generator->place($item, $course, 'auto');

        $version = $this->generator->publish_xapi_version((int) $item->id, [
            'tincan.xml' => $this->generator->create_manifest('https://example.com/xapi/other'),
        ]);
        $this->expectOutputRegex('/offered to the teachers/');
        $this->runAdhocTasks(\local_nextpool\task\distribute_version::class);
        $this->runAdhocTasks();

        $updated = placement_manager::get((int) $placement->id);
        $this->assertSame((int) $placement->appliedversionid, (int) $updated->appliedversionid);
        $this->assertSame((int) $version->id, (int) $updated->pendingversionid);
    }
}
