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

use mod_nextpool\local\cmi5\course_structure;
use mod_nextpool\output\cmi5_units;

/**
 * Tests for the learning units on the activity page (task228, test268, test269; M09.AC19, M09.AC23).
 *
 * @package   mod_nextpool
 * @copyright 2026 eLeDia GmbH
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(cmi5_units::class)]
final class cmi5_units_test extends \advanced_testcase {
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
     * A course module to render for (the output only needs its id).
     *
     * @return \cm_info
     */
    private function cm(): \cm_info {
        $course = $this->getDataGenerator()->create_course();
        $page = $this->getDataGenerator()->create_module('page', ['course' => $course->id]);
        return get_fast_modinfo($course)->get_cm((int) $page->cmid);
    }

    /**
     * Template data for a structure.
     *
     * @param array $structure Course structure.
     * @param array $evaluation Units by hash.
     * @param string $block Block page.
     * @param int $page Page.
     * @return array
     */
    private function export(array $structure, array $evaluation = [], string $block = '', int $page = 0): array {
        global $PAGE;
        $units = new cmi5_units($this->cm(), $structure, $evaluation, 'embed', $block, $page);
        return $units->export_for_template($PAGE->get_renderer('core'));
    }

    /**
     * Small packages show the whole outline with state, server and window hint (test268, M09.AC19, q215).
     */
    public function test_outline(): void {
        set_config('cmi5externalhosts', 'https://content.example.org', 'mod_nextpool');
        $structure = course_structure::parse($this->generator->create_cmi5_manifest([
            ['id' => 'https://example.com/au/1', 'block' => 'https://example.com/block/a'],
            ['id' => 'https://example.com/au/2', 'launchMethod' => 'OwnWindow'],
            ['id' => 'https://example.com/au/3', 'url' => 'https://content.example.org/x.html'],
        ]), ['index.html' => true]);
        $first = course_structure::hash('https://example.com/au/1');
        $evaluation = [$first => (object) ['started' => true, 'satisfied' => true, 'score' => 80.0]];

        $data = $this->export($structure, $evaluation);

        $this->assertFalse($data['large']);
        $this->assertCount(3, $data['items']);
        $this->assertTrue($data['items'][0]['isblock']);
        $this->assertSame('Unit 1', $data['items'][0]['items'][0]['title']);
        $this->assertSame(get_string('cmi5unit_satisfied', 'mod_nextpool'), $data['items'][0]['items'][0]['state']);
        $this->assertStringContainsString('80', $data['items'][0]['items'][0]['score']);
        $this->assertTrue($data['items'][1]['window']);
        $this->assertSame(get_string('cmi5unit_notstarted', 'mod_nextpool'), $data['items'][1]['state']);
        $this->assertSame('content.example.org', $data['items'][2]['host']);
        $this->assertNull($data['items'][1]['host']);
        $this->assertSame(get_string('cmi5unit_start', 'mod_nextpool', 'Unit 2'), $data['items'][1]['startlabel']);
    }

    /**
     * Large packages show blocks as pages of at most 100 items, without loading everything (test269, M09.AC23).
     */
    public function test_large_package(): void {
        $units = [];
        for ($i = 1; $i <= 1200; $i++) {
            $units[] = [
                'id' => 'https://example.com/au/' . $i,
                'block' => 'https://example.com/block/' . ($i <= 1000 ? 'big' : 'small'),
            ];
        }
        $started = microtime(true);
        $structure = course_structure::parse($this->generator->create_cmi5_manifest($units), ['index.html' => true]);
        $this->assertLessThan(10, microtime(true) - $started, 'Parsing 1200 units takes too long');
        $this->assertCount(1200, $structure['units']);

        $top = $this->export($structure);
        $this->assertTrue($top['large']);
        $this->assertCount(2, $top['items']);
        $this->assertSame(1000, $top['items'][0]['count']);
        $this->assertNotNull($top['items'][0]['url']);
        $this->assertSame([], $top['items'][0]['items']);

        $big = course_structure::hash('https://example.com/block/big');
        $page = $this->export($structure, [], $big, 3);
        $this->assertSame('Block big', $page['block']['title']);
        $this->assertCount(cmi5_units::PAGE_SIZE, $page['items']);
        $this->assertSame('Unit 301', $page['items'][0]['title']);
        $this->assertNotNull($page['pages']);
        // An unknown block falls back to the top level.
        $this->assertCount(2, $this->export($structure, [], 'nope')['items']);
    }

    /**
     * The large package can be imported as a version (M09.AC23, FR-M09-29).
     */
    public function test_large_package_import(): void {
        $units = [];
        for ($i = 1; $i <= 1200; $i++) {
            $units[] = ['id' => 'https://example.com/au/' . $i, 'block' => 'https://example.com/block/' . intdiv($i, 100)];
        }
        $package = $this->generator->create_cmi5_package($this->generator->create_cmi5_manifest($units));
        $item = $this->generator->create_cmi5_item([], $package);
        $version = \local_nextpool\local\version_manager::get((int) $item->currentversionid);

        $manifest = \mod_nextpool\local\package::extract($item, $version);

        $this->assertCount(1200, $manifest['structure']['units']);
        $this->assertCount(13, $manifest['structure']['blocks']);
    }
}
