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

use mod_nextpool\local\add_choice;

/**
 * Entry page when adding a Nextpool activity (task170, q134 a).
 *
 * @package   mod_nextpool
 * @copyright 2026 eLeDia GmbH
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(add_choice::class)]
final class add_choice_test extends \advanced_testcase {
    /**
     * The start depends on the storage location for direct uploads and on the permission to browse the catalogue.
     */
    public function test_get_start_way(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $this->setUser($teacher);
        $this->assertSame(add_choice::WAY_CATALOGUE, add_choice::get_start_way((int) $course->id));

        $this->getDataGenerator()->get_plugin_generator('local_nextpool')->create_source('moodle');
        $this->assertSame(add_choice::WAY_CHOICE, add_choice::get_start_way((int) $course->id));

        $roleid = (int) \core\di::get(\moodle_database::class)->get_field('role', 'id', ['shortname' => 'editingteacher']);
        assign_capability('local/nextpool:viewcatalogue', CAP_PROHIBIT, $roleid, \context_course::instance($course->id));
        accesslib_clear_all_caches_for_unit_testing();
        $this->assertSame(add_choice::WAY_UPLOAD, add_choice::get_start_way((int) $course->id));
    }

    /**
     * The links keep course, section, section return and position, and the upload link skips the entry page.
     */
    public function test_urls(): void {
        $entry = add_choice::get_entry_url(5, 2, 2, 17);
        $this->assertSame((new \moodle_url('/mod/nextpool/add.php'))->out(false), $entry->out_omit_querystring());
        $this->assertSame(['course' => '5', 'section' => '2', 'sr' => '2', 'beforemod' => '17'], $entry->params());

        $this->assertSame(['course' => '5', 'section' => '0'], add_choice::get_entry_url(5, 0)->params());
        $this->assertSame(['course' => '5', 'section' => '3'], add_choice::get_entry_url(5, 3, -1)->params());

        $upload = add_choice::get_upload_url(5, 2, 2, 17);
        $this->assertSame((new \moodle_url('/mod/nextpool/upload.php'))->out(false), $upload->out_omit_querystring());
        $this->assertSame([
            'course' => '5',
            'section' => '2',
            'sr' => '2',
            'beforemod' => '17',
        ], $upload->params());

        $catalogue = add_choice::get_catalogue_url(5, 2);
        $this->assertSame((new \moodle_url('/local/nextpool/catalogue.php'))->out(false), $catalogue->out_omit_querystring());
        $this->assertSame(['courseid' => '5', 'section' => '2'], $catalogue->params());
        $this->assertSame(['courseid' => '5'], add_choice::get_catalogue_url(5)->params());
    }

    /**
     * Only addmethod=upload asks for the upload form.
     */
    public function test_is_upload_requested(): void {
        $this->assertFalse(add_choice::is_upload_requested());
        $_GET['addmethod'] = 'catalogue';
        $this->assertFalse(add_choice::is_upload_requested());
        $_GET['addmethod'] = 'upload';
        $this->assertTrue(add_choice::is_upload_requested());
        unset($_GET['addmethod']);
    }
}
