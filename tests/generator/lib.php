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
 * Test data generator for mod_nextpool.
 *
 * @package   mod_nextpool
 * @copyright 2026 eLeDia GmbH
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Generator for Nextpool activity instances.
 *
 * @package   mod_nextpool
 * @copyright 2026 eLeDia GmbH
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class mod_nextpool_generator extends testing_module_generator {
    /**
     * Create a Nextpool instance.
     *
     * @param array|stdClass|null $record Instance overrides.
     * @param array|null $options Generator options.
     * @return stdClass The created course module record.
     */
    public function create_instance($record = null, ?array $options = null) {
        $record = (object) (array) $record;

        $defaults = \mod_nextpool\local\rules::get_defaults() + ['grade' => \mod_nextpool\local\rules::DEFAULT_GRADE];
        foreach ($defaults as $field => $value) {
            if (!isset($record->{$field})) {
                $record->{$field} = $value;
            }
        }

        return parent::create_instance($record, (array) $options);
    }

    /**
     * ZIP of the fixture package (tests/fixtures/package) with changed, added or removed files.
     *
     * @param array $files File content by path; null removes the file.
     * @return string ZIP bytes.
     */
    public function create_package(array $files = []): string {
        global $CFG;
        $dir = $CFG->dirroot . '/mod/nextpool/tests/fixtures/package';
        $content = [];
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $file) {
            $content[substr($file->getPathname(), strlen($dir) + 1)] = file_get_contents($file->getPathname());
        }
        foreach ($files as $path => $data) {
            if ($data === null) {
                unset($content[$path]);
            } else {
                $content[$path] = $data;
            }
        }
        $zippath = make_request_directory() . '/package.zip';
        $zip = new \ZipArchive();
        $zip->open($zippath, \ZipArchive::CREATE);
        foreach ($content as $path => $data) {
            $zip->addFromString($path, $data);
        }
        $zip->close();
        return (string) file_get_contents($zippath);
    }

    /**
     * tincan.xml of the fixture package with another activity id or launch file.
     *
     * @param string $activityid Activity id.
     * @param string $launch Launch path.
     * @return string
     */
    public function create_manifest(
        string $activityid = 'https://example.com/xapi/nextpool-fixture',
        string $launch = 'index.html'
    ): string {
        return '<?xml version="1.0" encoding="utf-8"?>' .
            '<tincan xmlns="http://projecttincan.com/tincan.xsd"><activities>' .
            '<activity id="' . s($activityid) . '" type="http://adlnet.gov/expapi/activities/course">' .
            '<name>Nextpool fixture package</name><launch lang="en-US">' . s($launch) . '</launch></activity>' .
            '</activities></tincan>';
    }

    /**
     * cmi5.xml for test packages (M09).
     *
     * Each unit: id, url (default index.html), moveOn, masteryScore, launchMethod, block (id of the enclosing block,
     * top-level blocks only), title (lang => text). Blocks are created in the order their ids first appear.
     *
     * @param array|null $units Units; null for one unit "index.html" with moveOn CompletedAndPassed and mastery 0.8.
     * @param array $titles Course title by language.
     * @param string $courseid Publisher id of the course.
     * @return string
     */
    public function create_cmi5_manifest(
        ?array $units = null,
        array $titles = ['en-US' => 'Nextpool cmi5 fixture'],
        string $courseid = 'https://example.com/cmi5/course'
    ): string {
        $units = $units ?? [[
            'id' => 'https://example.com/cmi5/au/1',
            'moveOn' => 'CompletedAndPassed',
            'masteryScore' => '0.8',
        ]];
        $text = function (string $element, array $texts): string {
            $xml = '<' . $element . '>';
            foreach ($texts as $lang => $value) {
                $xml .= '<langstring lang="' . s($lang) . '">' . s($value) . '</langstring>';
            }
            return $xml . '</' . $element . '>';
        };
        $unitxml = function (array $unit) use ($text): string {
            $attributes = ' id="' . s($unit['id']) . '"';
            foreach (['moveOn', 'masteryScore', 'launchMethod'] as $name) {
                if (isset($unit[$name])) {
                    $attributes .= ' ' . $name . '="' . s($unit[$name]) . '"';
                }
            }
            $title = $unit['title'] ?? ['en-US' => 'Unit ' . basename($unit['id'])];
            return '<au' . $attributes . '>' . $text('title', $title) . $text('description', $title)
                . '<url>' . s($unit['url'] ?? 'index.html') . '</url>'
                . (isset($unit['launchParameters'])
                    ? '<launchParameters>' . s($unit['launchParameters']) . '</launchParameters>' : '')
                . '</au>';
        };
        $body = '';
        $blocks = [];
        foreach ($units as $unit) {
            if (empty($unit['block'])) {
                $body .= $unitxml($unit);
                continue;
            }
            if (!isset($blocks[$unit['block']])) {
                $blocks[$unit['block']] = '';
                $body .= '{{block:' . $unit['block'] . '}}';
            }
            $blocks[$unit['block']] .= $unitxml($unit);
        }
        foreach ($blocks as $id => $content) {
            $block = '<block id="' . s($id) . '">' . $text('title', ['en-US' => 'Block ' . basename($id)])
                . $text('description', ['en-US' => 'Block ' . basename($id)]) . $content . '</block>';
            $body = str_replace('{{block:' . $id . '}}', $block, $body);
        }
        return '<?xml version="1.0" encoding="utf-8"?>'
            . '<courseStructure xmlns="https://w3id.org/xapi/profiles/cmi5/v1/CourseStructure.xsd">'
            . '<course id="' . s($courseid) . '">' . $text('title', $titles) . $text('description', $titles) . '</course>'
            . $body . '</courseStructure>';
    }

    /**
     * cmi5 test package: the fixture package with the cmi5 fixture unit as index.html, cmi5.xml instead of tincan.xml.
     *
     * @param string|null $manifest cmi5.xml; null for create_cmi5_manifest().
     * @param array $files Further changes, see create_package().
     * @return string ZIP bytes.
     */
    public function create_cmi5_package(?string $manifest = null, array $files = []): string {
        global $CFG;
        return $this->create_package($files + [
            'tincan.xml' => null,
            'cmi5.xml' => $manifest ?? $this->create_cmi5_manifest(),
            'index.html' => file_get_contents($CFG->dirroot . '/mod/nextpool/tests/fixtures/cmi5/index.html'),
        ]);
    }

    /**
     * Published catalogue item of type xapi with the fixture package as version 1.
     *
     * @param array $record Item fields.
     * @param array $files Changes to the fixture package, see create_package().
     * @return stdClass The item.
     */
    public function create_xapi_item(array $record = [], array $files = []): stdClass {
        /** @var \local_nextpool_generator $catalogue */
        $catalogue = \testing_util::get_data_generator()->get_plugin_generator('local_nextpool');
        return $catalogue->create_published_item(['type' => 'xapi'] + $record, $this->create_package($files), 'package.zip');
    }

    /**
     * Published catalogue item of type xapi with a cmi5 package (or a course structure alone) as version 1.
     *
     * @param array $record Item fields.
     * @param string|null $content ZIP or cmi5.xml bytes; null for create_cmi5_package().
     * @param string $filename File name of the version.
     * @return stdClass The item.
     */
    public function create_cmi5_item(array $record = [], ?string $content = null, string $filename = 'package.zip'): stdClass {
        /** @var \local_nextpool_generator $catalogue */
        $catalogue = \testing_util::get_data_generator()->get_plugin_generator('local_nextpool');
        return $catalogue->create_published_item(['type' => 'xapi'] + $record, $content ?? $this->create_cmi5_package(), $filename);
    }

    /**
     * Publish a new version of an xapi item.
     *
     * @param int $itemid Item id.
     * @param array $files Changes to the fixture package, see create_package().
     * @return stdClass The published version.
     */
    public function publish_xapi_version(int $itemid, array $files = []): stdClass {
        /** @var \local_nextpool_generator $catalogue */
        $catalogue = \testing_util::get_data_generator()->get_plugin_generator('local_nextpool');
        return $catalogue->publish_new_version($itemid, $this->create_package($files), 'package.zip');
    }

    /**
     * Place an item in a course as the current user.
     *
     * @param stdClass $item Item record.
     * @param stdClass $course Course record.
     * @param string $policy Update policy.
     * @param array $options Rules from the placement form.
     * @return stdClass The placement.
     */
    public function place(stdClass $item, stdClass $course, string $policy = 'auto', array $options = []): stdClass {
        return \local_nextpool\local\placement_manager::place((int) $item->id, (int) $course->id, 0, $policy, 0, $options);
    }

    /**
     * Send a statement as the launched package would, with the launch credential of a launch URL.
     *
     * Goes through the statement store with the options of the xAPI endpoint for a launch credential.
     *
     * @param \moodle_url $url Launch URL from launcher::start().
     * @param string $verb Verb, last part of an ADL verb IRI (completed, passed, failed, ...).
     * @param array $result xAPI result, e.g. ['score' => ['scaled' => 0.8], 'success' => true].
     * @param string|null $timestamp ISO 8601 timestamp, null for now.
     * @return string Statement id.
     */
    public function send_launch_statement(\moodle_url $url, string $verb, array $result = [], ?string $timestamp = null): string {
        $auth = (string) $url->get_param('auth');
        [$key] = explode(':', (string) base64_decode(substr($auth, strlen('Basic '))), 2);
        $credential = \local_eledia_lrs\api::get_launch($key);
        if (!$credential) {
            throw new \coding_exception('Launch credential is not active');
        }
        $statement = [
            'actor' => json_decode((string) $url->get_param('actor'), true),
            'verb' => ['id' => 'http://adlnet.gov/expapi/verbs/' . $verb],
            'object' => ['objectType' => 'Activity', 'id' => (string) $url->get_param('activity_id')],
            'context' => ['registration' => (string) $url->get_param('registration')],
        ];
        if ($result) {
            $statement['result'] = $result;
        }
        if ($timestamp !== null) {
            $statement['timestamp'] = $timestamp;
        }
        [$id] = \local_eledia_lrs\local\statement_store::store(
            [$statement],
            ['credential' => $credential, 'restrictuserid' => (int) $credential->userid]
        );
        return $id;
    }

    /**
     * Launch a cmi5 unit, fetch its credential and send one session: initialized, the given results, terminated (M09).
     *
     * @param \cm_info $cm Activity.
     * @param int $userid Learner.
     * @param string $unitid Publisher id of the unit.
     * @param array $results Verb (completed, passed, failed) => scaled score or null.
     * @return \stdClass The launch, see mod_nextpool\local\cmi5\launcher::start().
     */
    public function send_cmi5_session(\cm_info $cm, int $userid, string $unitid, array $results): \stdClass {
        static $tick = 0;
        $launch = \mod_nextpool\local\cmi5\launcher::start($cm, $userid, \mod_nextpool\local\cmi5\course_structure::hash($unitid));
        $fetch = (string) $launch->url->get_param('fetch');
        $code = substr($fetch, strrpos($fetch, '/') + 1);
        $auth = 'Basic ' . \local_eledia_lrs\local\endpoint\fetch::handle('POST', '/' . $code)->decoded()['auth-token'];
        $statements = [];
        foreach (array_merge(['initialized' => null], $results, ['terminated' => null]) as $verb => $scaled) {
            $tick++;
            $category = [['id' => 'https://w3id.org/xapi/cmi5/context/categories/cmi5']];
            $result = match ($verb) {
                'completed' => ['completion' => true, 'duration' => 'PT10S'],
                'passed', 'failed' => ['success' => $verb === 'passed', 'duration' => 'PT10S']
                    + ($scaled === null ? [] : ['score' => ['scaled' => $scaled]]),
                'terminated' => ['duration' => 'PT20S'],
                default => null,
            };
            if (isset($result['success']) || isset($result['completion'])) {
                $category[] = ['id' => 'https://w3id.org/xapi/cmi5/context/categories/moveon'];
            }
            $statements[] = [
                'id' => \core\uuid::generate(),
                'actor' => json_decode($launch->url->get_param('actor'), true),
                'verb' => ['id' => 'http://adlnet.gov/expapi/verbs/' . $verb],
                'object' => ['id' => $launch->url->get_param('activityId')],
                'context' => [
                    'registration' => $launch->url->get_param('registration'),
                    'contextActivities' => ['category' => $category],
                    'extensions' => ['https://w3id.org/xapi/cmi5/context/extensions/sessionid' => $launch->session],
                ],
                'timestamp' => gmdate('Y-m-d\TH:i:s', time() + $tick) . 'Z',
            ] + ($result === null ? [] : ['result' => $result]);
        }
        $headers = ['X-Experience-API-Version' => '1.0.3', 'Content-Type' => 'application/json', 'Authorization' => $auth];
        $response = \local_eledia_lrs\local\endpoint\controller::handle(
            new \local_eledia_lrs\local\endpoint\request('POST', '/statements', [], $headers, json_encode($statements))
        );
        if ($response->status !== 200) {
            throw new \coding_exception('cmi5 statements rejected: ' . $response->body);
        }
        return $launch;
    }

    /**
     * Void a statement with the launch credential of a launch URL.
     *
     * @param \moodle_url $url Launch URL from launcher::start().
     * @param string $statementid Id of the statement to void.
     * @return string Id of the voiding statement.
     */
    public function void_launch_statement(\moodle_url $url, string $statementid): string {
        $auth = (string) $url->get_param('auth');
        [$key] = explode(':', (string) base64_decode(substr($auth, strlen('Basic '))), 2);
        $credential = \local_eledia_lrs\api::get_launch($key);
        [$id] = \local_eledia_lrs\local\statement_store::store([[
            'actor' => json_decode((string) $url->get_param('actor'), true),
            'verb' => ['id' => 'http://adlnet.gov/expapi/verbs/voided'],
            'object' => ['objectType' => 'StatementRef', 'id' => $statementid],
        ]], ['credential' => $credential, 'restrictuserid' => (int) $credential->userid]);
        return $id;
    }
    /**
     * Create a valid synthetic package through the real import service.
     * @param int $instance Instance id.
     * @param array $extra Additional archive entries.
     * @param string|null $manifest Alternative manifest.
     * @return \stdClass
     */
    public function create_scorm_package(int $instance, array $extra = [], ?string $manifest = null): \stdClass {
        global $USER;
        $manifest = $manifest ?? file_get_contents(__DIR__ . '/../fixtures/scorm/imsmanifest.xml');
        $path = make_request_directory() . '/fixture.zip';
        $zip = new \ZipArchive();
        $zip->open($path, \ZipArchive::CREATE);
        foreach (['imsmanifest.xml' => $manifest, 'a.html' => '<p>A</p>', 'b.html' => '<p>B</p>'] + $extra as $name => $body) {
            $zip->addFromString($name, $body);
        }
        $zip->close();
        $source = get_file_storage()->create_file_from_pathname([
            'contextid' => \core\context\user::instance($USER->id)->id, 'component' => 'user',
            'filearea' => 'draft', 'itemid' => file_get_unused_draft_itemid(), 'filepath' => '/', 'filename' => 'fixture.zip',
        ], $path);
        return \mod_nextpool\local\scorm\package::import($instance, $source);
    }
}
