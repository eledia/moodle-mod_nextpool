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

use local_nextpool\local\h5p_guard;
use local_nextpool\local\version_manager;
use mod_nextpool\local\launcher;
use mod_nextpool\local\package;

/**
 * Unpacked xAPI packages must not be shown or deployed through core's H5P player (bug238).
 *
 * Unpacked packages live in the context of the catalogue item: system, course category or course. Core's
 * /h5p/embed.php checks no access in the system context, and in a course category context none without forced
 * login. It treats files without an owner as trusted, so an .h5p file inside a package unpacked without an owner
 * could be shown to anybody who knows its address and could install the libraries in it. The tests call the core
 * function behind /h5p/embed.php.
 *
 * @package   mod_nextpool
 * @copyright 2026 eLeDia GmbH
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(package::class)]
#[\PHPUnit\Framework\Attributes\CoversFunction('xmldb_nextpool_upgrade')]
final class h5p_package_exposure_test extends \advanced_testcase {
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
     * Bytes of the core greeting card fixture, which carries its libraries.
     *
     * @return string
     */
    private function greeting_card(): string {
        global $CFG;
        return (string) file_get_contents($CFG->dirroot . '/h5p/tests/fixtures/greeting-card.h5p');
    }

    /**
     * Ask core's H5P player for a file, as /h5p/embed.php does.
     *
     * @param \stored_file $file File.
     * @return array [H5P id or false, error messages]
     */
    private function embed(\stored_file $file): array {
        $url = \moodle_url::make_pluginfile_url(
            $file->get_contextid(),
            $file->get_component(),
            $file->get_filearea(),
            $file->get_itemid(),
            $file->get_filepath(),
            $file->get_filename()
        );
        $factory = new \core_h5p\factory();
        $messages = new \stdClass();
        $config = (object) ['frame' => 0, 'export' => 0, 'embed' => 0, 'copyright' => 0];
        [, $h5pid] = \core_h5p\api::create_content_from_pluginfile_url($url->out(false), $config, $factory, $messages);
        $errors = array_map(fn($e) => $e->message, $factory->get_framework()->getMessages('error') ?: []);
        return [$h5pid, $errors];
    }

    /**
     * An xAPI item whose package contains an .h5p file, unpacked.
     *
     * @param array $record Item fields, e.g. contextid.
     * @return array [item, version, unpacked .h5p file]
     */
    private function unpacked_item(array $record = []): array {
        $item = $this->generator->create_xapi_item($record, ['media/card.h5p' => $this->greeting_card()]);
        $version = version_manager::get((int) $item->currentversionid);
        package::extract($item, $version);
        $file = package::get_file($item, (int) $version->id, 'media/card.h5p');
        $this->assertNotNull($file);
        return [$item, $version, $file];
    }

    /**
     * Item contexts in which core checks nothing before the deploy check.
     *
     * @return array
     */
    public static function context_provider(): array {
        return [
            'system' => [false],
            'course category' => [true],
        ];
    }

    /**
     * A logged-in user without any right cannot have an .h5p file of an unpacked package shown or deployed.
     *
     * @param bool $category Item in a course category.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('context_provider')]
    public function test_package_file_is_not_deployed_for_unprivileged_user(bool $category): void {
        global $CFG, $DB;
        $record = [];
        if ($category) {
            $record['contextid'] = \context_coursecat::instance((int) $this->getDataGenerator()->create_category()->id)->id;
        }
        [$item, , $file] = $this->unpacked_item($record);
        $this->assertSame((int) $item->contextid, (int) $file->get_contextid());
        $this->assertEquals($CFG->siteguest, $file->get_userid());

        $this->setUser($this->getDataGenerator()->create_user());
        [$h5pid, $errors] = $this->embed($file);
        $this->assertEmpty($h5pid, 'Core must not deploy the file.');
        $this->assertContains(get_string('nopermissiontodeploy', 'core_h5p'), $errors);
        $this->assertFalse($DB->record_exists('h5p', []));
        $this->assertFalse($DB->record_exists('h5p_libraries', ['machinename' => 'H5P.GreetingCard']));
    }

    /**
     * A visitor who is not logged in cannot have it deployed either, also not from a course category.
     */
    public function test_package_file_is_not_deployed_for_visitor(): void {
        global $DB;
        $category = $this->getDataGenerator()->create_category();
        [, , $file] = $this->unpacked_item(['contextid' => \context_coursecat::instance((int) $category->id)->id]);
        $this->setUser(null);

        try {
            [$h5pid] = $this->embed($file);
            $this->assertEmpty($h5pid);
        } catch (\moodle_exception $e) {
            $this->assertInstanceOf(\require_login_exception::class, $e);
        }
        $this->assertFalse($DB->record_exists('h5p', []));
        $this->assertFalse($DB->record_exists('h5p_libraries', ['machinename' => 'H5P.GreetingCard']));
    }

    /**
     * The player still delivers the unpacked files of a launched package.
     */
    public function test_player_still_delivers_package_files(): void {
        global $CFG;
        $course = $this->getDataGenerator()->create_course();
        $item = $this->generator->create_xapi_item([], ['media/card.h5p' => $this->greeting_card()]);
        $placement = $this->generator->place($item, $course);
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $cm = get_fast_modinfo($course)->get_cm((int) $placement->cmid);

        $this->setUser($student);
        $launch = launcher::start($cm, (int) $student->id);
        $index = launcher::find_file((int) $cm->id, $launch->key, 'index.html');
        $this->assertNotNull($index);
        $this->assertEquals($CFG->siteguest, $index->get_userid());
        $card = launcher::find_file((int) $cm->id, $launch->key, 'media/card.h5p');
        $this->assertSame(sha1($this->greeting_card()), $card->get_contenthash());
    }

    /**
     * The upgrade step gives unpacked files in every context the guest user as owner, removes what core deployed
     * from them, warns about libraries, leaves other files alone and sets its savepoint; a second run changes nothing.
     */
    public function test_upgrade_step(): void {
        global $CFG, $DB;
        require_once($CFG->libdir . '/upgradelib.php');
        require_once($CFG->dirroot . '/mod/nextpool/db/upgrade.php');

        // Packages in the state before bug238: no owner, in the system and a course category context.
        [, , $system] = $this->unpacked_item();
        $category = $this->getDataGenerator()->create_category();
        [, , $incategory] = $this->unpacked_item(['contextid' => \context_coursecat::instance((int) $category->id)->id]);
        $DB->set_field('files', 'userid', null, ['component' => 'local_nextpool', 'filearea' => 'xapipackage']);
        foreach ([$system, $incategory] as $file) {
            [$h5pid] = $this->embed(get_file_storage()->get_file_by_id($file->get_id()));
            $this->assertNotEmpty($h5pid, 'Without an owner core deploys the file.');
        }
        $other = get_file_storage()->create_file_from_string(['contextid' => $system->get_contextid(),
            'component' => 'local_nextpool', 'filearea' => 'other', 'itemid' => 0, 'filepath' => '/',
            'filename' => 'card.h5p'], $this->greeting_card());
        $libraries = $DB->count_records('h5p_libraries');

        set_config('version', 2026111419, 'mod_nextpool');
        $this->expectOutputRegex('/Removed 2 H5P contents.*xAPI packages.*Check the H5P content types/s');
        $this->assertTrue(xmldb_nextpool_upgrade(2026111419));

        $this->assertSame(2026111510, (int) get_config('mod_nextpool', 'version'));
        $unpacked = $DB->get_records_select(
            'files',
            "component = 'local_nextpool' AND filearea = 'xapipackage' AND filename <> '.'"
        );
        $this->assertNotEmpty($unpacked);
        foreach ($unpacked as $record) {
            $this->assertEquals($CFG->siteguest, $record->userid);
        }
        $this->assertNull($DB->get_field('files', 'userid', ['id' => $other->get_id()]));
        $this->assertFalse($DB->record_exists('h5p', ['pathnamehash' => $system->get_pathnamehash()]));
        $this->assertFalse($DB->record_exists('h5p', ['pathnamehash' => $incategory->get_pathnamehash()]));
        $this->assertSame($libraries, $DB->count_records('h5p_libraries'), 'Libraries stay installed.');
        $this->assertTrue($DB->record_exists('upgrade_log', ['plugin' => 'mod_nextpool', 'type' => UPGRADE_LOG_NOTICE]));

        $this->setUser($this->getDataGenerator()->create_user());
        [$h5pid] = $this->embed(get_file_storage()->get_file_by_id($incategory->get_id()));
        $this->assertEmpty($h5pid, 'Core no longer shows the formerly deployed content.');

        // A second run (a resumed upgrade) changes nothing.
        $this->setAdminUser();
        $this->assertSame(0, h5p_guard::secure_area('local_nextpool', version_manager::FILEAREA_XAPIPACKAGE));
    }
}
