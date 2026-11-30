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
 * Behat data generator for mod_nextpool.
 *
 * @package   mod_nextpool
 * @copyright 2026 eLeDia GmbH
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class behat_mod_nextpool_generator extends behat_generator_base {
    #[\Override]
    protected function get_creatable_entities(): array {
        return [
            'xapi items' => [
                'singular' => 'xapi item',
                'datagenerator' => 'xapi_item',
                'required' => ['title'],
            ],
            'xapi versions' => [
                'singular' => 'xapi version',
                'datagenerator' => 'xapi_version',
                'required' => ['item'],
            ],
            'scorm packages' => [
                'singular' => 'scorm package',
                'datagenerator' => 'scorm_package',
                'required' => ['activity'],
            ],
            'cmi5 items' => [
                'singular' => 'cmi5 item',
                'datagenerator' => 'cmi5_item',
                'required' => ['title'],
            ],
            'launch statements' => [
                'singular' => 'launch statement',
                'datagenerator' => 'launch_statement',
                'required' => ['activity', 'user'],
            ],
        ];
    }

    /**
     * Create a published catalogue item of type xapi with the fixture package.
     * Fields: title, author (default Behat Author), license (default cc-4.0), description.
     *
     * @param array $data Row data.
     */
    protected function process_xapi_item(array $data): void {
        $item = $this->componentdatagenerator->create_xapi_item([
            'title' => $data['title'],
            'license' => $data['license'] ?? 'cc-4.0',
            'description' => $data['description'] ?? '',
        ]);
        if (!empty($data['author'])) {
            \local_nextpool\local\item_manager::update((int) $item->id, (object) [], [['name' => $data['author']]]);
        }
    }

    /**
     * Create a published catalogue item of type xapi with a cmi5 package (M09).
     * Fields: title, units (number of units, default 1; units 1 and 2 form a block when there are three or more),
     * moveon (default Completed), launchmethod (default AnyWindow), externalurl (address of an extra external unit).
     *
     * @param array $data Row data.
     */
    protected function process_cmi5_item(array $data): void {
        $count = max(1, (int) ($data['units'] ?? 1));
        $units = [];
        for ($i = 1; $i <= $count; $i++) {
            $units[] = [
                'id' => 'https://example.com/cmi5/au/' . $i,
                'title' => ['en' => 'Unit ' . $i],
                'moveOn' => $data['moveon'] ?? 'Completed',
                'launchMethod' => $data['launchmethod'] ?? 'AnyWindow',
                'block' => $count >= 3 && $i <= 2 ? 'https://example.com/cmi5/block/basics' : null,
            ];
        }
        if (!empty($data['externalurl'])) {
            $units[] = [
                'id' => 'https://example.com/cmi5/au/external',
                'title' => ['en' => 'External unit'],
                'url' => $data['externalurl'],
                'moveOn' => 'NotApplicable',
            ];
        }
        $manifest = $this->componentdatagenerator->create_cmi5_manifest($units, ['en' => $data['title']]);
        $this->componentdatagenerator->create_cmi5_item(
            ['title' => $data['title'], 'license' => 'cc-4.0'],
            $this->componentdatagenerator->create_cmi5_package($manifest)
        );
    }

    /**
     * Publish a new version of an xapi item. Fields: item (title), changelog, activityid (default: unchanged).
     *
     * @param array $data Row data.
     */
    protected function process_xapi_version(array $data): void {
        global $DB;
        $itemid = (int) $DB->get_field('local_nextpool_item', 'id', ['title' => $data['item']], MUST_EXIST);
        // Every version gets its own content: two rows in one step would otherwise build the same ZIP within one second,
        // which the catalogue refuses as identical to the latest version.
        $files = ['assets/style.css' => 'body { margin: 2rem; }', 'assets/version.txt' => uniqid('', true)];
        if (!empty($data['activityid'])) {
            $files['tincan.xml'] = $this->componentdatagenerator->create_manifest($data['activityid']);
        }
        $version = $this->componentdatagenerator->publish_xapi_version($itemid, $files);
        if (!empty($data['changelog'])) {
            $DB->set_field('local_nextpool_version', 'changelog', $data['changelog'], ['id' => $version->id]);
        }
    }

    /**
     * Start an activity for a learner and send a statement as the package would (bug142).
     * Fields: activity (name of a nextpool activity), user (username), verb (default passed), score (0-1, optional).
     *
     * Completion and grade follow through the observers of the LRS events, as with a real package.
     *
     * @param array $data Row data.
     */
    protected function process_launch_statement(array $data): void {
        global $DB;
        $instance = $DB->get_record('nextpool', ['name' => $data['activity']], 'id, course', MUST_EXIST);
        $cm = get_fast_modinfo((int) $instance->course, -1)->get_instances_of('nextpool')[(int) $instance->id];
        $userid = (int) $DB->get_field('user', 'id', ['username' => $data['user']], MUST_EXIST);
        $verb = $data['verb'] ?? 'passed';
        $result = $verb === 'passed' ? ['success' => true] : [];
        if (isset($data['score']) && $data['score'] !== '') {
            $result['score'] = ['scaled' => (float) $data['score']];
        }
        $url = \mod_nextpool\local\launcher::start($cm, $userid)->url;
        $this->componentdatagenerator->send_launch_statement($url, $verb, $result);
    }

    /**
     * Import the SCORM fixture package (two SCOs) into a SCORM activity through the real import service.
     * Fields: activity (name of a nextpool activity with player type scorm2004).
     *
     * The import checks the permission to manage the content, so it runs as the administrator.
     *
     * @param array $data Row data.
     */
    protected function process_scorm_package(array $data): void {
        global $DB, $USER;
        $instance = $DB->get_record(
            'nextpool',
            ['name' => $data['activity'], 'playertype' => 'scorm2004'],
            'id',
            MUST_EXIST
        );
        $previous = $USER;
        \core\session\manager::set_user(get_admin());
        try {
            $this->componentdatagenerator->create_scorm_package((int) $instance->id);
        } finally {
            \core\session\manager::set_user($previous);
        }
    }
}
