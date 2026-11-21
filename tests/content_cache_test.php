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

use local_eledia_lrs\local\credential_manager;
use mod_nextpool\local\launcher;

/**
 * Tests for the cache strategy of content.php (bug46, bug233): browser cache per launch URL, cached target.
 *
 * @package   mod_nextpool
 * @copyright 2026 eLeDia GmbH
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(launcher::class)]
final class content_cache_test extends \advanced_testcase {
    /** @var \mod_nextpool_generator */
    private \mod_nextpool_generator $generator;

    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->generator = $this->getDataGenerator()->get_plugin_generator('mod_nextpool');
    }

    /**
     * A course with a placed fixture package, an enrolled student and the key of a started launch.
     *
     * @return array item, placement, cm (cm_info), student, key
     */
    private function launched(): array {
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $item = $this->generator->create_xapi_item(['title' => 'Fire safety basics']);
        $placement = $this->generator->place($item, $course);
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $cm = get_fast_modinfo($course)->get_cm((int) $placement->cmid);
        $key = launcher::start($cm, (int) $student->id)->key;
        return ['item' => $item, 'placement' => $placement, 'cm' => $cm, 'student' => $student, 'key' => $key];
    }

    /**
     * Database reads of a call.
     *
     * @param callable $call The call.
     * @return int
     */
    private function reads(callable $call): int {
        global $DB;
        $before = $DB->perf_get_reads();
        $call();
        return $DB->perf_get_reads() - $before;
    }

    /**
     * Package files are cached by the browser only, for a long time (bug46, PO decision 2026-11-11).
     *
     * @param string $filename File name in the package.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('static_file_provider')]
    public function test_send_options(string $filename): void {
        $this->assertGreaterThanOrEqual(YEARSECS, launcher::FILE_LIFETIME);
        $this->assertSame(launcher::FILE_LIFETIME, launcher::get_file_lifetime($filename));
        $options = launcher::get_send_options($filename);
        $this->assertSame('private', $options['cacheability']);
        $this->assertTrue($options['immutable']);
    }

    /**
     * Static package files for test_send_options().
     *
     * @return array
     */
    public static function static_file_provider(): array {
        return [
            'script' => ['main.bundle.js'],
            'style' => ['style.css'],
            'image' => ['logo.png'],
            'data' => ['data.json'],
            'html in the name only' => ['page.html.js'],
        ];
    }

    /**
     * HTML pages get the compatibility script on delivery (bug99), so the browser must not keep them
     * as immutable: after an upgrade the same URL delivers another page (bug233).
     *
     * @param string $filename File name in the package.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('html_page_provider')]
    public function test_html_pages_are_not_cached(string $filename): void {
        $this->assertSame(0, launcher::get_file_lifetime($filename));
        $options = launcher::get_send_options($filename);
        $this->assertSame('private', $options['cacheability']);
        $this->assertFalse($options['immutable']);
    }

    /**
     * HTML pages for test_html_pages_are_not_cached().
     *
     * @return array
     */
    public static function html_page_provider(): array {
        return [
            'html' => ['index.html'],
            'htm' => ['story.htm'],
            'upper case' => ['INDEX.HTML'],
        ];
    }

    /**
     * After the first file of a launch, each further file needs at most two database reads (bug46).
     */
    public function test_find_file_reads_with_cached_target(): void {
        ['cm' => $cm, 'key' => $key] = $this->launched();
        $cmid = (int) $cm->id;
        $this->assertNotNull(launcher::find_file($cmid, $key, 'index.html'));

        $file = null;
        $reads = $this->reads(function () use ($cmid, $key, &$file): void {
            $file = launcher::find_file($cmid, $key, 'assets/style.css');
        });

        $this->assertSame('style.css', $file->get_filename());
        $this->assertLessThanOrEqual(2, $reads);
    }

    /**
     * A revoked or expired launch delivers nothing, also with a cached target (bug39 still applies).
     */
    public function test_revoked_launch_despite_cache(): void {
        global $DB;
        ['cm' => $cm, 'key' => $key, 'student' => $student] = $this->launched();
        $cmid = (int) $cm->id;
        $this->assertNotNull(launcher::find_file($cmid, $key, 'index.html'));

        \core\event\user_loggedout::create(['userid' => $student->id, 'objectid' => $student->id])->trigger();
        $this->assertNull(launcher::find_file($cmid, $key, 'index.html'), 'revoked');

        $key = launcher::start($cm, (int) $student->id)->key;
        $this->assertNotNull(launcher::find_file($cmid, $key, 'index.html'));
        $DB->set_field(credential_manager::TABLE, 'expires', time() - 1, ['keyid' => $key]);
        $this->assertNull(launcher::find_file($cmid, $key, 'index.html'), 'expired');
    }

    /**
     * A cached target never serves another course module than the credential's.
     */
    public function test_cached_target_bound_to_course_module(): void {
        ['cm' => $cm, 'key' => $key, 'item' => $item] = $this->launched();
        $this->assertNotNull(launcher::find_file((int) $cm->id, $key, 'index.html'));
        $other = $this->generator->place($item, get_course($cm->course));

        $this->assertNull(launcher::find_file((int) $other->cmid, $key, 'index.html'));
    }

    /**
     * A launch URL keeps its version: an older window still gets the files it started with after a
     * newer start of an updated version, so files the browser keeps under that URL stay consistent (bug46).
     */
    public function test_launch_url_keeps_its_version(): void {
        // Placements get the version from an observer that runs after the commit (bug164).
        $this->preventResetByRollback();
        ['cm' => $cm, 'key' => $first, 'item' => $item, 'placement' => $placement, 'student' => $student] = $this->launched();
        $cmid = (int) $cm->id;
        $oldversionid = (int) $placement->appliedversionid;
        $this->assertNotNull(launcher::find_file($cmid, $first, 'index.html'));

        $version = $this->generator->publish_xapi_version((int) $item->id, ['assets/style.css' => 'body { color: red; }']);
        $this->expectOutputRegex('/updated to version 2/');
        $this->runAdhocTasks(\local_nextpool\task\distribute_version::class);
        $this->runAdhocTasks();
        $second = launcher::start(get_fast_modinfo($cm->course)->get_cm($cmid), (int) $student->id)->key;

        $this->assertSame($oldversionid, (int) launcher::find_file($cmid, $first, 'assets/style.css')->get_itemid());
        $new = launcher::find_file($cmid, $second, 'assets/style.css');
        $this->assertSame((int) $version->id, (int) $new->get_itemid());
        $this->assertSame('body { color: red; }', $new->get_content());
    }

    /**
     * A cached target that no longer leads to the files is resolved again instead of failing.
     */
    public function test_stale_cached_target_is_resolved_again(): void {
        ['cm' => $cm, 'key' => $key, 'placement' => $placement] = $this->launched();
        $cmid = (int) $cm->id;
        $this->assertNotNull(launcher::find_file($cmid, $key, 'index.html'));
        $cache = \cache::make('mod_nextpool', 'contenttarget');
        $cache->set($key, ['cmid' => $cmid, 'contextid' => \context_system::instance()->id, 'versionid' => -1]);

        $file = launcher::find_file($cmid, $key, 'index.html');

        $this->assertSame((int) $placement->appliedversionid, (int) $file->get_itemid());
        $this->assertSame((int) $placement->appliedversionid, (int) $cache->get($key)['versionid']);
    }

    /**
     * A cached target of a launched version that is gone leads to the bug92 message, not to another version.
     *
     * Primes the cache first, then removes the version as version_manager::delete_all_for_item() does
     * (record and unpacked files).
     */
    public function test_cached_target_of_gone_version(): void {
        // Placements get the version from an observer that runs after the commit (bug164).
        $this->preventResetByRollback();
        global $DB;
        ['cm' => $cm, 'key' => $key, 'item' => $item, 'placement' => $placement] = $this->launched();
        $cmid = (int) $cm->id;
        $first = (int) $placement->appliedversionid;
        $this->assertNotNull(launcher::find_file($cmid, $key, 'index.html'));
        $this->generator->publish_xapi_version((int) $item->id, ['assets/style.css' => 'body { color: red; }']);
        $this->expectOutputRegex('/updated to version 2/');
        $this->runAdhocTasks(\local_nextpool\task\distribute_version::class);
        $this->runAdhocTasks();
        $contextid = (int) $DB->get_field('local_nextpool_item', 'contextid', ['id' => $item->id]);
        get_file_storage()->delete_area_files($contextid, 'local_nextpool', 'xapipackage', $first);
        $DB->delete_records('local_nextpool_version', ['id' => $first]);

        try {
            launcher::find_file($cmid, $key, 'assets/style.css');
            $this->fail('A cached launch of a deleted version must not deliver the current version.');
        } catch (\moodle_exception $e) {
            $this->assertSame('versiongone', $e->errorcode);
        }
    }
}
