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

use local_eledia_lrs\api;
use mod_nextpool\local\cmi5\course_structure;
use mod_nextpool\local\cmi5\launcher as cmi5_launcher;
use mod_nextpool\local\cmi5\return_page;
use mod_nextpool\local\launcher;

/**
 * Tests for launching cmi5 units (task226, test259–test263).
 *
 * @package   mod_nextpool
 * @copyright 2026 eLeDia GmbH
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(cmi5_launcher::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(return_page::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(launcher::class)]
final class cmi5_launcher_test extends \advanced_testcase {
    /** @var \mod_nextpool_generator */
    private \mod_nextpool_generator $generator;

    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->generator = $this->getDataGenerator()->get_plugin_generator('mod_nextpool');
    }

    /**
     * A course with a placed cmi5 package and an enrolled student.
     *
     * @param string|null $manifest cmi5.xml; null for the single-unit fixture.
     * @return array course, item, cm (cm_info), student
     */
    private function placed(?string $manifest = null): array {
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course(['enablecompletion' => 1]);
        $item = $this->generator->create_cmi5_item(['title' => 'Fire safety'], $this->generator->create_cmi5_package($manifest));
        $placement = $this->generator->place($item, $course);
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $cm = get_fast_modinfo($course)->get_cm((int) $placement->cmid);
        return ['course' => $course, 'item' => $item, 'cm' => $cm, 'student' => $student];
    }

    /**
     * Session key in a launch URL.
     *
     * @param \moodle_url $url Launch URL.
     * @return string
     */
    private function key(\moodle_url $url): string {
        preg_match('~/content\.php/\d+/(s[0-9a-f]{32})/~', $url->out(false), $m);
        return $m[1] ?? '';
    }

    /**
     * The launch URL carries the cmi5 parameters but no credential; launched is recorded first (test259, M09.AC03).
     */
    public function test_start(): void {
        ['cm' => $cm, 'student' => $student] = $this->placed();
        $this->assertTrue(launcher::is_cmi5($cm));

        $launch = cmi5_launcher::start($cm, (int) $student->id, '');

        $url = $launch->url;
        $this->assertNull($url->get_param('auth'));
        $this->assertSame(api::get_endpoint(), $url->get_param('endpoint'));
        $this->assertStringStartsWith(api::get_fetch_url(''), $url->get_param('fetch'));
        $hash = course_structure::hash('https://example.com/cmi5/au/1');
        $this->assertSame(cmi5_launcher::object_iri((int) $cm->id, 'au', $hash), $url->get_param('activityId'));
        $this->assertSame((string) $student->id, json_decode($url->get_param('actor'), true)['account']['name']);
        $path = strtok($url->out(false), '?');
        $this->assertMatchesRegularExpression('~/content\.php/' . $cm->id . '/s[0-9a-f]{32}/index\.html$~', $path);
        $this->assertFalse($launch->window);

        $session = api::get_cmi5_session($launch->session);
        $this->assertSame('open', $session->state);
        $this->assertSame('Normal', $session->launchmode);
        $this->assertSame('CompletedAndPassed', $session->moveon);
        $this->assertSame(cmi5_launcher::content_key($launch->session), $this->key($url));
        $attempts = api::get_launch_attempts((int) $student->id, (int) $cm->id);
        $this->assertCount(1, $attempts);
    }

    /**
     * content.php delivers the unit's files for an open session only (p220-k).
     */
    public function test_content_delivery(): void {
        ['cm' => $cm, 'student' => $student] = $this->placed();
        $launch = cmi5_launcher::start($cm, (int) $student->id, '');
        $key = $this->key($launch->url);

        $file = launcher::find_file((int) $cm->id, $key, 'index.html');
        $this->assertNotNull($file);
        $this->assertSame('index.html', $file->get_filename());
        $this->assertNull(launcher::find_file((int) $cm->id + 1, $key, 'index.html'));

        // A new launch abandons the session; its key delivers nothing any more (test260, M09.AC07).
        $second = cmi5_launcher::start($cm, (int) $student->id, '');
        $this->assertSame('abandoned', api::get_cmi5_session($launch->session)->state);
        \cache::make('mod_nextpool', 'contenttarget')->purge();
        $this->assertNull(launcher::find_file((int) $cm->id, $key, 'index.html'));
        $this->assertNotNull(launcher::find_file((int) $cm->id, $this->key($second->url), 'index.html'));
        $this->assertNull(cmi5_launcher::session_from_key('0123456789abcdef0123456789abcdef'));
        $this->assertSame($launch->session, cmi5_launcher::session_from_key(cmi5_launcher::content_key($launch->session)));
    }

    /**
     * Launching another unit abandons the open session of the first (test260, M09.AC20).
     */
    public function test_second_unit_abandons_first(): void {
        $manifest = $this->generator->create_cmi5_manifest([
            ['id' => 'https://example.com/au/1'],
            ['id' => 'https://example.com/au/2', 'launchMethod' => 'OwnWindow'],
        ]);
        ['cm' => $cm, 'student' => $student] = $this->placed($manifest);

        $first = cmi5_launcher::start($cm, (int) $student->id, course_structure::hash('https://example.com/au/1'));
        $second = cmi5_launcher::start($cm, (int) $student->id, course_structure::hash('https://example.com/au/2'));

        $this->assertSame('abandoned', api::get_cmi5_session($first->session)->state);
        $this->assertSame('open', api::get_cmi5_session($second->session)->state);
        $this->assertTrue($second->window);
        $this->assertSame('Unit 2', $second->title);
        // Without a unit, a package with several units cannot be launched.
        $this->expectExceptionMessage(get_string('cmi5unitmissing', 'mod_nextpool'));
        cmi5_launcher::start($cm, (int) $student->id, '');
    }

    /**
     * People without the attempt capability launch in Browse mode (q203).
     */
    public function test_launch_mode(): void {
        ['course' => $course, 'cm' => $cm] = $this->placed();
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'teacher');

        $launch = cmi5_launcher::start($cm, (int) $teacher->id, '');

        $this->assertSame('Browse', api::get_cmi5_session($launch->session)->launchmode);
    }

    /**
     * External units start from their own address with the cmi5 parameters (test261, M09.AC17).
     */
    public function test_external_unit(): void {
        set_config('cmi5externalhosts', 'https://content.example.org', 'mod_nextpool');
        $manifest = $this->generator->create_cmi5_manifest([
            ['id' => 'https://example.com/au/x', 'url' => 'https://content.example.org/start.html?lang=de'],
        ]);
        ['cm' => $cm, 'student' => $student] = $this->placed($manifest);

        $launch = cmi5_launcher::start($cm, (int) $student->id, '');

        $this->assertStringStartsWith('https://content.example.org/start.html?', $launch->url->out(false));
        $this->assertSame('de', $launch->url->get_param('lang'));
        $this->assertNotNull($launch->url->get_param('fetch'));
    }

    /**
     * An address taken off the list blocks the launch; learners see that it is unavailable (test262, M09.AC18, q216).
     */
    public function test_external_unit_blocked(): void {
        set_config('cmi5externalhosts', 'https://content.example.org', 'mod_nextpool');
        $manifest = $this->generator->create_cmi5_manifest([
            ['id' => 'https://example.com/au/x', 'url' => 'https://content.example.org/start.html'],
        ]);
        ['cm' => $cm, 'student' => $student] = $this->placed($manifest);
        set_config('cmi5externalhosts', '', 'mod_nextpool');

        try {
            cmi5_launcher::start($cm, (int) $student->id, '');
            $this->fail('Expected cmi5externalblocked');
        } catch (\moodle_exception $e) {
            $this->assertSame('cmi5externalblocked', $e->errorcode);
            $context = \context_module::instance((int) $cm->id);
            $this->setUser($student);
            $this->assertSame(get_string('cmi5unitunavailable', 'mod_nextpool'), launcher::get_error_message($e, $context));
            $this->setAdminUser();
            $this->assertStringContainsString('content.example.org', launcher::get_error_message($e, $context));
        }
        $this->assertSame([], api::get_cmi5_sessions((int) $student->id, (int) $cm->id));
    }

    /**
     * The return page asks the player to go back, or offers a link in its own window (test263, q208).
     */
    public function test_return_page(): void {
        $html = return_page::html(42, 'abc');

        $this->assertStringContainsString("postMessage({type: 'nextpool-back'}", $html);
        $this->assertStringContainsString('nonce="abc"', $html);
        $this->assertStringContainsString('/mod/nextpool/view.php?id=42', $html);
        $this->assertStringContainsString(get_string('cmi5returnclose', 'mod_nextpool'), $html);
    }

    /**
     * TinCan activities are no cmi5 launches (FR-M09-21).
     */
    public function test_tincan_is_not_cmi5(): void {
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $placement = $this->generator->place($this->generator->create_xapi_item(), $course);
        $cm = get_fast_modinfo($course)->get_cm((int) $placement->cmid);

        $this->assertFalse(launcher::is_cmi5($cm));
    }
}
