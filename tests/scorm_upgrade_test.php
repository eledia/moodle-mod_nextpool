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

/**
 * Verify additive upgrades against a populated xAPI module.
 *
 * @package mod_nextpool
 * @category test
 * @copyright 2026 eLeDia GmbH
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversNothing]
final class scorm_upgrade_test extends \advanced_testcase {
    /**
     * Execute the real upgrade from the current xAPI schema in the test database only.
     * @return void
     */
    public function test_xapi_upgrade_matches_install_schema(): void {
        global $CFG, $DB;
        $this->resetAfterTest();
        $this->preventResetByRollback();
        $this->setAdminUser();
        require_once($CFG->libdir . '/upgradelib.php');
        require_once($CFG->dirroot . '/mod/nextpool/db/upgrade.php');
        $course = $this->getDataGenerator()->create_course();
        $module = $this->getDataGenerator()->create_module('nextpool', ['course' => $course->id]);
        $dbman = $DB->get_manager();
        foreach (['receipt', 'attempt', 'package'] as $suffix) {
            $dbman->drop_table(new \xmldb_table('nextpool_scorm_' . $suffix));
        }
        $table = new \xmldb_table('nextpool');
        $dbman->drop_field($table, new \xmldb_field('scormpackageid'));
        $dbman->drop_field($table, new \xmldb_field('playertype'));
        $dbman->drop_field($table, new \xmldb_field('scormgrademethod'));
        set_config('version', 2026110103, 'mod_nextpool');
        $this->assertTrue(xmldb_nextpool_upgrade(2026110103));
        $record = $DB->get_record('nextpool', ['id' => $module->id], '*', MUST_EXIST);
        $this->assertSame('xapi', $record->playertype);
        $this->assertEquals(0, $record->scormpackageid);
        $this->assertSame($module->completionstatus, $record->completionstatus);
        $schema = new \xmldb_file($CFG->dirroot . '/mod/nextpool/db/install.xml');
        $this->assertTrue($schema->loadXMLStructure());
        $this->assertEmpty($dbman->check_database_schema($schema->getStructure(), ['extratables' => false]));
        $this->assertEquals(2026111510, get_config('mod_nextpool', 'version'));
        $this->assertSame('latest', $DB->get_field('nextpool', 'scormgrademethod', ['id' => $module->id]));
    }

    /**
     * The q41 upgrade moves SCORM grade items from -100..100 to 0..maximum grade and regrades.
     * @return void
     */
    public function test_q41_upgrade_regrades_scorm_activities(): void {
        global $CFG, $DB;
        $this->resetAfterTest();
        $this->preventResetByRollback();
        require_once($CFG->libdir . '/upgradelib.php');
        require_once($CFG->dirroot . '/mod/nextpool/db/upgrade.php');
        set_config('scormenabled', 1, 'mod_nextpool');
        set_config('scormorigin', 'https://{launch}.nextpool-content.invalid', 'mod_nextpool');
        $g = $this->getDataGenerator();
        $course = $g->create_course();
        $teacher = $g->create_and_enrol($course, 'editingteacher');
        $learner = $g->create_and_enrol($course, 'student');
        $this->setUser($teacher);
        $module = $g->create_module('nextpool', ['course' => $course->id, 'playertype' => 'scorm2004', 'grade' => 50]);
        $g->get_plugin_generator('mod_nextpool')->create_scorm_package($module->id);
        $this->setUser($learner);
        $launch = \mod_nextpool\local\scorm\attempt::launch($module->id);
        $state = $launch['checkpoint'];
        $state->status = 'terminated';
        $state->result = (object) ['completionStatus' => 'completed', 'successStatus' => 'passed', 'score' => -0.4];
        \mod_nextpool\local\scorm\attempt::commit($launch['launchid'], $launch['token'], (object) [
            'packageid' => $launch['packageid'], 'revision' => 0,
            'requestid' => '11111111-1111-4111-8111-111111111111', 'checkpoint' => $state]);
        $this->setAdminUser();

        // State before q41: grade item -100..100 and the raw scaled score x 100.
        $item = \grade_item::fetch(['itemmodule' => 'nextpool', 'iteminstance' => $module->id]);
        $DB->set_field('grade_items', 'grademin', -100, ['id' => $item->id]);
        $DB->set_field('grade_items', 'grademax', 100, ['id' => $item->id]);
        $DB->insert_record('grade_grades', (object) ['itemid' => $item->id, 'userid' => $learner->id,
            'rawgrade' => -40, 'rawgrademin' => -100, 'rawgrademax' => 100, 'finalgrade' => -40]);
        $DB->get_manager()->drop_field(new \xmldb_table('nextpool'), new \xmldb_field('scormgrademethod'));
        set_config('version', 2026110700, 'mod_nextpool');

        $this->assertTrue(xmldb_nextpool_upgrade(2026110700));

        $this->assertSame('latest', $DB->get_field('nextpool', 'scormgrademethod', ['id' => $module->id]));
        $item = \grade_item::fetch(['id' => $item->id]);
        $this->assertEquals(0, $item->grademin);
        $this->assertEquals(50, $item->grademax);
        $grade = \grade_grade::fetch(['itemid' => $item->id, 'userid' => $learner->id]);
        $this->assertEquals(0, $grade->rawgrade);
        $this->assertEquals(2026111510, get_config('mod_nextpool', 'version'));
    }
    /**
     * The upstream v1 guard must stop before dropping any data, including old lab data.
     */
    public function test_populated_v1_upgrade_still_stops_without_data_loss(): void {
        global $CFG, $DB;
        $this->resetAfterTest();
        require_once($CFG->libdir . '/upgradelib.php');
        require_once($CFG->dirroot . '/mod/nextpool/db/upgrade.php');
        $course = $this->getDataGenerator()->create_course();
        $module = $this->getDataGenerator()->create_module('nextpool', ['course' => $course->id]);
        try {
            xmldb_nextpool_upgrade(2026102304);
            $this->fail('Populated pre-xAPI installations need a deliberate migration.');
        } catch (\moodle_exception $e) {
            $this->assertSame('error_upgradev1instances', $e->errorcode);
        }
        $this->assertTrue($DB->record_exists('nextpool', ['id' => $module->id]));
    }
}
