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

use local_nextpool\local\direct_upload;
use local_nextpool\local\item_manager;
use local_nextpool\local\placement_manager;
use local_nextpool\local\policy;
use local_nextpool\local\status;
use local_nextpool\local\version_manager;
use mod_nextpool\local\package;
use mod_nextpool\local\upload;

/**
 * Activity form way "Upload a package" (M06 task78d, TD-406, test92 on the server side).
 *
 * @package   mod_nextpool
 * @copyright 2026 eLeDia GmbH
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(upload::class)]
#[\PHPUnit\Framework\Attributes\CoversFunction('nextpool_add_instance')]
#[\PHPUnit\Framework\Attributes\CoversFunction('nextpool_get_course_content_items')]
final class upload_test extends \advanced_testcase {
    /** @var \stdClass Course. */
    private \stdClass $course;
    /** @var \stdClass Editing teacher of the course. */
    private \stdClass $teacher;
    /** @var \mod_nextpool_generator */
    private \mod_nextpool_generator $generator;
    /** @var \local_nextpool_generator */
    private \local_nextpool_generator $catalogue;

    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->course = $this->getDataGenerator()->create_course(['enablecompletion' => 1]);
        $this->teacher = $this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher');
        $this->generator = $this->getDataGenerator()->get_plugin_generator('mod_nextpool');
        $this->catalogue = $this->getDataGenerator()->get_plugin_generator('local_nextpool');
        $this->setUser($this->teacher);
    }

    /**
     * A package in the draft area of the current user, as the file picker leaves it.
     *
     * @param array $files Changes to the fixture package.
     * @return int Draft item id.
     */
    private function draft(array $files = []): int {
        global $USER;
        $draftitemid = file_get_unused_draft_itemid();
        get_file_storage()->create_file_from_string([
            'contextid' => \context_user::instance($USER->id)->id,
            'component' => 'user',
            'filearea' => 'draft',
            'itemid' => $draftitemid,
            'filepath' => '/',
            'filename' => 'Fire safety.zip',
        ], $this->generator->create_package($files));
        return $draftitemid;
    }

    /**
     * Create the activity as the form does with the upload way.
     *
     * @param int $draftitemid Draft item id of the package.
     * @param array $fields Further form fields.
     * @return \stdClass Course module record.
     */
    private function create_activity(int $draftitemid, array $fields = []): \stdClass {
        $file = upload::get_draft_file($draftitemid);
        $path = make_request_directory() . '/upload.zip';
        $file->copy_content_to($path);
        $placement = direct_upload::create_and_place(
            $this->course->id,
            0,
            0,
            $path,
            $file->get_filename(),
            'xapi',
            (object) [
                'title' => $fields['name'] ?? 'Fire safety', 'license' => 'cc-4.0',
                'authors' => upload::get_authors($fields['author'] ?? fullname($this->teacher), $this->teacher),
            ],
            $fields
        );
        $cm = get_fast_modinfo($this->course->id)->get_cm($placement->cmid);
        return (object) ['id' => $cm->instance, 'cmid' => $cm->id];
    }

    /**
     * Saving the form creates item, file, published version 1 and placement with the activity (M06.AC01, AC02).
     */
    public function test_create_from_upload_page(): void {
        global $DB;
        $source = $this->catalogue->create_source('moodle');
        $this->assertTrue(upload::is_available());

        $cm = $this->create_activity($this->draft(), ['display' => 'window']);

        $placement = placement_manager::get_by_cmid((int) $cm->cmid);
        $this->assertNotNull($placement);
        $this->assertSame(policy::AUTO, $placement->policy);
        $item = item_manager::get((int) $placement->itemid);
        $this->assertSame('Fire safety', $item->title);
        $this->assertSame('cc-4.0', $item->license);
        $this->assertEquals(\context_course::instance($this->course->id)->id, $item->contextid);
        $this->assertEquals($this->course->id, $item->origincourseid);
        $this->assertSame(status::PUBLISHED, $item->status);
        $authors = $DB->get_records(item_manager::AUTHOR_TABLE, ['itemid' => $item->id]);
        $this->assertCount(1, $authors);
        $this->assertEquals($this->teacher->id, reset($authors)->userid);
        $version = version_manager::get((int) $placement->appliedversionid);
        $this->assertSame(1, (int) $version->versionnr);
        $this->assertSame(status::PUBLISHED, $version->status);
        $this->assertSame('Fire safety.zip', $version->filename);
        $this->assertNotNull($source->stat(direct_upload::get_path($this->course->id, (int) $item->id, 'Fire safety.zip')));
        // Unpacked on save: the first launch does not wait.
        $this->assertNotNull(package::get_manifest($item, $version));
        $this->assertSame('window', $DB->get_field('nextpool', 'display', ['id' => $cm->id]));
    }

    /**
     * A different author name is kept as free text (q53).
     */
    public function test_author_as_text(): void {
        global $DB;
        $this->catalogue->create_source('moodle');
        $cm = $this->create_activity($this->draft(), ['author' => 'Ada Author']);
        $placement = placement_manager::get_by_cmid((int) $cm->cmid);
        $authors = $DB->get_records(item_manager::AUTHOR_TABLE, ['itemid' => $placement->itemid]);
        $this->assertSame('Ada Author', reset($authors)->name);
        $this->assertEmpty(reset($authors)->userid);
    }

    /**
     * An invalid package leaves neither activity nor item nor file (M06.AC03).
     */
    public function test_invalid_package_creates_nothing(): void {
        // The failing save rolls back the transaction of add_moduleinfo(), not the test.
        $this->preventResetByRollback();
        global $DB;
        $source = $this->catalogue->create_source('moodle');
        try {
            $this->create_activity($this->draft(['tincan.xml' => null]));
            $this->fail('An invalid package was accepted.');
        } catch (\moodle_exception $e) {
            $this->assertSame('error_package_notincan', $e->errorcode);
        }
        if ($DB->is_transaction_started()) {
            // What the exception handler of a request does.
            $DB->force_transaction_rollback();
        }
        $this->assertSame(0, $DB->count_records('course_modules', ['course' => $this->course->id]));
        $this->assertSame(0, $DB->count_records('nextpool', ['course' => $this->course->id]));
        $this->assertSame(0, $DB->count_records(item_manager::TABLE));
        $this->assertSame([], $source->list_entries(''));
    }

    /**
     * Placing from the catalogue does not take the upload way.
     */
    public function test_place_unchanged(): void {
        global $DB;
        $this->setAdminUser();
        $this->catalogue->create_source('moodle');
        $item = $this->generator->create_xapi_item();
        $placement = $this->generator->place($item, $this->course);
        $this->assertSame((int) $item->id, (int) $placement->itemid);
        $this->assertSame(1, $DB->count_records(item_manager::TABLE));
    }

    /**
     * Helpers of the form: draft file, storage location check and authors.
     */
    public function test_helpers(): void {
        $this->assertNull(upload::get_draft_file(0));
        $this->assertNull(upload::get_draft_file(file_get_unused_draft_itemid()));
        $this->assertSame('Fire safety.zip', upload::get_draft_file($this->draft())->get_filename());
        $this->assertSame(get_string('error_nouploadsource', 'local_nextpool'), upload::check_storage_location());
        $this->catalogue->create_source('moodle');
        $this->assertNull(upload::check_storage_location());
        $this->assertSame([['userid' => (int) $this->teacher->id]], upload::get_authors(fullname($this->teacher), $this->teacher));
        $this->assertSame([['name' => 'Ada']], upload::get_authors(' Ada ', $this->teacher));
        $this->assertSame('<p>a &amp; b</p>', upload::description_to_html(' a & b '));
        $this->assertSame('', upload::description_to_html(''));
    }

    /**
     * The chooser opens the form with both ways once uploads are possible, the catalogue otherwise (TD-406).
     */
    public function test_chooser_entry(): void {
        global $CFG;
        require_once($CFG->dirroot . '/mod/nextpool/lib.php');
        $default = new \core_course\local\entity\content_item(
            1,
            'nextpool',
            new \core_course\local\entity\string_title('Nextpool'),
            new \moodle_url('/course/mod.php', ['id' => $this->course->id, 'add' => 'nextpool']),
            '',
            'Help',
            MOD_ARCHETYPE_OTHER,
            'mod_nextpool',
            MOD_PURPOSE_CONTENT
        );
        $items = nextpool_get_course_content_items($default, $this->teacher, $this->course);
        $this->assertStringContainsString('/local/nextpool/catalogue.php', $items[0]->get_link()->out(false));

        $this->catalogue->create_source('moodle');
        $items = nextpool_get_course_content_items($default, $this->teacher, $this->course);
        $this->assertStringContainsString('/course/mod.php', $items[0]->get_link()->out(false));
        $this->assertSame(get_string('chooser_help', 'mod_nextpool'), $items[0]->get_help());
    }
}
