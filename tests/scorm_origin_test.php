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

use mod_nextpool\admin\setting_scormorigin;
use mod_nextpool\local\scorm\delivery;

/**
 * Tests for SCORM launches without a valid content origin: setting checked on save, notice instead of start (bug83).
 *
 * @package   mod_nextpool
 * @copyright 2026 eLeDia GmbH
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(setting_scormorigin::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(delivery::class)]
final class scorm_origin_test extends \advanced_testcase {
    /**
     * Templates and the reason they are not usable.
     *
     * @return array
     */
    public static function template_provider(): array {
        return [
            'valid' => ['https://{launch}.nextpool-content.invalid', null],
            'valid, deeper' => ['https://{launch}.scorm.learning-content.example', null],
            'empty' => ['', 'content-origin'],
            'http' => ['http://{launch}.nextpool-content.invalid', 'content-origin'],
            'no wildcard' => ['https://content.nextpool-content.invalid', 'content-origin'],
            'wildcard not first' => ['https://x.{launch}.nextpool-content.invalid', 'content-origin'],
            'with path' => ['https://{launch}.nextpool-content.invalid/scorm', 'content-origin'],
            'with port' => ['https://{launch}.nextpool-content.invalid:8443', 'content-origin'],
            'trailing slash' => ['https://{launch}.nextpool-content.invalid/', 'content-origin'],
            'upper case' => ['https://{launch}.Nextpool-Content.invalid', 'content-origin'],
            'same domain as Moodle' => ['https://{launch}.example.com', 'content-domain'],
            'subdomain of Moodle' => ['https://{launch}.content.example.com', 'content-domain'],
        ];
    }

    /**
     * The template check accepts only HTTPS origins with the wildcard host on a separate domain.
     *
     * @param string $template Template.
     * @param string|null $problem Expected reason, null if usable.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('template_provider')]
    public function test_template_problem(string $template, ?string $problem): void {
        global $CFG;
        $this->resetAfterTest();
        $CFG->wwwroot = 'https://www.example.com';
        $this->assertSame($problem, delivery::template_problem($template));
        set_config('scormorigin', $template, 'mod_nextpool');
        $this->assertSame($problem === null, delivery::is_configured());
    }

    /**
     * The setting refuses unusable templates with a reason on save; empty is allowed.
     */
    public function test_setting_validate(): void {
        global $CFG;
        $this->resetAfterTest();
        $CFG->wwwroot = 'https://www.example.com';
        $setting = new setting_scormorigin('mod_nextpool/scormorigin', 'Origin', '');

        $this->assertTrue($setting->validate(''));
        $this->assertTrue($setting->validate('https://{launch}.nextpool-content.invalid'));
        $this->assertSame(
            get_string('scormorigin_invalid_contentorigin', 'mod_nextpool'),
            $setting->validate('https://nextpool-content.invalid')
        );
        $this->assertSame(
            get_string('scormorigin_invalid_contentdomain', 'mod_nextpool'),
            $setting->validate('https://{launch}.example.com')
        );
        $CFG->sessioncookiedomain = 'nextpool-content.invalid';
        $this->assertSame(
            get_string('scormorigin_invalid_contentcookiedomain', 'mod_nextpool'),
            $setting->validate('https://{launch}.nextpool-content.invalid')
        );

        // Saving through the admin setting keeps the old value when the new one is refused.
        unset($CFG->sessioncookiedomain);
        $this->assertSame('', $setting->write_setting('https://{launch}.nextpool-content.invalid'));
        $this->assertNotSame('', $setting->write_setting('http://{launch}.other.invalid'));
        $this->assertSame('https://{launch}.nextpool-content.invalid', get_config('mod_nextpool', 'scormorigin'));
    }

    /**
     * Without a valid origin learners read "not available yet"; teachers read why, with a link to the setting.
     */
    public function test_origin_notice(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $learner = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $module = $this->getDataGenerator()->create_module('nextpool', ['course' => $course->id, 'playertype' => 'scorm2004']);
        $context = \context_module::instance((int) $module->cmid);

        $this->setUser($learner);
        $notice = delivery::origin_notice($context);
        $this->assertStringContainsString(get_string('scorm_notavailable', 'mod_nextpool'), $notice);
        $this->assertStringNotContainsString('modsettingnextpool', $notice);

        $this->setUser($teacher);
        $notice = delivery::origin_notice($context);
        $this->assertStringContainsString('section=modsettingnextpool', $notice);
        $this->assertStringContainsString(get_string('scormorigin', 'mod_nextpool'), $notice);
        $this->assertStringNotContainsString(get_string('scorm_notavailable', 'mod_nextpool'), $notice);
    }
}
