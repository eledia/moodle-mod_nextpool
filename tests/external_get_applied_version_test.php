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

use core_external\external_api;
use local_nextpool\local\placement_manager;
use mod_nextpool\external\get_applied_version;

/**
 * Tests for the web service that reports the applied version (U-23).
 *
 * @package   mod_nextpool
 * @copyright 2026 eLeDia GmbH
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(get_applied_version::class)]
final class external_get_applied_version_test extends \advanced_testcase {
    /**
     * Call the web service like Ajax does.
     *
     * @param int $cmid Course module id.
     * @return array
     */
    private function call(int $cmid): array {
        $result = get_applied_version::execute($cmid);
        return external_api::clean_returnvalue(get_applied_version::execute_returns(), $result);
    }

    /**
     * Updates remain observable without disclosing version numbers to participants (bug137).
     *
     * @param bool $viewversion Whether the user may see version numbers.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('version_permission_provider')]
    public function test_applied_version(bool $viewversion): void {
        // Placements get the version from an observer that runs after the commit (bug164).
        $this->preventResetByRollback();
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        /** @var \mod_nextpool_generator $generator */
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_nextpool');
        $course = $this->getDataGenerator()->create_course();
        $item = $generator->create_xapi_item();
        $placement = $generator->place($item, $course);
        $student = $this->getDataGenerator()->create_and_enrol($course, $viewversion ? 'editingteacher' : 'student');

        $this->setUser($student);
        $first = $this->call((int) $placement->cmid);
        $this->assertSame($viewversion ? 1 : 0, $first['versionnr']);
        $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $first['versionkey']);
        $this->assertSame($first['versionkey'], $this->call((int) $placement->cmid)['versionkey']);
        // A learner knows their form sesskey, but must not be able to enumerate internal ids with it.
        $guess = hash_hmac('sha256', $placement->cmid . ':' . $placement->appliedversionid, sesskey());
        $this->assertNotSame($guess, $first['versionkey']);

        $this->setAdminUser();
        $generator->publish_xapi_version((int) $item->id, ['assets/style.css' => 'body { color: red; }']);
        $this->expectOutputRegex('/updated to version 2/');
        $this->runAdhocTasks(\local_nextpool\task\distribute_version::class);
        $this->runAdhocTasks();
        $this->setUser($student);
        $second = $this->call((int) $placement->cmid);
        $this->assertSame($viewversion ? 2 : 0, $second['versionnr']);
        $this->assertNotSame($first['versionkey'], $second['versionkey']);

        $DB->delete_records(placement_manager::TABLE, ['id' => $placement->id]);
        $this->assertSame(['versionnr' => 0, 'versionkey' => ''], $this->call((int) $placement->cmid));
    }

    /**
     * People who cannot view the activity get no answer.
     */
    public function test_requires_access(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        /** @var \mod_nextpool_generator $generator */
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_nextpool');
        $course = $this->getDataGenerator()->create_course();
        $placement = $generator->place($generator->create_xapi_item(), $course);
        $this->setUser($this->getDataGenerator()->create_user());

        $this->expectException(\require_login_exception::class);
        $this->call((int) $placement->cmid);
    }
    /**
     * Viewing the activity alone must not reveal its version number (bug137).
     */
    public function test_requires_version_permission(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_nextpool');
        $course = $this->getDataGenerator()->create_course();
        $placement = $generator->place($generator->create_xapi_item(), $course);
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $roleid = $DB->get_field('role', 'id', ['shortname' => 'student'], MUST_EXIST);
        assign_capability('mod/nextpool:viewversion', CAP_PROHIBIT, $roleid, \context_course::instance($course->id));
        accesslib_clear_all_caches_for_unit_testing();
        $this->setUser($student);
        $result = $this->call((int) $placement->cmid);
        $this->assertSame(0, $result['versionnr']);
        $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $result['versionkey']);
    }
    /**
     * Roles that do and do not have the version capability.
     *
     * @return array
     */
    public static function version_permission_provider(): array {
        return ['teacher' => [true], 'participant' => [false]];
    }
}
