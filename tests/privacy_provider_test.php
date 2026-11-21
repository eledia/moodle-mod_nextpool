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

use mod_nextpool\privacy\provider;

/**
 * Tests for the privacy provider (task46).
 *
 * @package   mod_nextpool
 * @copyright 2026 eLeDia GmbH
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(provider::class)]
final class privacy_provider_test extends \core_privacy\tests\provider_testcase {
    /**
     * The SCORM extension declares its own data; xAPI remains owned by the LRS.
     */
    public function test_metadata_provider(): void {
        $this->assertInstanceOf(\core_privacy\local\metadata\provider::class, new provider());
        $collection = provider::get_metadata(new \core_privacy\local\metadata\collection('mod_nextpool'));
        $names = array_map(static fn($item) => $item->get_name(), $collection->get_collection());
        $this->assertContains('nextpool_scorm_attempt', $names);
        $this->assertContains('nextpool_scorm_receipt', $names);
        $this->assertNotContains('nextpool_comments', $names);
    }

    /**
     * Grades and completion of the xAPI player are declared as links to core (bug44), learning hints as a link to
     * core analytics (L07, task125).
     */
    public function test_metadata_links_grades_and_completion(): void {
        $collection = provider::get_metadata(new \core_privacy\local\metadata\collection('mod_nextpool'));
        $links = [];
        foreach ($collection->get_collection() as $item) {
            if ($item instanceof \core_privacy\local\metadata\types\subsystem_link) {
                $links[] = $item->get_name();
            }
        }
        $this->assertEqualsCanonicalizing(['core_grades', 'core_completion', 'core_analytics'], $links);
    }

    /**
     * Two users in one activity and one of them in another activity, through the real SCORM service.
     *
     * @return array Fixture objects and contexts.
     */
    private function attempts(): array {
        $this->resetAfterTest();
        set_config('scormenabled', 1, 'mod_nextpool');
        set_config('scormorigin', 'https://{launch}.nextpool-content.invalid', 'mod_nextpool');
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $alice = $generator->create_user();
        $bob = $generator->create_user();
        foreach ([$alice, $bob] as $user) {
            $generator->enrol_user($user->id, $course->id, 'student');
        }
        $this->setAdminUser();
        $modules = [];
        $launches = [];
        foreach ([0, 1] as $index) {
            $module = $generator->create_module('nextpool', ['course' => $course->id, 'playertype' => 'scorm2004']);
            $generator->get_plugin_generator('mod_nextpool')->create_scorm_package($module->id);
            $modules[] = $module;
            foreach ($index === 0 ? [$alice, $bob] : [$alice] as $user) {
                $this->setUser($user);
                $launch = \mod_nextpool\local\scorm\attempt::launch($module->id);
                \mod_nextpool\local\scorm\attempt::commit($launch['launchid'], $launch['token'], (object) [
                    'requestid' => '11111111-1111-4111-8111-111111111111',
                    'revision' => 0, 'packageid' => $launch['packageid'],
                    'checkpoint' => (object) [
                        'scos' => (object) ['a' => (object) ['location' => 'page2', 'suspend_data' => 'private-' . $user->id]],
                        'sequencing' => (object) ['version' => '1.0'],
                        'activity' => 'a', 'status' => 'active', 'transition' => null,
                    ],
                ]);
                $launches[] = $launch;
            }
            $this->setAdminUser();
        }
        return [$alice, $bob, \context_module::instance($modules[0]->cmid),
            \context_module::instance($modules[1]->cmid), $launches];
    }

    /**
     * Discovery and export include only the requested learner, without reusable launch credentials.
     */
    public function test_discovery_and_export_are_scoped_to_user(): void {
        [$alice, $bob, $first, $second, $launches] = $this->attempts();
        $contexts = provider::get_contexts_for_userid($alice->id)->get_contextids();
        $this->assertEqualsCanonicalizing([$first->id, $second->id], $contexts);
        $this->assertEquals([$first->id], provider::get_contexts_for_userid($bob->id)->get_contextids());
        $users = new \core_privacy\local\request\userlist($first, 'mod_nextpool');
        provider::get_users_in_context($users);
        $this->assertEqualsCanonicalizing([$alice->id, $bob->id], $users->get_userids());
        provider::export_user_data(new \core_privacy\local\request\approved_contextlist($alice, 'mod_nextpool', [$first->id]));
        $data = \core_privacy\local\request\writer::with_context($first)->get_data([get_string('scormdata', 'mod_nextpool')]);
        $this->assertCount(1, $data->attempts);
        $this->assertSame('private-' . $alice->id, $data->attempts[0]->checkpoint->scos->a->suspend_data);
        $this->assertCount(1, $data->attempts[0]->receipts);
        $this->assertSame('11111111-1111-4111-8111-111111111111', $data->attempts[0]->receipts[0]->requestid);
        $json = json_encode($data);
        foreach (['tokenhash', 'launchid', 'expires', $launches[0]['token'], 'private-' . $bob->id] as $secret) {
            $this->assertStringNotContainsString($secret, $json);
        }
        $this->assertFalse(\core_privacy\local\request\writer::with_context($second)->has_any_data());
    }

    /**
     * Each deletion API removes matching receipts and preserves other users, contexts and packages.
     *
     * @param string $method Privacy deletion API.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('deletion_methods')]
    public function test_deletion_is_scoped(string $method): void {
        global $DB;
        [$alice, $bob, $first, $second, $launches] = $this->attempts();
        $packages = $DB->count_records('nextpool_scorm_package');
        // A course context must never delete module data.
        provider::delete_data_for_all_users_in_context(\context_system::instance());
        $this->assertSame(3, $DB->count_records('nextpool_scorm_attempt'));
        if ($method === 'single') {
            provider::delete_data_for_user(new \core_privacy\local\request\approved_contextlist(
                $alice,
                'mod_nextpool',
                [$first->id]
            ));
        } else if ($method === 'bulk') {
            provider::delete_data_for_users(new \core_privacy\local\request\approved_userlist(
                $first,
                'mod_nextpool',
                [$alice->id]
            ));
        } else {
            provider::delete_data_for_all_users_in_context($first);
        }
        $this->assertFalse($DB->record_exists('nextpool_scorm_attempt', ['id' => $launches[0]['attemptid']]));
        $this->assertFalse($DB->record_exists('nextpool_scorm_receipt', ['attemptid' => $launches[0]['attemptid']]));
        $this->assertSame($method !== 'all', $DB->record_exists('nextpool_scorm_attempt', ['id' => $launches[1]['attemptid']]));
        $this->assertTrue($DB->record_exists('nextpool_scorm_attempt', ['id' => $launches[2]['attemptid']]));
        $this->assertSame($method === 'all' ? 1 : 2, $DB->count_records('nextpool_scorm_receipt'));
        $this->assertSame($packages, $DB->count_records('nextpool_scorm_package'));
    }

    /**
     * Privacy deletion entry points.
     *
     * @return array
     */
    public static function deletion_methods(): array {
        return [['single'], ['bulk'], ['all']];
    }
}
