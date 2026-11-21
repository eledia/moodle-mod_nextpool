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

use mod_nextpool\local\path;

/**
 * Tests for safe package paths (task47).
 *
 * @package   mod_nextpool
 * @copyright 2026 eLeDia GmbH
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(path::class)]
final class path_test extends \basic_testcase {
    /**
     * Paths and whether they stay inside a package.
     *
     * @return array
     */
    public static function paths_provider(): array {
        return [
            'file in root' => ['index.html', true],
            'nested file' => ['story_content/user.js', true],
            'directory entry' => ['assets/', true],
            'dots in a name' => ['a..b/c.d.html', true],
            'empty' => ['', false],
            'parent segment' => ['../evil.html', false],
            'parent inside' => ['assets/../../evil.html', false],
            'current segment' => ['./index.html', false],
            'absolute' => ['/etc/passwd', false],
            'backslash' => ['assets\\evil.html', false],
            'empty segment' => ['assets//index.html', false],
            'scheme' => ['https://example.com/index.html', false],
            'javascript scheme' => ['javascript:alert(1)', false],
            'control character' => ["index\x00.html", false],
        ];
    }

    /**
     * Only relative paths without dot segments, schemes or control characters are safe.
     *
     * @param string $path Path.
     * @param bool $safe Expected result.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('paths_provider')]
    public function test_is_safe(string $path, bool $safe): void {
        $this->assertSame($safe, path::is_safe($path));
    }

    /**
     * Paths are split into file path and file name of the file API.
     */
    public function test_split(): void {
        $this->assertSame(['/', 'index.html'], path::split('index.html'));
        $this->assertSame(['/story_content/js/', 'user.js'], path::split('story_content/js/user.js'));
    }
}
