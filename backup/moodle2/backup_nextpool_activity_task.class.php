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
 * Backup task for mod_nextpool.
 *
 * @package   mod_nextpool
 * @copyright 2026 eLeDia GmbH
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

require_once($CFG->dirroot . '/mod/nextpool/backup/moodle2/backup_nextpool_stepslib.php');

/**
 * Backup task that provides the steps to back up a Nextpool activity.
 *
 * @package   mod_nextpool
 * @copyright 2026 eLeDia GmbH
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class backup_nextpool_activity_task extends backup_activity_task {
    #[\Override]
    protected function define_my_settings() {
    }

    /**
     * Define the backup steps.
     *
     * @return void
     */
    protected function define_my_steps() {
        $this->add_step(new backup_nextpool_activity_structure_step('nextpool_structure', 'nextpool.xml'));
    }

    /**
     * Encode absolute links to Nextpool views so they survive restore.
     *
     * @param string $content Content possibly containing links.
     * @return string
     */
    public static function encode_content_links($content) {
        global $CFG;
        $base = preg_quote($CFG->wwwroot, '#');

        // Link to the course index of Nextpool activities.
        $content = preg_replace(
            '#(' . $base . '/mod/nextpool/index\.php\?id=)([0-9]+)#',
            '$@NEXTPOOLINDEX*$2@$',
            $content
        );
        // Link to a Nextpool view.
        $content = preg_replace(
            '#(' . $base . '/mod/nextpool/view\.php\?id=)([0-9]+)#',
            '$@NEXTPOOLVIEWBYID*$2@$',
            $content
        );

        return $content;
    }
}
