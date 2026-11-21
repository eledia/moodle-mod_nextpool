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

use local_nextpool\local\item_manager;
use local_nextpool\local\placement_manager;
use mod_nextpool\local\launcher;
use mod_nextpool\local\rules;
use mod_nextpool\output\view_page;

/**
 * Tests for the info page of an activity (M01).
 *
 * @package   mod_nextpool
 * @copyright 2026 eLeDia GmbH
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(view_page::class)]
final class view_page_test extends \advanced_testcase {
    /**
     * Names, roles, licence and version label are escaped exactly once (bug42).
     *
     * The licence shortname starts with "cc" so the authors are named (attribution).
     */
    public function test_values_escaped_once(): void {
        global $DB, $PAGE;
        $this->resetAfterTest();
        $this->setAdminUser();
        /** @var \mod_nextpool_generator $generator */
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_nextpool');
        $course = $this->getDataGenerator()->create_course();
        $item = $generator->create_xapi_item();
        $DB->set_field(item_manager::TABLE, 'license', 'cc-Tom & Jerry', ['id' => $item->id]);
        $DB->set_field(item_manager::AUTHOR_TABLE, 'name', "O'Brien", ['itemid' => $item->id]);
        $DB->set_field(item_manager::AUTHOR_TABLE, 'role', 'Text & images', ['itemid' => $item->id]);
        $DB->set_field('local_nextpool_version', 'label', 'Spring & summer', ['itemid' => $item->id]);
        $placement = $generator->place($item, $course);
        $cm = get_fast_modinfo($course)->get_cm((int) $placement->cmid);
        $nextpool = $DB->get_record('nextpool', ['id' => $cm->instance]);

        $page = new view_page($cm, $nextpool, launcher::get_target((int) $cm->id));
        $output = $PAGE->get_renderer('core');
        $html = $output->render_from_template('mod_nextpool/view', $page->export_for_template($output));

        $this->assertStringContainsString('O&#039;Brien', $html);
        $this->assertStringContainsString('(Text &amp; images)', $html);
        $this->assertStringContainsString('cc-Tom &amp; Jerry', $html);
        $this->assertStringContainsString(' · Spring &amp; summer', $html);
        $this->assertStringNotContainsString('&amp;#039;', $html);
        $this->assertStringNotContainsString('&amp;amp;', $html);
    }

    /**
     * Learners see the catalogue description and expected learning time, with a logical heading level.
     */
    public function test_description_and_duration_are_shown_to_learners(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_nextpool');
        $course = $this->getDataGenerator()->create_course();
        $item = $generator->create_xapi_item();
        $description = '<p>About fire prevention</p><script>alert(1)</script>';
        $DB->set_field(item_manager::TABLE, 'description', $description, ['id' => $item->id]);
        $DB->set_field(item_manager::TABLE, 'duration', 900, ['id' => $item->id]);
        $placement = $generator->place($item, $course);
        $cm = get_fast_modinfo($course)->get_cm((int) $placement->cmid);
        $DB->set_field('nextpool', 'intro', '', ['id' => $cm->instance]);
        $this->setUser($this->getDataGenerator()->create_and_enrol($course, 'student'));
        $html = $this->render($cm);
        $this->assertStringContainsString('<p>About fire prevention</p>', $html);
        $this->assertStringContainsString(format_time(900), $html);
        $this->assertStringNotContainsString('<script>alert(1)', $html);
        $this->assertStringContainsString('<h2 id="mod_nextpool-status-', $html);
    }

    /**
     * With an activity description of its own the catalogue description is not repeated: the activity header of core
     * shows the activity description already.
     */
    public function test_description_not_repeated_when_activity_has_one(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_nextpool');
        $course = $this->getDataGenerator()->create_course();
        $item = $generator->create_xapi_item();
        $DB->set_field(item_manager::TABLE, 'description', '<p>About fire prevention</p>', ['id' => $item->id]);
        $placement = $generator->place($item, $course);
        $cm = get_fast_modinfo($course)->get_cm((int) $placement->cmid);
        $DB->set_field('nextpool', 'intro', '<p>Our own introduction</p>', ['id' => $cm->instance]);
        $this->setUser($this->getDataGenerator()->create_and_enrol($course, 'student'));
        $html = $this->render($cm);
        $this->assertStringNotContainsString('About fire prevention', $html);
    }

    /**
     * Without a licence (empty or "unknown") and with "All rights reserved" the page shows a named © icon with
     * tooltip instead of a tag, also to learners; other licences stay a tag without © (task169, replaces task158).
     *
     * The stored licence is not changed (q133).
     */
    public function test_all_rights_reserved_as_icon(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        /** @var \mod_nextpool_generator $generator */
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_nextpool');
        $course = $this->getDataGenerator()->create_course();
        $item = $generator->create_xapi_item();
        $placement = $generator->place($item, $course);
        $cm = get_fast_modinfo($course)->get_cm((int) $placement->cmid);
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $label = get_string('licensevalue', 'mod_nextpool', get_string('allrightsreserved', 'core_license'));

        foreach (['unknown', '', 'allrightsreserved'] as $value) {
            $DB->set_field(item_manager::TABLE, 'license', $value, ['id' => $item->id]);
            $this->setUser($student);
            $html = $this->render($cm);
            $this->assertStringContainsString('mod_nextpool-licenseicon', $html, $value);
            $this->assertStringContainsString('fa-copyright', $html);
            $this->assertStringContainsString('title="' . s($label) . '"', $html);
            $this->assertStringContainsString('<span class="visually-hidden">' . s($label) . '</span>', $html);
            $this->assertStringContainsString(get_string('contentinfo', 'mod_nextpool'), $html);
            $this->assertStringNotContainsString('mod_nextpool-tag', $html, 'No tag for learners: neither licence nor version.');
            $this->setAdminUser();
            $html = $this->render($cm);
            $this->assertStringContainsString('mod_nextpool-licenseicon', $html);
            $this->assertStringContainsString('fa-code-branch', $html);
            $this->assertSame($value, $DB->get_field(item_manager::TABLE, 'license', ['id' => $item->id]));
        }

        $DB->set_field(item_manager::TABLE, 'license', 'cc-4.0', ['id' => $item->id]);
        $this->setUser($student);
        $html = $this->render($cm);
        $this->assertStringNotContainsString('mod_nextpool-licenseicon', $html);
        $this->assertStringNotContainsString('fa-copyright', $html);
        $this->assertStringContainsString('mod_nextpool-tag', $html);
        $this->assertStringContainsString(get_string('cc-4.0', 'core_license'), $html);
    }

    /**
     * Render the info page of an activity for the current user.
     *
     * @param \cm_info $cm Course module.
     * @return string
     */
    private function render(\cm_info $cm): string {
        global $DB, $PAGE;
        $nextpool = $DB->get_record('nextpool', ['id' => $cm->instance]);
        $page = new view_page($cm, $nextpool, launcher::get_target((int) $cm->id));
        $output = $PAGE->get_renderer('core');
        return $output->render_from_template('mod_nextpool/view', $page->export_for_template($output));
    }

    /**
     * Without content, people who manage the activity see why and where to fix it; learners do not (U-21).
     */
    public function test_unavailable_shows_remedy_to_teachers(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        /** @var \mod_nextpool_generator $generator */
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_nextpool');
        $course = $this->getDataGenerator()->create_course();
        $placement = $generator->place($generator->create_xapi_item(), $course);
        $cm = get_fast_modinfo($course)->get_cm((int) $placement->cmid);
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $general = get_string('contentunavailable', 'mod_nextpool');

        $DB->set_field(placement_manager::TABLE, 'appliedversionid', 0, ['id' => $placement->id]);
        $this->setUser($teacher);
        $html = $this->render($cm);
        $this->assertStringContainsString($general, $html);
        $this->assertStringContainsString(get_string('unavailable_versionmissing', 'mod_nextpool'), $html);
        $this->assertStringContainsString('local/nextpool/placements.php?courseid=' . $course->id, $html);
        $this->setUser($student);
        $html = $this->render($cm);
        $this->assertStringContainsString($general, $html);
        $this->assertStringNotContainsString(get_string('unavailable_versionmissing', 'mod_nextpool'), $html);
        $this->assertStringNotContainsString('placements.php', $html);
        $this->assertStringContainsString(get_string('unavailable_learner', 'mod_nextpool'), $html);

        $DB->delete_records(placement_manager::TABLE, ['id' => $placement->id]);
        $this->setUser($teacher);
        $html = $this->render($cm);
        $this->assertStringContainsString(get_string('unavailable_noplacement', 'mod_nextpool'), $html);
        $this->assertStringContainsString('local/nextpool/catalogue.php?courseid=' . $course->id, $html);
        $this->setUser($student);
        $this->assertStringNotContainsString('catalogue.php', $this->render($cm));
    }

    /**
     * In window mode the page carries the shown version for the check for a newer one (U-23).
     */
    public function test_window_mode_watches_version(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        /** @var \mod_nextpool_generator $generator */
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_nextpool');
        $course = $this->getDataGenerator()->create_course();
        $placement = $generator->place($generator->create_xapi_item(), $course);
        $cm = get_fast_modinfo($course)->get_cm((int) $placement->cmid);

        $this->setUser($this->getDataGenerator()->create_and_enrol($course, 'student'));
        $DB->set_field('nextpool', 'display', rules::DISPLAY_EMBED, ['id' => $cm->instance]);
        $this->assertStringNotContainsString('mod_nextpool-newversion-', $this->render($cm));
        $DB->set_field('nextpool', 'display', rules::DISPLAY_WINDOW, ['id' => $cm->instance]);
        $html = $this->render($cm);
        $this->assertStringContainsString('id="mod_nextpool-newversion-' . $cm->id . '"', $html);
        $this->assertStringNotContainsString('data-versionnr=', $html);
        $this->assertMatchesRegularExpression('/data-versionkey="[0-9a-f]{64}"/', $html);
    }
}
