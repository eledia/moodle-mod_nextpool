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
use local_nextpool\local\item_types;

/**
 * Tests for cmi5 packages in the direct upload and the catalogue (task231, test274, test275; q212, q217).
 *
 * @package   mod_nextpool
 * @copyright 2026 eLeDia GmbH
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_nextpool\content_type\xapi::class)]
final class cmi5_upload_test extends \advanced_testcase {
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
     * Write bytes to a temporary file.
     *
     * @param string $content Bytes.
     * @param string $name File name.
     * @return string Path.
     */
    private function file(string $content, string $name): string {
        $path = make_request_directory() . '/' . $name;
        file_put_contents($path, $content);
        return $path;
    }

    /**
     * A cmi5 ZIP is detected as an xAPI package and shown as "(cmi5)" (test274, M09.AC01, q212).
     */
    public function test_detect_cmi5_zip(): void {
        $course = $this->getDataGenerator()->create_course();
        $path = $this->file($this->generator->create_cmi5_package(), 'fire.zip');

        $detection = direct_upload::detect($path, 'fire.zip', (int) $course->id, (int) get_admin()->id);

        $this->assertSame('xapi', $detection->get_type());
        $this->assertSame('(cmi5)', $detection->candidates['xapi']['standard']);
        $this->assertSame('Nextpool cmi5 fixture', $detection->candidates['xapi']['title']);
    }

    /**
     * A course structure file alone is detected as an xAPI package; any other XML file is a file (test275, q217).
     */
    public function test_detect_xml(): void {
        set_config('cmi5externalhosts', 'https://content.example.org', 'mod_nextpool');
        $course = $this->getDataGenerator()->create_course();
        $xml = $this->generator->create_cmi5_manifest([
            ['id' => 'https://example.com/au/x', 'url' => 'https://content.example.org/a.html'],
        ]);

        $structure = direct_upload::detect($this->file($xml, 'cmi5.xml'), 'cmi5.xml', (int) $course->id, (int) get_admin()->id);
        $other = direct_upload::detect(
            $this->file('<?xml version="1.0"?><note/>', 'note.xml'),
            'note.xml',
            (int) $course->id,
            (int) get_admin()->id
        );

        $this->assertSame('xapi', $structure->get_type());
        $this->assertSame('file', $other->get_type());
        $this->assertContains('xml', item_types::get_handler('xapi')->get_file_extensions());
    }

    /**
     * A ZIP with a broken cmi5.xml names the cmi5 problem instead of "not recognised".
     */
    public function test_broken_cmi5_reason(): void {
        $course = $this->getDataGenerator()->create_course();
        $path = $this->file($this->generator->create_cmi5_package('<courseStructure/>'), 'broken.zip');

        $this->expectException(\moodle_exception::class);
        $this->expectExceptionMessageMatches('/cmi5/');
        direct_upload::detect($path, 'broken.zip', (int) $course->id, (int) get_admin()->id);
    }
}
