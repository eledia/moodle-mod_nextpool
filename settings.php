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

/**
 * Admin settings for mod_nextpool: defaults for new placements.
 *
 * @package   mod_nextpool
 * @copyright 2026 eLeDia GmbH
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

use mod_nextpool\local\rules;

if ($ADMIN->fulltree) {
    $settings->add(new admin_setting_heading(
        'mod_nextpool/defaultsheading',
        get_string('settings_defaults', 'mod_nextpool'),
        get_string('settings_defaults_desc', 'mod_nextpool')
    ));
    $settings->add(new admin_setting_configselect(
        'mod_nextpool/display',
        get_string('display', 'mod_nextpool'),
        get_string('display_desc', 'mod_nextpool'),
        rules::DISPLAY_EMBED,
        rules::get_display_menu()
    ));
    $settings->add(new \mod_nextpool\admin\setting_wholenumber(
        'mod_nextpool/frameheight',
        get_string('frameheight', 'mod_nextpool'),
        get_string('frameheight_desc', 'mod_nextpool'),
        600,
        200
    ));
    $settings->add(new admin_setting_configselect(
        'mod_nextpool/completionstatus',
        get_string('completionstatus', 'mod_nextpool'),
        get_string('completionstatus_desc', 'mod_nextpool'),
        rules::COMPLETION_COMPLETEDORPASSED,
        rules::get_completion_menu()
    ));
    $settings->add(new admin_setting_configselect(
        'mod_nextpool/grademethod',
        get_string('grademethod', 'mod_nextpool'),
        get_string('grademethod_desc', 'mod_nextpool'),
        rules::GRADE_HIGHEST,
        rules::get_grade_menu()
    ));

    $settings->add(new admin_setting_heading(
        'mod_nextpool/packageheading',
        get_string('settings_package', 'mod_nextpool'),
        ''
    ));
    // Only used when the site sets no maximum upload size (maxbytes = 0), q38.
    $settings->add(new \mod_nextpool\admin\setting_wholenumber(
        'mod_nextpool/maxunpackedsize',
        get_string('maxunpackedsize', 'mod_nextpool'),
        get_string('maxunpackedsize_desc', 'mod_nextpool'),
        \mod_nextpool\local\package::DEFAULT_MAX_UNPACKED_MB,
        0
    ));
    // Addresses of cmi5 units outside the package (q207); empty allows none.
    $settings->add(new admin_setting_configtextarea(
        'mod_nextpool/cmi5externalhosts',
        get_string('cmi5externalhosts', 'mod_nextpool'),
        get_string('cmi5externalhosts_desc', 'mod_nextpool'),
        '',
        PARAM_RAW_TRIMMED
    ));

    $settings->add(new admin_setting_heading(
        'mod_nextpool/scormheading',
        get_string('settings_scorm', 'mod_nextpool'),
        get_string('settings_scorm_desc', 'mod_nextpool')
    ));
    $settings->add(new admin_setting_configcheckbox(
        'mod_nextpool/scormenabled',
        get_string('scormenabled', 'mod_nextpool'),
        get_string('scormenabled_desc', 'mod_nextpool'),
        0
    ));
    // Checked on save (bug83).
    $settings->add(new \mod_nextpool\admin\setting_scormorigin(
        'mod_nextpool/scormorigin',
        get_string('scormorigin', 'mod_nextpool'),
        get_string('scormorigin_desc', 'mod_nextpool')
    ));
}
