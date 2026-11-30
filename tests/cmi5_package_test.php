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

use local_nextpool\local\version_manager;
use mod_nextpool\local\cmi5\course_structure;
use mod_nextpool\local\cmi5\external_hosts;
use mod_nextpool\local\package;

/**
 * Tests for cmi5 course structures and packages (task225, test253–test258).
 *
 * @package   mod_nextpool
 * @copyright 2026 eLeDia GmbH
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(course_structure::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(external_hosts::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(package::class)]
final class cmi5_package_test extends \advanced_testcase {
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
    private function file(string $content, string $name = 'package.zip'): string {
        $path = make_request_directory() . '/' . $name;
        file_put_contents($path, $content);
        return $path;
    }

    /**
     * A valid package with one unit: format cmi5, publisher id of the course, unit with its rule (test253, M09.AC01).
     */
    public function test_single_unit(): void {
        $manifest = package::validate_file($this->file($this->generator->create_cmi5_package()));

        $this->assertSame(package::FORMAT_CMI5, $manifest['format']);
        $this->assertSame('https://example.com/cmi5/course', $manifest['activityid']);
        $this->assertSame('Nextpool cmi5 fixture', $manifest['title']);
        $this->assertFalse($manifest['standalone']);
        $units = $manifest['structure']['units'];
        $this->assertCount(1, $units);
        $this->assertSame('https://example.com/cmi5/au/1', $units[0]['id']);
        $this->assertSame(course_structure::hash('https://example.com/cmi5/au/1'), $units[0]['hash']);
        $this->assertSame('CompletedAndPassed', $units[0]['moveon']);
        $this->assertSame(0.8, $units[0]['masteryscore']);
        $this->assertSame('AnyWindow', $units[0]['launchmethod']);
        $this->assertFalse($units[0]['external']);
        $this->assertNull($units[0]['parent']);
    }

    /**
     * Defaults of the schema: moveOn NotApplicable, launchMethod AnyWindow, no mastery score (cmi5 13.1.4).
     */
    public function test_defaults(): void {
        $xml = $this->generator->create_cmi5_manifest([['id' => 'https://example.com/au/plain']]);
        $structure = course_structure::parse($xml, ['index.html' => true]);

        $this->assertSame('NotApplicable', $structure['units'][0]['moveon']);
        $this->assertSame('AnyWindow', $structure['units'][0]['launchmethod']);
        $this->assertNull($structure['units'][0]['masteryscore']);
    }

    /**
     * Blocks and the order of units (FR-M09-29).
     */
    public function test_blocks(): void {
        $xml = $this->generator->create_cmi5_manifest([
            ['id' => 'https://example.com/au/1', 'block' => 'https://example.com/block/a'],
            ['id' => 'https://example.com/au/2', 'block' => 'https://example.com/block/a'],
            ['id' => 'https://example.com/au/3', 'block' => 'https://example.com/block/b', 'launchMethod' => 'OwnWindow'],
        ]);
        $structure = course_structure::parse($xml, ['index.html' => true]);

        $this->assertSame(['https://example.com/block/a', 'https://example.com/block/b'], array_column($structure['blocks'], 'id'));
        $this->assertSame(
            ['https://example.com/au/1', 'https://example.com/au/2', 'https://example.com/au/3'],
            array_column($structure['units'], 'id')
        );
        $this->assertSame(course_structure::hash('https://example.com/block/b'), $structure['units'][2]['parent']);
        $this->assertSame('OwnWindow', $structure['units'][2]['launchmethod']);
    }

    /**
     * Invalid packages are rejected with a reason (test254, M09.AC02, FR-M09-02).
     *
     * @return array[]
     */
    public static function invalid_provider(): array {
        $unit = '<au id="https://example.com/au/1"><title><langstring>U</langstring></title>'
            . '<description><langstring>U</langstring></description><url>%s</url></au>';
        $wrap = fn(string $body) => '<?xml version="1.0"?><courseStructure xmlns="' . course_structure::NS . '">'
            . '<course id="https://example.com/c"><title><langstring>C</langstring></title>'
            . '<description><langstring>C</langstring></description></course>' . $body . '</courseStructure>';
        return [
            'launch file missing' => [$wrap(sprintf($unit, 'missing.html')), 'error_package_launch'],
            'schema violated' => [$wrap('<au id="https://example.com/au/1"><url>index.html</url></au>'), 'error_cmi5_schema'],
            'duplicate id' => [$wrap(sprintf($unit, 'index.html') . sprintf($unit, 'index.html')), 'error_cmi5_duplicateid'],
            'no unit' => [$wrap(''), 'error_cmi5_schema'],
            'unsafe path' => [$wrap(sprintf($unit, '../index.html')), 'error_package_launch'],
            'doctype' => [
                '<?xml version="1.0"?><!DOCTYPE x [<!ENTITY a "b">]>' . $wrap(sprintf($unit, 'index.html')),
                'error_package_xml',
            ],
        ];
    }

    /**
     * Invalid course structures in a package.
     *
     * @param string $xml cmi5.xml.
     * @param string $error Expected error string.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('invalid_provider')]
    public function test_invalid(string $xml, string $error): void {
        try {
            package::validate_file($this->file($this->generator->create_cmi5_package($xml)));
            $this->fail('Expected ' . $error);
        } catch (\moodle_exception $e) {
            $this->assertSame($error, $e->errorcode);
        }
    }

    /**
     * External units: allowed only for https addresses on the list (test255, M09.AC14–AC16).
     */
    public function test_external_units(): void {
        $external = fn(string $url) => $this->generator->create_cmi5_manifest([
            ['id' => 'https://example.com/au/x', 'url' => $url],
        ]);
        $files = ['index.html' => true];

        // Empty list: rejected (M09.AC14).
        try {
            course_structure::parse($external('https://content.example.org/course/start.html'), $files, '');
            $this->fail('Expected error_cmi5_external');
        } catch (\moodle_exception $e) {
            $this->assertSame('error_cmi5_external', $e->errorcode);
        }
        // On the list: accepted and marked external (M09.AC15).
        $structure = course_structure::parse(
            $external('https://content.example.org/course/start.html?x=1'),
            $files,
            "https://content.example.org/course\n"
        );
        $this->assertTrue($structure['units'][0]['external']);
        $this->assertSame('https://content.example.org/course/start.html?x=1', $structure['units'][0]['url']);
        // Unencrypted, even if the host is on the list (M09.AC16).
        $this->expectException(\moodle_exception::class);
        course_structure::parse($external('http://content.example.org/course/start.html'), $files, 'https://content.example.org');
    }

    /**
     * Matching of the address list: host, port, path prefix at segment boundaries.
     */
    public function test_external_hosts_matching(): void {
        $list = "https://Content.Example.org/course\nhttps://other.example.org:8443\nnot a url\nhttp://plain.example.org";

        $this->assertTrue(external_hosts::is_allowed('https://content.example.org/course', $list));
        $this->assertTrue(external_hosts::is_allowed('https://content.example.org/course/a/b.html', $list));
        $this->assertFalse(external_hosts::is_allowed('https://content.example.org/courses/a.html', $list));
        $this->assertFalse(external_hosts::is_allowed('https://content.example.org/', $list));
        $this->assertTrue(external_hosts::is_allowed('https://other.example.org:8443/x', $list));
        $this->assertFalse(external_hosts::is_allowed('https://other.example.org/x', $list));
        $this->assertFalse(external_hosts::is_allowed('https://plain.example.org/x', $list));
        $this->assertFalse(external_hosts::is_allowed('https://user:pw@content.example.org/course/x', $list));
        $this->assertCount(2, external_hosts::get_entries($list));
        $this->assertSame('other.example.org:8443', external_hosts::get_host('https://other.example.org:8443/x'));
        $this->assertSame('content.example.org', external_hosts::get_host('https://content.example.org/course'));
    }

    /**
     * A course structure without package: accepted if all addresses are allowed, kept as cmi5.xml (test256, M09.AC21).
     */
    public function test_standalone(): void {
        set_config('cmi5externalhosts', 'https://content.example.org', 'mod_nextpool');
        $xml = $this->generator->create_cmi5_manifest([
            ['id' => 'https://example.com/au/x', 'url' => 'https://content.example.org/a.html'],
        ]);

        $manifest = package::validate_file($this->file($xml, 'cmi5.xml'));
        $this->assertSame(package::FORMAT_CMI5, $manifest['format']);
        $this->assertTrue($manifest['standalone']);

        $item = $this->generator->create_cmi5_item([], $xml, 'cmi5.xml');
        $version = version_manager::get((int) $item->currentversionid);
        $extracted = package::extract($item, $version);
        $this->assertTrue($extracted['standalone']);
        $this->assertNotNull(package::get_file($item, (int) $version->id, 'cmi5.xml'));
        $units = package::get_manifest($item, $version)['structure']['units'];
        $this->assertSame('https://content.example.org/a.html', $units[0]['url']);

        // A relative address cannot work without package.
        $relative = $this->generator->create_cmi5_manifest([['id' => 'https://example.com/au/y', 'url' => 'index.html']]);
        try {
            package::validate_file($this->file($relative, 'cmi5.xml'));
            $this->fail('Expected error_cmi5_relativeurl');
        } catch (\moodle_exception $e) {
            $this->assertSame('error_cmi5_relativeurl', $e->errorcode);
        }
        // Any other XML or text is still not a package.
        $this->expectExceptionMessage(get_string('error_package_notzip', 'mod_nextpool'));
        package::validate_file($this->file('<?xml version="1.0"?><other/>', 'other.xml'));
    }

    /**
     * Titles in the user's language, else in the first language of the file (test257, M09.AC22, q218).
     */
    public function test_languages(): void {
        $xml = $this->generator->create_cmi5_manifest(
            [['id' => 'https://example.com/au/1', 'title' => ['de-DE' => 'Einheit', 'en-US' => 'Unit']]],
            ['de-DE' => 'Brandschutz', 'en-US' => 'Fire safety']
        );
        $structure = course_structure::parse($xml, ['index.html' => true]);

        $this->assertSame(['de-DE', 'en-US'], $structure['languages']);
        $this->assertSame('Fire safety', course_structure::text($structure['course']['title'], 'en'));
        $this->assertSame('Brandschutz', course_structure::text($structure['course']['title'], 'de'));
        $this->assertSame('Brandschutz', course_structure::text($structure['course']['title'], 'de_du'));
        $this->assertSame('Brandschutz', course_structure::text($structure['course']['title'], 'fr'));
        $this->assertSame('Unit', course_structure::text($structure['units'][0]['title'], 'en_us'));
        $this->assertSame('', course_structure::text([], 'en'));
    }

    /**
     * A ZIP with tincan.xml and cmi5.xml is a cmi5 package (test258, FR-M09-05, q213).
     */
    public function test_both_manifests_cmi5_wins(): void {
        $zip = $this->generator->create_package(['cmi5.xml' => $this->generator->create_cmi5_manifest()]);

        $this->assertSame(package::FORMAT_CMI5, package::validate_file($this->file($zip))['format']);
    }

    /**
     * Unpacking a cmi5 version keeps its files; the manifest comes from the cache afterwards.
     */
    public function test_extract_and_cache(): void {
        $item = $this->generator->create_cmi5_item();
        $version = version_manager::get((int) $item->currentversionid);

        $manifest = package::extract($item, $version);
        $this->assertSame(package::FORMAT_CMI5, $manifest['format']);
        $this->assertNotNull(package::get_file($item, (int) $version->id, 'index.html'));
        $this->assertSame($manifest['structure'], package::get_manifest($item, $version)['structure']);
        $cached = \cache::make('mod_nextpool', 'cmi5manifest')->get((int) $version->id);
        $this->assertIsArray($cached);
        $this->assertSame($manifest['structure'], $cached['structure']);
    }

    /**
     * TinCan packages are unchanged (FR-M09-21).
     */
    public function test_tincan_unchanged(): void {
        $manifest = package::validate_file($this->file($this->generator->create_package()));

        $this->assertSame(package::FORMAT_TINCAN, $manifest['format']);
        $this->assertArrayHasKey('launch', $manifest);
        $this->assertArrayNotHasKey('structure', $manifest);
    }
}
