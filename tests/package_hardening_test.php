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

use mod_nextpool\local\package;

/**
 * Count and XML boundaries of the xAPI archive validator (bug132).
 *
 * @package   mod_nextpool
 * @copyright 2026 eLeDia GmbH
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(package::class)]
final class package_hardening_test extends \advanced_testcase {
    /**
     * A real fixture archive to modify.
     *
     * @return string
     */
    private function archive(): string {
        $path = make_request_directory() . '/package.zip';
        file_put_contents($path, $this->getDataGenerator()->get_plugin_generator('mod_nextpool')->create_package());
        return $path;
    }

    /**
     * Many tiny files still have bounded parsing and storage cost.
     */
    public function test_archive_entry_count_is_bounded(): void {
        $this->resetAfterTest();
        $path = $this->archive();
        $zip = new \ZipArchive();
        $zip->open($path);
        for ($i = 0; $i < package::MAX_ENTRIES; $i++) {
            $zip->addFromString('tiny-' . $i, '');
        }
        $zip->close();
        $this->expectException(\moodle_exception::class);
        $this->expectExceptionMessage(get_string('error_package_toomanyfiles', 'mod_nextpool', package::MAX_ENTRIES));
        package::validate_file($path);
    }

    /**
     * XML declarations cannot introduce entity expansion or external resources.
     */
    public function test_tincan_entity_declarations_are_rejected(): void {
        $this->resetAfterTest();
        $path = $this->archive();
        $zip = new \ZipArchive();
        $zip->open($path);
        $xml = $zip->getFromName('tincan.xml');
        $xml = preg_replace('/<\?xml[^>]+>/', '', $xml);
        $zip->addFromString('tincan.xml', '<!DOCTYPE tincan [<!ENTITY content "expanded">]>' . $xml);
        $zip->close();
        $this->expectException(\moodle_exception::class);
        $this->expectExceptionMessage(get_string('error_package_xml', 'mod_nextpool'));
        package::validate_file($path);
    }

    /**
     * A compressed metadata bomb is rejected before allocating its body.
     */
    public function test_tincan_metadata_is_bounded(): void {
        $this->resetAfterTest();
        $path = $this->archive();
        $zip = new \ZipArchive();
        $zip->open($path);
        $zip->addFromString('tincan.xml', str_repeat('x', package::MAX_MANIFEST_SIZE + 1));
        $zip->close();
        $this->expectException(\moodle_exception::class);
        $this->expectExceptionMessage(get_string('error_package_xml', 'mod_nextpool'));
        package::validate_file($path);
    }

    /**
     * Symbolic links cannot become content, even when their archive name is local.
     */
    public function test_archive_symlink_is_rejected(): void {
        $this->resetAfterTest();
        $path = $this->archive();
        $zip = new \ZipArchive();
        $zip->open($path);
        $zip->addFromString('linked.txt', '/etc/passwd');
        $zip->setExternalAttributesName('linked.txt', \ZipArchive::OPSYS_UNIX, 0120777 << 16);
        $zip->close();
        try {
            package::validate_file($path);
            $this->fail('Symlink accepted');
        } catch (\moodle_exception $e) {
            $this->assertSame('error_package_unsafepath', $e->errorcode);
        }
    }
}
