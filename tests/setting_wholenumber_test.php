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

use mod_nextpool\admin\setting_wholenumber;

/**
 * Tests of the whole-number setting with a lowest value.
 *
 * @package   mod_nextpool
 * @category  test
 * @copyright 2026 eLeDia GmbH
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(setting_wholenumber::class)]
final class setting_wholenumber_test extends \advanced_testcase {
    /**
     * Values below the minimum, empty and non-numeric values are refused; others pass.
     */
    public function test_validate(): void {
        global $CFG;
        require_once($CFG->libdir . '/adminlib.php');
        $setting = new setting_wholenumber('mod_nextpool/frameheight', 'Height', 'Desc', 600, 200);
        $this->assertTrue($setting->validate('200'));
        $this->assertTrue($setting->validate('1200'));
        $this->assertNotTrue($setting->validate('199'));
        $this->assertNotTrue($setting->validate('-5'));
        $this->assertNotTrue($setting->validate(''));
        $this->assertNotTrue($setting->validate('abc'));
        $this->assertSame(get_string('settings_number_min', 'mod_nextpool', 200), $setting->validate('10'));

        $unlimited = new setting_wholenumber('mod_nextpool/maxunpackedsize', 'Size', 'Desc', 500, 0);
        $this->assertTrue($unlimited->validate('0'));
        $this->assertNotTrue($unlimited->validate('-1'));
    }
}
