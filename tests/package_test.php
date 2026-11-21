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
use mod_nextpool\local\package;

/**
 * Tests for checking and unpacking TinCan packages (task47, plan §4.2).
 *
 * @package   mod_nextpool
 * @copyright 2026 eLeDia GmbH
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(package::class)]
final class package_test extends \advanced_testcase {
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
     * A stored ZIP file with the given bytes.
     *
     * @param string $content ZIP bytes.
     * @return \stored_file
     */
    private function stored(string $content): \stored_file {
        return get_file_storage()->create_file_from_string([
            'contextid' => \context_system::instance()->id,
            'component' => 'mod_nextpool',
            'filearea' => 'test',
            'itemid' => 0,
            'filepath' => '/',
            'filename' => 'package.zip',
        ], $content);
    }

    /**
     * The fixture package is a TinCan package with one launched activity.
     */
    public function test_validate_reads_launch_data(): void {
        $manifest = package::validate($this->stored($this->generator->create_package()));
        $this->assertSame([
            'format' => package::FORMAT_TINCAN,
            'activityid' => 'https://example.com/xapi/nextpool-fixture',
            'launch' => 'index.html',
            'title' => 'Nextpool fixture package',
            'description' => 'Sends completed, passed and failed statements to the launching LRS.',
        ], $manifest);
    }

    /**
     * A local file is checked with the same rules, also by the xAPI handler on import and upload (M06, test91).
     */
    public function test_validate_file(): void {
        global $CFG;
        $path = make_request_directory() . '/upload.zip';
        file_put_contents($path, $this->generator->create_package());
        $this->assertSame('index.html', package::validate_file($path)['launch']);
        (new \mod_nextpool\content_type\xapi())->validate_package($path);

        file_put_contents($path, $this->generator->create_package(['../evil.html' => 'x']));
        try {
            (new \mod_nextpool\content_type\xapi())->validate_package($path);
            $this->fail('A package with an unsafe path was accepted.');
        } catch (\moodle_exception $e) {
            $this->assertSame('error_package_unsafepath', $e->errorcode);
        }

        // Size limit: the site's maximum upload size (bug48).
        file_put_contents($path, $this->generator->create_package(['big.bin' => str_repeat('x', 20000)]));
        $CFG->maxbytes = 10000;
        try {
            package::validate_file($path);
            $this->fail('A package above the size limit was accepted.');
        } catch (\moodle_exception $e) {
            $this->assertSame('error_package_toolarge', $e->errorcode);
        }

        $this->expectExceptionMessage(get_string('error_package_notzip', 'mod_nextpool'));
        package::validate_file(make_request_directory() . '/missing.zip');
    }

    /**
     * A launch file with a query string is found without it and launched with it.
     */
    public function test_validate_keeps_launch_query(): void {
        $files = ['tincan.xml' => $this->generator->create_manifest('https://example.com/a', 'index.html?lang=de')];
        $manifest = package::validate($this->stored($this->generator->create_package($files)));
        $this->assertSame('index.html?lang=de', $manifest['launch']);
    }

    /**
     * Invalid packages and the error they raise.
     *
     * @return array
     */
    public static function invalid_provider(): array {
        $two = '<?xml version="1.0"?><tincan xmlns="http://projecttincan.com/tincan.xsd"><activities>' .
            '<activity id="https://example.com/a"><launch>index.html</launch></activity>' .
            '<activity id="https://example.com/b"><launch>index.html</launch></activity></activities></tincan>';
        $noid = '<?xml version="1.0"?><tincan><activities><activity><launch>index.html</launch></activity></activities></tincan>';
        return [
            'no tincan.xml' => [['tincan.xml' => null], 'error_package_notincan'],
            'broken xml' => [['tincan.xml' => '<tincan><activities>'], 'error_package_xml'],
            'two launched activities' => [['tincan.xml' => $two], 'error_package_activity'],
            'activity without id' => [['tincan.xml' => $noid], 'error_package_activity'],
            'launch outside the package' => [['launch' => '../index.html'], 'error_package_launch'],
            'absolute launch' => [['launch' => '/index.html'], 'error_package_launch'],
            'launch with scheme' => [['launch' => 'https://example.com/index.html'], 'error_package_launch'],
            'launch file missing' => [['launch' => 'start.html'], 'error_package_launch'],
            'unsafe file in zip' => [['../evil.html' => 'x'], 'error_package_unsafepath'],
        ];
    }

    /**
     * Packages that are not TinCan packages or leave their folder are rejected.
     *
     * @param array $files Changes to the fixture package; key launch sets the launch path.
     * @param string $error Expected error string.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('invalid_provider')]
    public function test_validate_rejects(array $files, string $error): void {
        $a = $files['launch'] ?? '../evil.html';
        if (isset($files['launch'])) {
            $files = ['tincan.xml' => $this->generator->create_manifest('https://example.com/a', $files['launch'])];
        }
        $zip = $this->stored($this->generator->create_package($files));
        $this->expectException(\moodle_exception::class);
        $this->expectExceptionMessage(get_string($error, 'mod_nextpool', $a));
        package::validate($zip);
    }

    /**
     * A file that is no ZIP archive is rejected.
     */
    public function test_validate_rejects_non_zip(): void {
        $this->expectExceptionMessage(get_string('error_package_notzip', 'mod_nextpool'));
        package::validate($this->stored('not a zip'));
    }

    /**
     * A version is unpacked once into the item context; placements share the files.
     */
    public function test_extract_once_per_version(): void {
        $item = $this->generator->create_xapi_item();
        $version = version_manager::get((int) $item->currentversionid);

        package::extract($item, $version);
        $first = package::get_file($item, (int) $version->id, 'assets/style.css');
        package::extract($item, $version);
        $second = package::get_file($item, (int) $version->id, 'assets/style.css');

        $this->assertNotNull($first);
        $this->assertSame($first->get_id(), $second->get_id());
        $this->assertSame((int) $item->contextid, (int) $first->get_contextid());
        $this->assertSame('local_nextpool', $first->get_component());
        $this->assertSame(version_manager::FILEAREA_XAPIPACKAGE, $first->get_filearea());
        $this->assertSame((int) $version->id, (int) $first->get_itemid());
        $this->assertSame('https://example.com/xapi/nextpool-fixture', package::get_manifest($item, $version)['activityid']);
    }

    /**
     * A start that waits too long for another request unpacking the same version gets its own
     * message instead of the generic lock timeout; afterwards unpacking works (bug63, Q-18).
     */
    public function test_extract_busy_while_another_request_unpacks(): void {
        global $CFG;
        // Record locks are not re-entrant within one database session, unlike advisory locks.
        $CFG->lock_factory = '\\core\\lock\\db_record_lock_factory';
        $item = $this->generator->create_xapi_item();
        $version = version_manager::get((int) $item->currentversionid);

        $other = \core\lock\lock_config::get_lock_factory('mod_nextpool')->get_lock('package_' . $version->id, 0);
        $this->assertNotFalse($other);
        try {
            package::extract($item, $version, 1);
            $this->fail('A start did not notice the running unpack.');
        } catch (\moodle_exception $e) {
            $this->assertSame('error_package_busy', $e->errorcode);
            $this->assertSame('mod_nextpool', $e->module);
        } finally {
            $other->release();
        }
        $this->assertNull(package::get_manifest($item, $version));
        $this->assertSame(package::FORMAT_TINCAN, package::extract($item, $version, 1)['format']);
    }

    /**
     * The unpacked size is checked against the site's maximum upload size, not PHP's upload limit (bug48).
     *
     * PHP's upload limit of the test site is far above the sizes used here.
     */
    public function test_validate_size_limit_is_site_maxbytes(): void {
        global $CFG;
        $zip = $this->stored($this->generator->create_package(['assets/big.bin' => str_repeat('x', 4096)]));

        $CFG->maxbytes = 2048;
        try {
            package::validate($zip);
            $this->fail('A package above the site limit was accepted.');
        } catch (\moodle_exception $e) {
            $this->assertSame('error_package_toolarge', $e->errorcode);
        }

        $CFG->maxbytes = 16384;
        $this->assertSame(package::FORMAT_TINCAN, package::validate($zip)['format']);
    }

    /**
     * Without a site upload limit (maxbytes = 0) the plugin limit maxunpackedsize applies, 500 MB by default (q38).
     */
    public function test_validate_size_limit_without_site_limit(): void {
        global $CFG;
        $zip = $this->stored($this->generator->create_package(['assets/big.bin' => str_repeat('x', 2 * 1024 * 1024)]));
        $CFG->maxbytes = 0;
        $this->assertSame(500 * 1024 * 1024, package::get_max_unpacked_size());
        $this->assertSame(package::FORMAT_TINCAN, package::validate($zip)['format']);

        set_config('maxunpackedsize', 1, 'mod_nextpool');
        $this->assertSame(1024 * 1024, package::get_max_unpacked_size());
        try {
            package::validate($zip);
            $this->fail('A package above the plugin limit was accepted.');
        } catch (\moodle_exception $e) {
            $this->assertSame('error_package_toolarge', $e->errorcode);
            $this->assertStringContainsString(display_size(1024 * 1024), $e->getMessage());
        }

        // The site limit wins when it is set; 0 in the plugin means no limit.
        $CFG->maxbytes = 8 * 1024 * 1024;
        $this->assertSame(8 * 1024 * 1024, package::get_max_unpacked_size());
        $this->assertSame(package::FORMAT_TINCAN, package::validate($zip)['format']);
        $CFG->maxbytes = 0;
        set_config('maxunpackedsize', 0, 'mod_nextpool');
        $this->assertSame(0, package::get_max_unpacked_size());
        $this->assertSame(package::FORMAT_TINCAN, package::validate($zip)['format']);
    }

    /**
     * Once unpacked, extract() neither needs nor reads the snapshot again (bug32).
     */
    public function test_extract_skips_snapshot_when_unpacked(): void {
        $item = $this->generator->create_xapi_item();
        $version = version_manager::get((int) $item->currentversionid);
        $manifest = package::extract($item, $version);

        version_manager::get_file((int) $version->id)->delete();
        $this->assertNull(version_manager::get_file((int) $version->id));

        $this->assertSame($manifest, package::extract($item, $version));
    }

    /**
     * Files are looked up only by safe paths.
     */
    public function test_get_file_rejects_unsafe_paths(): void {
        $item = $this->generator->create_xapi_item();
        $version = version_manager::get((int) $item->currentversionid);
        package::extract($item, $version);

        $this->assertNotNull(package::get_file($item, (int) $version->id, 'index.html'));
        $this->assertNull(package::get_file($item, (int) $version->id, 'assets/../index.html'));
        $this->assertNull(package::get_file($item, (int) $version->id, '/index.html'));
        $this->assertNull(package::get_file($item, (int) $version->id, 'assets/'));
        $this->assertNull(package::get_file($item, (int) $version->id, 'missing.html'));
    }
}
