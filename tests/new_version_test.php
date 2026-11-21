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
use local_nextpool\local\version_manager;
use mod_nextpool\local\launcher;
use mod_nextpool\local\upload;

/**
 * New version of an uploaded package from the activity settings, and the lock once the item is available
 * outside its course (M06 task78e, TD-407, test93 on the server side).
 *
 * @package   mod_nextpool
 * @copyright 2026 eLeDia GmbH
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(upload::class)]
#[\PHPUnit\Framework\Attributes\CoversFunction('nextpool_update_instance')]
final class new_version_test extends \advanced_testcase {
    /** @var \stdClass Course. */
    private \stdClass $course;
    /** @var \stdClass Editing teacher of the course. */
    private \stdClass $teacher;
    /** @var \mod_nextpool_generator */
    private \mod_nextpool_generator $generator;
    /** @var \local_nextpool_generator */
    private \local_nextpool_generator $catalogue;

    #[\Override]
    public static function setUpBeforeClass(): void {
        global $CFG;
        require_once($CFG->libdir . '/completionlib.php');
        require_once($CFG->libdir . '/gradelib.php');
        require_once($CFG->dirroot . '/mod/nextpool/lib.php');
        parent::setUpBeforeClass();
    }

    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        // Grade and completion follow progress_updated through an observer that waits for the outermost
        // transaction (bug63), and a refused version rolls back the service's transaction.
        $this->preventResetByRollback();
        $this->course = $this->getDataGenerator()->create_course(['enablecompletion' => 1]);
        $this->teacher = $this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher');
        $this->generator = $this->getDataGenerator()->get_plugin_generator('mod_nextpool');
        $this->catalogue = $this->getDataGenerator()->get_plugin_generator('local_nextpool');
        $this->catalogue->create_source('moodle');
        $this->setUser($this->teacher);
    }

    /**
     * A package in the draft area of the current user, as the file picker leaves it.
     *
     * @param array $files Changes to the fixture package.
     * @param string $filename File name.
     * @return int Draft item id.
     */
    private function draft(array $files = [], string $filename = 'Fire safety.zip'): int {
        global $USER;
        $draftitemid = file_get_unused_draft_itemid();
        get_file_storage()->create_file_from_string([
            'contextid' => \context_user::instance($USER->id)->id,
            'component' => 'user',
            'filearea' => 'draft',
            'itemid' => $draftitemid,
            'filepath' => '/',
            'filename' => $filename,
        ], $this->generator->create_package($files));
        return $draftitemid;
    }

    /**
     * An activity created with the upload way.
     *
     * @return \cm_info
     */
    private function uploaded(): \cm_info {
        $file = upload::get_draft_file($this->draft());
        $path = make_request_directory() . '/upload.zip';
        $file->copy_content_to($path);
        $placement = direct_upload::create_and_place(
            $this->course->id,
            0,
            0,
            $path,
            $file->get_filename(),
            'xapi',
            (object) ['title' => 'Fire safety', 'license' => 'cc-4.0'],
            ['completionstatus' => 'completedorpassed']
        );
        return get_fast_modinfo($this->course)->get_cm((int) $placement->cmid);
    }

    /**
     * Save the activity settings as the form does.
     *
     * @param \cm_info $cm Course module.
     * @param array $fields Form fields, e.g. newpackage.
     */
    private function save(\cm_info $cm, array $fields): void {
        global $DB;
        $data = $DB->get_record('nextpool', ['id' => $cm->instance], '*', MUST_EXIST);
        $data->instance = $data->id;
        $data->coursemodule = $cm->id;
        foreach ($fields as $name => $value) {
            $data->$name = $value;
        }
        nextpool_update_instance($data);
    }

    /**
     * A package with the same activity id becomes version 2, used from the next launch; completion, grade and
     * statements stay (M06.AC06).
     */
    public function test_new_version_keeps_results(): void {
        global $DB;
        $cm = $this->uploaded();
        $student = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $this->generator->send_launch_statement(
            launcher::start($cm, (int) $student->id)->url,
            'passed',
            ['score' => ['scaled' => 0.8], 'success' => true]
        );
        $statements = $DB->count_records('local_eledia_lrs_statement');
        $this->assertGreaterThan(0, $statements);

        $draft = $this->draft(['index.html' => '<html><body>Version 2</body></html>'], 'Fire safety v2.zip');
        $file = upload::get_draft_file($draft);
        $checked = upload::check_new_version($cm, $file);
        $this->assertFalse($checked['activitychanged']);
        $this->save($cm, [
            'newpackage' => $draft,
            'changelog_editor' => ['text' => '<p>Typo fixed</p>', 'format' => FORMAT_HTML],
        ]);

        $placement = placement_manager::get_by_cmid((int) $cm->id);
        $version = version_manager::get((int) $placement->appliedversionid);
        $this->assertSame(2, (int) $version->versionnr);
        $this->assertSame('Fire safety v2.zip', $version->filename);
        $this->assertSame('<p>Typo fixed</p>', $version->changelog);
        $this->assertSame((int) $version->id, (int) item_manager::get((int) $placement->itemid)->currentversionid);
        $cm = get_fast_modinfo($this->course)->get_cm((int) $cm->id);
        $this->assertSame(2, (int) launcher::get_target((int) $cm->id)->version->versionnr);
        $this->assertSame($statements, $DB->count_records('local_eledia_lrs_statement'));
        $completion = (new \completion_info($this->course))->get_data($cm, false, (int) $student->id);
        $this->assertSame(COMPLETION_COMPLETE, (int) $completion->completionstate);
        $grades = grade_get_grades($this->course->id, 'mod', 'nextpool', $cm->instance, (int) $student->id);
        $this->assertEquals(80.0, $grades->items[0]->grades[$student->id]->grade);

        // The same package again is refused before anything is written.
        $this->expectExceptionMessage(get_string('error_unchanged', 'local_nextpool'));
        upload::check_new_version($cm, $file);
    }

    /**
     * A package of another xAPI activity is saved only after the confirmation (M06.AC07).
     */
    public function test_other_activity_needs_confirmation(): void {
        $cm = $this->uploaded();
        $manifest = $this->generator->create_manifest('https://example.com/xapi/other');
        $draft = $this->draft(['tincan.xml' => $manifest], 'other.zip');

        $checked = upload::check_new_version($cm, upload::get_draft_file($draft));
        $this->assertTrue($checked['activitychanged']);
        $this->assertSame('https://example.com/xapi/nextpool-fixture', $checked['previousactivityid']);
        $this->assertSame('https://example.com/xapi/other', $checked['activityid']);

        try {
            $this->save($cm, ['newpackage' => $draft]);
            $this->fail('A different activity id was accepted without confirmation.');
        } catch (\moodle_exception $e) {
            $this->assertSame('error_noinplace', $e->errorcode);
        }
        $placement = placement_manager::get_by_cmid((int) $cm->id);
        $this->assertSame(1, (int) version_manager::get((int) $placement->appliedversionid)->versionnr);

        $this->save($cm, ['newpackage' => $draft, 'confirmactivitychange' => 1]);
        $placement = placement_manager::get_by_cmid((int) $cm->id);
        $this->assertSame(2, (int) version_manager::get((int) $placement->appliedversionid)->versionnr);
    }

    /**
     * Once the item is available in the course category, uploading is locked, also for a forged request; the
     * note links to the proposal page of the catalogue for those who may propose (M06.AC08, F07.AC09, AC18).
     */
    public function test_locked_after_widening(): void {
        global $DB;
        $cm = $this->uploaded();
        $item = upload::get_uploaded_item($cm);
        $this->assertNotNull($item);
        $this->assertTrue(\local_nextpool\local\direct_upload::can_upload($cm));

        $this->setAdminUser();
        $categorycontext = \context_coursecat::instance((int) $this->course->category);
        item_manager::update((int) $item->id, (object) ['contextid' => $categorycontext->id]);
        $item = item_manager::get((int) $item->id);
        $this->assertFalse(\local_nextpool\local\direct_upload::can_upload($cm));

        $this->setUser($this->teacher);
        $url = upload::get_propose_url($cm);
        $expected = new \moodle_url('/local/nextpool/propose.php', ['cmid' => $cm->id]);
        $this->assertSame($expected->out(false), $url->out(false));
        // Without the capability to propose versions there is no link (F07.AC18).
        $coursecontext = \context_course::instance($this->course->id);
        $roleid = (int) $DB->get_field('role', 'id', ['shortname' => 'editingteacher']);
        assign_capability('local/nextpool:proposeversions', CAP_PROHIBIT, $roleid, $coursecontext);
        accesslib_clear_all_caches_for_unit_testing();
        $this->assertNull(upload::get_propose_url($cm));
        unassign_capability('local/nextpool:proposeversions', $roleid, $coursecontext);
        accesslib_clear_all_caches_for_unit_testing();

        $draft = $this->draft(['index.html' => '<html><body>Forged</body></html>']);
        try {
            $this->save($cm, ['newpackage' => $draft]);
            $this->fail('A forged upload into a widened item was accepted.');
        } catch (\moodle_exception $e) {
            $this->assertSame('error_uploadnotallowed', $e->errorcode);
        }
        try {
            upload::check_new_version($cm, upload::get_draft_file($draft));
            $this->fail('The check accepted an upload into a widened item.');
        } catch (\moodle_exception $e) {
            $this->assertSame('error_uploadnotallowed', $e->errorcode);
        }
        $this->assertCount(1, version_manager::get_versions((int) $item->id));
    }

    /**
     * Activities placed from the catalogue have no section "Package", and saving without a file changes nothing.
     */
    public function test_catalogue_item_and_empty_field(): void {
        $this->setAdminUser();
        $item = $this->generator->create_xapi_item();
        $placement = $this->generator->place($item, $this->course);
        $cm = get_fast_modinfo($this->course)->get_cm((int) $placement->cmid);
        $this->assertNull(upload::get_uploaded_item($cm));

        $this->setUser($this->teacher);
        $uploaded = $this->uploaded();
        $this->save($uploaded, ['newpackage' => file_get_unused_draft_itemid(), 'name' => 'Renamed']);
        $placement = placement_manager::get_by_cmid((int) $uploaded->id);
        $this->assertSame(1, (int) version_manager::get((int) $placement->appliedversionid)->versionnr);
        $applied = upload::get_applied($uploaded);
        $this->assertSame('https://example.com/xapi/nextpool-fixture', $applied['activityid']);
    }
}
