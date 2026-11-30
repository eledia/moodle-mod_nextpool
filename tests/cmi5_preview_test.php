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
use local_nextpool\local\version_manager;
use mod_nextpool\local\cmi5\course_structure;
use mod_nextpool\local\preview\delivery;
use mod_nextpool\local\preview\receiver;

/**
 * Tests for the catalogue preview of cmi5 packages (task230, test273, FR-M09-20).
 *
 * @package   mod_nextpool
 * @copyright 2026 eLeDia GmbH
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(delivery::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(receiver::class)]
final class cmi5_preview_test extends \advanced_testcase {
    /** @var \mod_nextpool_generator */
    private \mod_nextpool_generator $generator;

    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->generator = $this->getDataGenerator()->get_plugin_generator('mod_nextpool');
    }

    /**
     * Preview of a single unit: Browse launch against the stateless receiver; nothing is stored (test273).
     */
    public function test_single_unit_preview(): void {
        global $DB;
        $course = $this->getDataGenerator()->create_course();
        $item = $this->generator->create_cmi5_item();
        $version = version_manager::get((int) $item->currentversionid);
        $statements = $DB->count_records('local_eledia_lrs_statement');

        $url = delivery::launch($item, $version, (int) $course->id);

        $this->assertStringContainsString('/mod/nextpool/preview_content.php/', $url->out(false));
        $this->assertNull($url->get_param('auth'));
        $this->assertStringEndsWith('/fetch', $url->get_param('fetch'));
        $token = explode('/', explode('/preview_content.php/', $url->out(false))[1])[0];
        $this->assertNotNull(delivery::find_file($token, 'index.html'));

        // Fetch, launch data, preferences, statements: answered, nothing stored.
        [$status, $body] = receiver::dispatch('POST', 'fetch', [], '', '');
        $this->assertSame(200, $status);
        $this->assertArrayHasKey('auth-token', json_decode($body, true));
        [$status, $body] = receiver::dispatch(
            'GET',
            'activities/state',
            ['stateId' => 'LMS.LaunchData', 'activityId' => $url->get_param('activityId')],
            '',
            '1.0.3',
            fn(string $activityid) => delivery::cmi5_launch_data($item, $version, $activityid)
        );
        $this->assertSame(200, $status);
        $data = json_decode($body, true);
        $this->assertSame('Browse', $data['launchMode']);
        $this->assertSame('CompletedAndPassed', $data['moveOn']);
        $this->assertEquals(0.8, $data['masteryScore']);
        $this->assertSame('https://example.com/cmi5/au/1', $data['contextTemplate']['contextActivities']['grouping'][0]['id']);
        [$status] = receiver::dispatch('GET', 'agents/profile', ['profileId' => 'cmi5LearnerPreferences'], '', '1.0.3');
        $this->assertSame(200, $status);
        [$status] = receiver::dispatch('POST', 'statements', [], '{"id":"' . \core\uuid::generate() . '"}', '1.0.3');
        $this->assertSame(200, $status);
        $this->assertSame($statements, $DB->count_records('local_eledia_lrs_statement'));
        $this->assertSame(0, $DB->count_records('local_eledia_lrs_session'));
    }

    /**
     * A package with several units previews as one chapter per unit.
     */
    public function test_chapters(): void {
        $course = $this->getDataGenerator()->create_course();
        $manifest = $this->generator->create_cmi5_manifest([
            ['id' => 'https://example.com/au/1'],
            ['id' => 'https://example.com/au/2'],
        ]);
        $item = $this->generator->create_cmi5_item([], $this->generator->create_cmi5_package($manifest));
        $version = version_manager::get((int) $item->currentversionid);

        $result = item_types::get_handler('xapi')->get_preview($item, $version, (int) $course->id);

        $this->assertSame('chapters', $result->kind);
        $this->assertCount(2, $result->chapters);
        $this->assertSame('Unit 2', $result->chapters[1]['title']);
        $this->assertTrue($result->chapters[1]['frame']);
        $this->assertStringContainsString(
            'au=' . course_structure::hash('https://example.com/au/2'),
            urldecode($result->chapters[1]['url'])
        );
    }
}
