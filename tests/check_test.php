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

use core\check\result;

/**
 * Tests for the system status checks of mod_nextpool (bug63, Q-19).
 *
 * @package   mod_nextpool
 * @copyright 2026 eLeDia GmbH
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_nextpool\check\slasharguments::class)]
final class check_test extends \advanced_testcase {
    /**
     * The check warns when slasharguments is off and is listed on the System status page.
     */
    public function test_slasharguments(): void {
        $this->resetAfterTest();
        $found = array_filter(
            \core\check\manager::get_status_checks(),
            static fn($check) => $check instanceof \mod_nextpool\check\slasharguments
        );
        $this->assertCount(1, $found);
        $check = reset($found);
        $this->assertSame('mod_nextpool', $check->get_component());
        $this->assertSame(get_string('checkslasharguments', 'mod_nextpool'), $check->get_name());

        set_config('slasharguments', 1);
        $this->assertSame(result::OK, $check->get_result()->get_status());

        set_config('slasharguments', 0);
        $result = $check->get_result();
        $this->assertSame(result::WARNING, $result->get_status());
        $this->assertStringContainsString('PATH_INFO', $result->get_summary());
    }
}
