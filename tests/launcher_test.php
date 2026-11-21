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
use local_eledia_lrs\local\statement_store;
use local_nextpool\local\placement_manager;
use mod_nextpool\local\launcher;

/**
 * Tests for launching the content and delivering package files (task47, M01.AC02, M01.AC04, M01.AC05).
 *
 * @package   mod_nextpool
 * @copyright 2026 eLeDia GmbH
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(launcher::class)]
final class launcher_test extends \advanced_testcase {
    /** @var \mod_nextpool_generator */
    private \mod_nextpool_generator $generator;

    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->generator = $this->getDataGenerator()->get_plugin_generator('mod_nextpool');
    }

    /**
     * A course with a placed fixture package and an enrolled student.
     *
     * @return array course, item, placement, cm (cm_info), student
     */
    private function placed(): array {
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course(['enablecompletion' => 1]);
        $item = $this->generator->create_xapi_item(['title' => 'Fire safety basics']);
        $placement = $this->generator->place($item, $course);
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $cm = get_fast_modinfo($course)->get_cm((int) $placement->cmid);
        return ['course' => $course, 'item' => $item, 'placement' => $placement, 'cm' => $cm, 'student' => $student];
    }

    /**
     * Key of the launch credential in a launch URL.
     *
     * @param \moodle_url $url Launch URL.
     * @return string
     */
    private function key(\moodle_url $url): string {
        [$key] = explode(':', base64_decode(substr((string) $url->get_param('auth'), 6)), 2);
        return $key;
    }

    /**
     * The launch URL follows the TinCan launch with the package's activity id.
     */
    public function test_start_builds_tincan_launch_url(): void {
        ['cm' => $cm, 'student' => $student] = $this->placed();
        $launch = launcher::start($cm, (int) $student->id);

        $url = $launch->url;
        $key = $this->key($url);
        $this->assertSame('Fire safety basics', $launch->title);
        $this->assertFalse($launch->restarted);
        $path = '/mod/nextpool/content.php/' . $cm->id . '/' . $key . '/index.html';
        $this->assertStringEndsWith($path, strtok($url->out(false), '?'));
        $this->assertSame(\local_eledia_lrs\api::get_endpoint(), $url->get_param('endpoint'));
        $this->assertSame('https://example.com/xapi/nextpool-fixture', $url->get_param('activity_id'));
        $this->assertSame((string) $student->id, json_decode($url->get_param('actor'), true)['account']['name']);
        $this->assertMatchesRegularExpression('/^[0-9a-f-]{36}$/', $url->get_param('registration'));

        $credential = \local_eledia_lrs\api::get_launch($key);
        $this->assertSame((int) $student->id, (int) $credential->userid);
        $this->assertSame((int) $cm->id, (int) $credential->cmid);
        $this->assertSame($key, $launch->key);
    }

    /**
     * Each start is logged as content_launched with the started version (bug50).
     */
    public function test_start_triggers_event(): void {
        ['cm' => $cm, 'student' => $student] = $this->placed();
        $this->setUser($student);
        $sink = $this->redirectEvents();
        launcher::start($cm, (int) $student->id);
        $events = array_values(array_filter(
            $sink->get_events(),
            static fn($event) => $event instanceof \mod_nextpool\event\content_launched
        ));
        $sink->close();

        $this->assertCount(1, $events);
        $this->assertSame(\context_module::instance((int) $cm->id)->id, (int) $events[0]->contextid);
        $this->assertSame((int) $cm->instance, (int) $events[0]->objectid);
        $this->assertSame((int) $student->id, (int) $events[0]->userid);
        $this->assertSame(['versionnr' => 1, 'restarted' => false, 'display' => 'embed'], $events[0]->other);
        $this->assertEquals(new \moodle_url('/mod/nextpool/view.php', ['id' => $cm->id]), $events[0]->get_url());
    }

    /**
     * The start event logs the display mode of the activity, so that one event per start covers task19.
     */
    public function test_start_event_logs_display_mode(): void {
        global $DB;
        ['cm' => $cm, 'student' => $student] = $this->placed();
        $DB->set_field('nextpool', 'display', 'window', ['id' => $cm->instance]);
        $this->setUser($student);
        $sink = $this->redirectEvents();
        launcher::start($cm, (int) $student->id);
        launcher::start($cm, (int) $student->id);
        $events = array_values(array_filter(
            $sink->get_events(),
            static fn($event) => $event instanceof \mod_nextpool\event\content_launched
        ));
        $sink->close();

        $this->assertCount(2, $events, 'One event per start, none per package file.');
        $this->assertSame('window', $events[0]->other['display']);
        $this->assertStringContainsString("display mode 'window'", $events[0]->get_description());
    }

    /**
     * A start event without display mode is rejected (task19).
     */
    public function test_start_event_requires_display_mode(): void {
        ['cm' => $cm] = $this->placed();
        $this->expectException(\coding_exception::class);
        \mod_nextpool\event\content_launched::create([
            'context' => \context_module::instance((int) $cm->id),
            'objectid' => (int) $cm->instance,
            'other' => ['versionnr' => 1, 'restarted' => false],
        ]);
    }

    /**
     * Statements sent with the launch credential belong to the learner and the activity (M01.AC02).
     */
    public function test_launch_statements_are_assigned_to_the_activity(): void {
        global $DB;
        ['cm' => $cm, 'student' => $student, 'course' => $course] = $this->placed();
        $url = launcher::start($cm, (int) $student->id)->url;

        $id = $this->generator->send_launch_statement($url, 'completed', ['completion' => true]);

        $row = $DB->get_record(statement_store::TABLE, ['statementid' => $id], '*', MUST_EXIST);
        $this->assertSame((int) $cm->id, (int) $row->cmid);
        $this->assertSame((int) $course->id, (int) $row->courseid);
        $this->assertSame((int) $student->id, (int) $row->userid);
        $this->assertSame(statement_store::ORIGIN_LAUNCH, $row->origin);
    }

    /**
     * Each start gets a new credential; an expired one no longer delivers, a new start does (M01.AC04).
     */
    public function test_expired_credential_and_new_start(): void {
        global $DB;
        ['cm' => $cm, 'student' => $student] = $this->placed();
        $first = $this->key(launcher::start($cm, (int) $student->id)->url);
        $DB->set_field(credential_manager::TABLE, 'expires', time() - 1, ['keyid' => $first]);

        $this->assertNull(launcher::find_file((int) $cm->id, $first, 'index.html'));
        $second = $this->key(launcher::start($cm, (int) $student->id)->url);
        $this->assertNotSame($first, $second);
        $this->assertNotNull(launcher::find_file((int) $cm->id, $second, 'index.html'));
    }

    /**
     * Files are delivered only for an active credential of this course module and safe paths (M01.AC05).
     */
    public function test_find_file_rejections(): void {
        ['cm' => $cm, 'student' => $student, 'course' => $course, 'item' => $item] = $this->placed();
        $key = $this->key(launcher::start($cm, (int) $student->id)->url);
        $other = $this->generator->place($item, $course);

        $this->assertSame('index.html', launcher::find_file((int) $cm->id, $key, 'index.html')->get_filename());
        $this->assertNotNull(launcher::find_file((int) $cm->id, $key, 'assets/style.css'));
        $this->assertNull(launcher::find_file((int) $other->cmid, $key, 'index.html'), 'other course module');
        $this->assertNull(launcher::find_file((int) $cm->id, str_repeat('0', 32), 'index.html'), 'unknown key');
        $this->assertNull(launcher::find_file((int) $cm->id, $key, '../index.html'), 'parent path');
        $this->assertNull(launcher::find_file((int) $cm->id, $key, 'tincan.xml/../index.html'), 'dot segment');
        $this->assertNull(launcher::find_file((int) $cm->id, $key, 'missing.html'), 'file outside the package');

        \core\event\user_loggedout::create(['userid' => $student->id, 'objectid' => $student->id])->trigger();
        $this->assertNull(launcher::find_file((int) $cm->id, $key, 'index.html'), 'revoked on logout');
    }

    /**
     * The launch file keeps its query and fragment, e.g. the start route of a single-page package (bug47).
     */
    public function test_build_url_keeps_fragment(): void {
        $launch = [
            'auth' => 'Basic ' . base64_encode('abc:secret'),
            'endpoint' => 'https://example.com/lrs/',
            'actor' => ['objectType' => 'Agent', 'account' => ['homePage' => 'https://example.com', 'name' => '2']],
            'registration' => \core\uuid::generate(),
        ];
        $manifest = ['activityid' => 'https://example.com/xapi/a', 'launch' => 'app/index.html?lang=de#/start'];

        $url = launcher::build_url(7, $launch, $manifest);

        $this->assertSame('de', $url->get_param('lang'));
        $this->assertStringEndsWith('#/start', $url->out(false));
        $this->assertStringContainsString('/content.php/7/abc/app/index.html?', $url->out(false));
    }

    /**
     * During a session the files come from the launched version, also after an update (bug45).
     */
    public function test_find_file_serves_launched_version_after_update(): void {
        // Placements get the version from an observer that runs after the commit (bug164).
        $this->preventResetByRollback();
        ['cm' => $cm, 'student' => $student, 'item' => $item, 'placement' => $placement] = $this->placed();
        $key = $this->key(launcher::start($cm, (int) $student->id)->url);
        $first = (int) $placement->appliedversionid;

        $version = $this->generator->publish_xapi_version((int) $item->id, ['assets/style.css' => 'body { color: red; }']);
        $this->expectOutputRegex('/updated to version 2/');
        $this->runAdhocTasks(\local_nextpool\task\distribute_version::class);
        $this->runAdhocTasks();
        $this->assertSame((int) $version->id, (int) placement_manager::get((int) $placement->id)->appliedversionid);

        $file = launcher::find_file((int) $cm->id, $key, 'assets/style.css');
        $this->assertSame($first, (int) $file->get_itemid());
        $this->assertNotSame('body { color: red; }', $file->get_content());
    }

    /**
     * A first tab keeps its version when a second tab launches the updated one (bug146).
     *
     * Before, the version came from the registration, which the second launch changed: once the cached
     * target of the first launch expired, the first tab got files of the new version and statements of
     * the first tab were filed under the new version.
     */
    public function test_two_tabs_keep_their_versions(): void {
        // Placements get the version from an observer that runs after the commit (bug164).
        $this->preventResetByRollback();
        global $DB;
        ['cm' => $cm, 'student' => $student, 'item' => $item, 'placement' => $placement] = $this->placed();
        $firsturl = launcher::start($cm, (int) $student->id)->url;
        $firstkey = $this->key($firsturl);
        $first = (int) $placement->appliedversionid;
        $version = $this->generator->publish_xapi_version((int) $item->id, ['assets/style.css' => 'body { color: red; }']);
        $this->expectOutputRegex('/updated to version 2/');
        $this->runAdhocTasks(\local_nextpool\task\distribute_version::class);
        $this->runAdhocTasks();
        $secondkey = $this->key(launcher::start($cm, (int) $student->id)->url);
        \cache::make('mod_nextpool', 'contenttarget')->purge();

        $this->assertSame($first, (int) launcher::find_file((int) $cm->id, $firstkey, 'assets/style.css')->get_itemid());
        $second = launcher::find_file((int) $cm->id, $secondkey, 'assets/style.css');
        $this->assertSame((int) $version->id, (int) $second->get_itemid());
        $this->assertSame('body { color: red; }', $second->get_content());

        $id = $this->generator->send_launch_statement($firsturl, 'experienced');
        $versionnr = (int) $DB->get_field('local_nextpool_version', 'versionnr', ['id' => $first]);
        $this->assertSame($versionnr, (int) $DB->get_field(statement_store::TABLE, 'versionnr', ['statementid' => $id]));

        // Credentials from before the LRS kept the version use the version of the registration.
        $DB->set_field(credential_manager::TABLE, 'versionnr', null, ['keyid' => $firstkey]);
        \cache::make('mod_nextpool', 'contenttarget')->purge();
        $fallback = launcher::find_file((int) $cm->id, $firstkey, 'assets/style.css');
        $this->assertSame((int) $version->id, (int) $fallback->get_itemid());
    }

    /**
     * A launched version that is gone is not replaced by another one: a clear message instead (bug92).
     */
    public function test_find_file_launched_version_gone(): void {
        // Placements get the version from an observer that runs after the commit (bug164).
        $this->preventResetByRollback();
        global $DB;
        ['cm' => $cm, 'student' => $student, 'item' => $item, 'placement' => $placement] = $this->placed();
        $key = $this->key(launcher::start($cm, (int) $student->id)->url);
        $first = (int) $placement->appliedversionid;
        $this->generator->publish_xapi_version((int) $item->id, ['assets/style.css' => 'body { color: red; }']);
        $this->expectOutputRegex('/updated to version 2/');
        $this->runAdhocTasks(\local_nextpool\task\distribute_version::class);
        $this->runAdhocTasks();
        $DB->delete_records('local_nextpool_version', ['id' => $first]);

        try {
            launcher::find_file((int) $cm->id, $key, 'assets/style.css');
            $this->fail('The current version must not be delivered for a launch of a deleted version.');
        } catch (\moodle_exception $e) {
            $this->assertSame('versiongone', $e->errorcode);
        }

        $html = launcher::get_version_gone_page((int) $cm->id);
        $this->assertStringContainsString(get_string('versiongone', 'mod_nextpool'), $html);
        $this->assertStringContainsString('mod/nextpool/view.php?id=' . $cm->id, $html);
        $this->assertStringNotContainsString('target="_top"', $html);
        $this->assertStringContainsString('window.parent.postMessage', $html);

        // A new start launches the current version again.
        $key = $this->key(launcher::start($cm, (int) $student->id)->url);
        $this->assertNotNull(launcher::find_file((int) $cm->id, $key, 'assets/style.css'));
    }

    /**
     * The cause of missing content is named for the info page (U-21).
     */
    public function test_get_unavailable_reason(): void {
        global $DB;
        ['cm' => $cm, 'placement' => $placement, 'item' => $item] = $this->placed();
        $this->assertNull(launcher::get_unavailable_reason((int) $cm->id));

        $DB->set_field(placement_manager::TABLE, 'appliedversionid', 0, ['id' => $placement->id]);
        $this->assertSame('versionmissing', launcher::get_unavailable_reason((int) $cm->id));
        $DB->delete_records('local_nextpool_item', ['id' => $item->id]);
        $this->assertSame('itemmissing', launcher::get_unavailable_reason((int) $cm->id));
        $DB->delete_records(placement_manager::TABLE, ['id' => $placement->id]);
        $this->assertSame('noplacement', launcher::get_unavailable_reason((int) $cm->id));
    }

    /**
     * Why a start failed is shown to teachers, not to learners (bug63, Q-21).
     */
    public function test_error_message_reason_for_teachers(): void {
        ['cm' => $cm, 'student' => $student, 'course' => $course] = $this->placed();
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $context = \context_module::instance((int) $cm->id);
        $e = new \moodle_exception('error_package_notincan', 'mod_nextpool');
        $reason = get_string('error_package_notincan', 'mod_nextpool');

        $this->setUser($student);
        $this->assertSame(get_string('error_launch', 'mod_nextpool'), launcher::get_error_message($e, $context));
        $this->setUser($teacher);
        $this->assertStringContainsString($reason, launcher::get_error_message($e, $context));
        $this->assertSame(
            get_string('contentunavailable', 'mod_nextpool'),
            launcher::get_error_message(new \moodle_exception('contentunavailable', 'mod_nextpool'), $context)
        );
    }

    /**
     * An activity without placement (e.g. restored on another site) cannot be started.
     */
    public function test_start_without_placement(): void {
        ['cm' => $cm, 'student' => $student, 'placement' => $placement] = $this->placed();
        placement_manager::delete_for_cm((int) $placement->cmid);

        $this->assertNull(launcher::get_target((int) $cm->id));
        $this->expectExceptionMessage(get_string('contentunavailable', 'mod_nextpool'));
        launcher::start($cm, (int) $student->id);
    }

    /**
     * Package files run sandboxed, without MIME sniffing and without referrer.
     */
    public function test_headers(): void {
        $headers = launcher::get_headers();
        $this->assertSame(
            "sandbox allow-scripts allow-forms allow-popups allow-modals; frame-ancestors 'self'",
            $headers['Content-Security-Policy']
        );
        $this->assertSame('nosniff', $headers['X-Content-Type-Options']);
        $this->assertSame('no-referrer', $headers['Referrer-Policy']);
    }

    /**
     * Only HTML pages of a package get the compatibility script (bug99).
     */
    public function test_is_html_page(): void {
        $this->assertTrue(launcher::is_html_page('index.html'));
        $this->assertTrue(launcher::is_html_page('story.HTM'));
        $this->assertFalse(launcher::is_html_page('lib/main.bundle.js'));
        $this->assertFalse(launcher::is_html_page('tincan.xml'));
        $this->assertFalse(launcher::is_html_page('page.html.txt'));
    }

    /**
     * The compatibility script comes before every script of the page and keeps doctype and BOM in front (bug99).
     *
     * @param string $html Page.
     * @param string $before Text that stays in front of the script.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('compat_script_provider')]
    public function test_add_compat_script(string $html, string $before): void {
        $script = launcher::get_compat_script();
        $result = launcher::add_compat_script($html);

        $this->assertSame($before . $script . substr($html, strlen($before)), $result);
        $this->assertSame(1, substr_count($result, 'mod_nextpool sandbox compatibility'));
    }

    /**
     * Pages for test_add_compat_script().
     *
     * @return array
     */
    public static function compat_script_provider(): array {
        return [
            'head' => ['<!DOCTYPE html><html lang="de"><head><script src="a.js"></script></head></html>',
                '<!DOCTYPE html><html lang="de"><head>'],
            'head with attributes, upper case' => ['<HTML><HEAD id="h"><SCRIPT></SCRIPT></HEAD></HTML>', '<HTML><HEAD id="h">'],
            'header is not head' => ['<html><body><header>x</header><script></script></body></html>', '<html>'],
            'no html element' => ["\xEF\xBB\xBF<!doctype html>\n<script></script>", "\xEF\xBB\xBF<!doctype html>"],
            'fragment' => ['<p>Hello</p>', ''],
        ];
    }

    /**
     * The script only replaces what throws, keeps everything in the page and loads nothing (bug99).
     */
    public function test_compat_script_is_self_contained(): void {
        $script = launcher::get_compat_script();

        $this->assertStringStartsWith('<script>', $script);
        $this->assertStringEndsWith('</script>', $script);
        $this->assertStringNotContainsString('src=', $script);
        foreach (['fetch(', 'XMLHttpRequest', 'postMessage', 'parent.', 'top.'] as $forbidden) {
            $this->assertStringNotContainsString($forbidden, $script);
        }
        foreach (['serviceWorker', 'cookie', 'localStorage', 'sessionStorage'] as $property) {
            $this->assertStringContainsString($property, $script);
        }
    }
}
