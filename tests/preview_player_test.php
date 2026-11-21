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
use local_nextpool\local\version_manager;
use mod_nextpool\local\launcher;
use mod_nextpool\local\preview\delivery;
use mod_nextpool\local\preview\receiver;
use mod_nextpool\local\preview\scorm;
use mod_nextpool\local\preview\token;

/**
 * Stateless catalogue preview: capabilities, delivery, no-op xAPI and SCORM (F16 task203/task207).
 *
 * @package   mod_nextpool
 * @copyright 2026 eLeDia GmbH
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(token::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(receiver::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(delivery::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(scorm::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(launcher::class)]
final class preview_player_test extends \advanced_testcase {
    /** @var \stdClass Course. */
    private \stdClass $course;
    /** @var \stdClass Teacher. */
    private \stdClass $teacher;
    /** @var \stdClass xAPI item. */
    private \stdClass $item;
    /** @var \stdClass Published version. */
    private \stdClass $version;
    /** @var \mod_nextpool_generator Generator. */
    private \mod_nextpool_generator $generator;

    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->generator = $this->getDataGenerator()->get_plugin_generator('mod_nextpool');
        $this->course = $this->getDataGenerator()->create_course(['enablecompletion' => 1]);
        $this->item = $this->generator->create_xapi_item();
        $this->version = version_manager::get((int) $this->item->currentversionid);
        $this->teacher = $this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher');
        $this->setUser($this->teacher);
    }

    /**
     * Tokens are anonymous, version-bound, tamper-proof and respect the session lifetime (test212).
     */
    public function test_token_signature_expiry_and_anonymity(): void {
        global $CFG;
        $CFG->sessiontimeout = 42;
        $before = time();
        $value = token::issue($this->item, $this->version, $this->course->id);
        $payload = token::verify($value);
        $this->assertEquals($this->version->id, $payload['versionid']);
        $this->assertEquals($this->course->id, $payload['courseid']);
        $this->assertGreaterThanOrEqual($before + 42, $payload['expires']);
        $this->assertLessThanOrEqual(time() + 42, $payload['expires']);
        $this->assertArrayNotHasKey('userid', $payload);
        $this->assertMatchesRegularExpression('/^[0-9a-f]{32}$/', $payload['nonce']);
        [$encoded, $signature] = explode('.', $value);
        $changed = $payload;
        $changed['courseid']++;
        $tampered = rtrim(strtr(base64_encode(json_encode($changed)), '+/', '-_'), '=') . '.' . $signature;
        $this->assertNull(token::verify($tampered));
        $changed = $payload;
        $changed['expires'] = time() - 1;
        $expired = rtrim(strtr(base64_encode(json_encode($changed)), '+/', '-_'), '=');
        $expired .= '.' . hash_hmac('sha256', $expired, get_config('mod_nextpool', 'previewsecret'));
        $this->assertNull(token::verify($expired));
        set_config('previewsecret', 'a different site secret', 'mod_nextpool');
        $this->assertNull(token::verify($value));
        $this->assertNull(token::verify('not-a-token'));
    }

    /**
     * A participant cannot mint a capability for content they cannot preview (F16.AC08).
     */
    public function test_participant_cannot_issue_token(): void {
        $this->setUser($this->getDataGenerator()->create_and_enrol($this->course, 'student'));
        $this->expectException(\required_capability_exception::class);
        token::issue($this->item, $this->version, $this->course->id);
    }

    /**
     * Package URLs carry an anonymous actor and resolve only inside the signed version (test213).
     */
    public function test_delivery_is_bound_to_version_and_safe_paths(): void {
        $url = delivery::launch($this->item, $this->version, $this->course->id);
        $value = explode('/preview_content.php/', strtok($url->out(false), '?'))[1];
        $value = explode('/', $value)[0];
        $this->assertSame('preview', json_decode($url->get_param('actor'), true)['account']['name']);
        $this->assertSame('Basic ' . base64_encode('preview:preview'), $url->get_param('auth'));
        $this->assertStringContainsString('/preview_lrs.php/' . $value . '/', $url->get_param('endpoint'));
        $this->assertNotNull(delivery::find_file($value, 'index.html'));
        $this->assertNull(delivery::find_file($value, '../index.html'));
        $this->assertNull(delivery::find_file($value, 'index.html/'));
        $this->assertNull(delivery::find_file('bad', 'index.html'));
        $oldfile = delivery::find_file($value, 'index.html')->get_content();
        $this->setAdminUser();
        $this->generator->publish_xapi_version($this->item->id, ['index.html' => '<h1>New version</h1>']);
        $this->assertSame($oldfile, delivery::find_file($value, 'index.html')->get_content());
    }

    /**
     * Runtime scripts preserve the doctype and precede every package script (F16 p176-j/k).
     */
    public function test_html_preserves_document_and_adds_preview_controls(): void {
        $html = '<!doctype html><html><head><script>packageCode()</script></head><body></body></html>';
        $prepared = delivery::prepare_html($html);
        $this->assertStringStartsWith('<!doctype html><html><head>', $prepared);
        $this->assertLessThan(strpos($prepared, 'packageCode()'), strpos($prepared, 'sandbox compatibility'));
        $this->assertLessThan(strpos($prepared, 'packageCode()'), strpos($prepared, 'local_nextpool_preview'));
        $this->assertStringContainsString('e.source===parent', $prepared);
        $this->assertStringContainsString('e.defaultPrevented', $prepared);
        $this->assertStringNotContainsString('Scorm12API', $prepared);
        $scorm = delivery::prepare_html($html, true);
        $this->assertStringContainsString('new Scorm12API', $scorm);
        $this->assertStringContainsString('new Scorm2004API', $scorm);
        $this->assertStringContainsString('lmsCommitUrl:false,autocommit:false', $scorm);
    }

    /**
     * Methods match the no-op xAPI contract, including state always starting empty (test217).
     *
     * @param string $method HTTP method.
     * @param string $resource Resource.
     * @param array $params Query.
     * @param string $body Request body.
     * @param string $version Version header.
     * @param int $expected Expected status.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('receiver_provider')]
    public function test_receiver_contract(
        string $method,
        string $resource,
        array $params,
        string $body,
        string $version,
        int $expected
    ): void {
        [$status, $response, $headers] = receiver::dispatch($method, $resource, $params, $body, $version);
        $this->assertSame($expected, $status);
        $this->assertSame('no-store', $headers['Cache-Control']);
        $this->assertSame('*', $headers['Access-Control-Allow-Origin']);
        $this->assertSame('1.0.3', $headers['X-Experience-API-Version']);
        if ($status === 204) {
            $this->assertSame('', $response);
        }
    }

    /**
     * Resource and method cases, including rejection paths.
     *
     * @return array
     */
    public static function receiver_provider(): array {
        return [
            'about' => ['GET', 'about', [], '', '', 200],
            'head' => ['HEAD', 'about', [], '', '', 200],
            'options' => ['OPTIONS', 'activities/state', [], '', '', 204],
            'statement post' => ['POST', 'statements', [], '{"verb":{"id":"https://example.org/verb"}}', '1.0.3', 200],
            'statement batch' => ['POST', 'statements', [], '[{"id":"12345678-1234-1234-1234-123456789abc"}]', '1.0.3', 200],
            'statement put' => ['PUT', 'statements', ['statementId' => 'id'], '{"verb":{}}', '1.0.3', 204],
            'read all' => ['GET', 'statements', [], '', '1.0.3', 200],
            'read one' => ['GET', 'statements', ['statementId' => 'id'], '', '1.0.3', 404],
            'write state' => ['PUT', 'activities/state', [], '{"position":4}', '1.0.3', 204],
            'append state' => ['POST', 'activities/state', [], '{"position":4}', '1.0.3', 204],
            'delete state' => ['DELETE', 'activities/state', [], '', '1.0.3', 204],
            'read state' => ['GET', 'activities/state', ['stateId' => 'position'], '', '1.0.3', 404],
            'list states' => ['GET', 'activities/state', [], '', '1.0.3', 200],
            'activity definition' => ['GET', 'activities', ['activityId' => 'https://example.org/activity'], '', '1.0.3', 200],
            'person' => ['GET', 'agents', [
                'agent' => '{"account":{"homePage":"https://example.org","name":"preview"}}',
            ], '', '1.0.3', 200],
            'activity profile absent' => ['GET', 'activities/profile', [], '', '1.0.3', 404],
            'agent profile absent' => ['GET', 'agents/profile', [], '', '1.0.3', 404],
            'version missing' => ['GET', 'statements', [], '', '', 400],
            'version invalid' => ['GET', 'statements', [], '', '2.0.0', 400],
            'malformed json' => ['POST', 'statements', [], '{broken', '1.0.3', 400],
            'scalar json' => ['POST', 'statements', [], '42', '1.0.3', 400],
            'body limit' => ['PUT', 'activities/state', [], str_repeat('x', receiver::MAX_BODY + 1), '1.0.3', 400],
        ];
    }

    /**
     * Statement IDs are echoed/generated, and discarded state never becomes readable.
     */
    public function test_receiver_ids_and_empty_state(): void {
        [$status, $json] = receiver::dispatch(
            'POST',
            'statements',
            [],
            '[{"id":"12345678-1234-1234-1234-123456789abc"},{"verb":{}}]',
            '1.0.3'
        );
        $this->assertSame(200, $status);
        $ids = json_decode($json, true);
        $this->assertSame('12345678-1234-1234-1234-123456789abc', $ids[0]);
        $this->assertMatchesRegularExpression('/^[0-9a-f-]{36}$/', $ids[1]);
        $this->assertSame(204, receiver::dispatch('PUT', 'activities/state', ['stateId' => 'bookmark'], '{"page":4}', '1.0.3')[0]);
        $this->assertSame(404, receiver::dispatch('GET', 'activities/state', ['stateId' => 'bookmark'], '', '1.0.3')[0]);
        $this->assertSame('[]', receiver::dispatch('GET', 'activities/state', [], '', '1.0.3')[1]);
    }

    /**
     * Preview requests cannot write learning data or change a course launch (test215/test216/test218).
     */
    public function test_preview_does_not_create_or_change_learning_records(): void {
        global $DB;
        $this->setAdminUser();
        $placement = $this->generator->place($this->item, $this->course);
        $learner = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $this->setUser($learner);
        $launch = launcher::start(get_fast_modinfo($this->course)->get_cm($placement->cmid), $learner->id);
        $this->generator->send_launch_statement($launch->url, 'completed', ['completion' => true]);
        $state = new \local_eledia_lrs\local\endpoint\request('PUT', '/activities/state', [
            'activityId' => $launch->url->get_param('activity_id'), 'agent' => $launch->url->get_param('actor'),
            'registration' => $launch->url->get_param('registration'), 'stateId' => 'bookmark',
        ], ['Authorization' => $launch->url->get_param('auth'), 'X-Experience-API-Version' => '1.0.3',
            'Content-Type' => 'application/json'], '{"page":4}');
        $this->assertSame(204, \local_eledia_lrs\local\endpoint\controller::handle($state)->status);
        $tables = [
            'local_eledia_lrs_statement', 'local_eledia_lrs_credential', 'local_eledia_lrs_progress',
            'local_eledia_lrs_actor', 'local_eledia_lrs_reg', 'local_eledia_lrs_statequota', 'local_eledia_lrs_mention',
            'xapi_states', 'course_modules',
            'course_modules_completion', 'grade_grades', 'h5pactivity_attempts', 'scorm_scoes_value', 'quiz_attempts',
        ];
        $tables = array_intersect($tables, $DB->get_tables());
        $before = [];
        foreach ($tables as $table) {
            $before[$table] = $DB->get_records($table, null, 'id');
        }
        $this->setUser($this->teacher);
        $events = $this->redirectEvents();
        $preview = delivery::launch($this->item, $this->version, $this->course->id);
        foreach (self::receiver_provider() as [$method, $resource, $params, $body, $version]) {
            receiver::dispatch($method, $resource, $params, $body, $version);
        }
        $this->assertSame([], $events->get_events(), 'Preview backend emits no learner or launch events');
        $events->close();
        foreach ($tables as $table) {
            $this->assertEquals($before[$table], $DB->get_records($table, null, 'id'), $table . ' unchanged');
        }
        $value = explode('/', explode('/preview_content.php/', strtok($preview->out(false), '?'))[1])[0];
        $request = new \local_eledia_lrs\local\endpoint\request('GET', '/statements', [], [
            'Authorization' => 'Basic ' . base64_encode($value . ':preview'), 'X-Experience-API-Version' => '1.0.3',
        ]);
        $this->assertSame(401, \local_eledia_lrs\local\endpoint\controller::handle($request)->status);
        [$launchkey] = explode(':', base64_decode(substr($launch->url->get_param('auth'), 6)), 2);
        $this->assertNull(delivery::resolve($launchkey));
    }

    /**
     * A real SCORM package previews without Moodle SCO, attempt or track rows (test227).
     */
    public function test_scorm_preview_extracts_local_scos_without_attempts(): void {
        global $CFG, $DB;
        $this->setAdminUser();
        $generator = $this->getDataGenerator()->get_plugin_generator('local_nextpool');
        $item = $generator->create_published_item(
            ['type' => 'scorm'],
            file_get_contents($CFG->dirroot . '/mod/scorm/tests/packages/singlescobasic.zip'),
            'lesson.zip'
        );
        $version = version_manager::get($item->currentversionid);
        $this->setUser($this->teacher);
        $before = [$DB->count_records('scorm'), $DB->count_records('scorm_scoes'), $DB->count_records('scorm_scoes_value')];
        $preview = scorm::get_preview($item, $version, $this->course->id);
        $this->assertSame('frame', $preview->kind);
        $valuepath = explode('/preview_content.php/', strtok($preview->url, '?'))[1];
        [$value, $path] = explode('/', $valuepath, 2);
        $this->assertNotNull(delivery::find_file($value, rawurldecode($path)));
        $this->assertNull(delivery::find_file($value, '../imsmanifest.xml'));
        $this->assertSame($before, [
            $DB->count_records('scorm'), $DB->count_records('scorm_scoes'), $DB->count_records('scorm_scoes_value'),
        ]);
    }

    /**
     * Multi-SCO selection follows the default organization, ignoring assets and external launches (q178).
     */
    public function test_scorm_manifest_selects_local_scos(): void {
        $xml = '<manifest xmlns:adlcp="http://www.adlnet.org/xsd/adlcp_rootv1p2"><organizations default="main">'
            . '<organization identifier="other"><item identifierref="external"/></organization>'
            . '<organization identifier="main"><item identifier="one" identifierref="a"><title>First</title></item>'
            . '<item identifier="two" identifierref="b"><title>Second</title></item></organization></organizations>'
            . '<resources><resource identifier="a" href="a/index.html?start=1" adlcp:scormtype="sco"/>'
            . '<resource identifier="b" href="b.html" adlcp:scormtype="sco"/>'
            . '<resource identifier="external" href="https://example.org" adlcp:scormtype="sco"/></resources></manifest>';
        $this->assertSame([
            ['title' => 'First', 'launch' => 'a/index.html?start=1'], ['title' => 'Second', 'launch' => 'b.html'],
        ], scorm::read_manifest($xml));
    }
    /**
     * Malicious archive entries are rejected before any file is extracted.
     *
     * @param string $entry Entry path.
     * @param bool $symlink Whether this entry is a Unix symlink.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('unsafe_archive_provider')]
    public function test_scorm_rejects_unsafe_archive_before_writing(string $entry, bool $symlink): void {
        global $CFG;
        $this->setAdminUser();
        $file = make_request_directory() . '/unsafe.zip';
        copy($CFG->dirroot . '/mod/scorm/tests/packages/singlescobasic.zip', $file);
        $zip = new \ZipArchive();
        $zip->open($file);
        $zip->addFromString($entry, 'unsafe');
        if ($symlink) {
            $zip->setExternalAttributesName($entry, \ZipArchive::OPSYS_UNIX, 0120777 << 16);
        }
        $zip->close();
        $generator = $this->getDataGenerator()->get_plugin_generator('local_nextpool');
        $item = $generator->create_published_item(['type' => 'scorm'], file_get_contents($file), 'unsafe.zip');
        $version = version_manager::get($item->currentversionid);
        try {
            scorm::extract($item, $version);
            $this->fail('Unsafe archive accepted');
        } catch (\moodle_exception $e) {
            $this->assertSame('previewunavailable', $e->errorcode);
        }
        $this->assertEmpty(get_file_storage()->get_area_files(
            $item->contextid,
            'local_nextpool',
            scorm::FILEAREA,
            $version->id,
            'id',
            false
        ));
    }

    /**
     * Entries outside the archive, and links, must never be delivered.
     *
     * @return array
     */
    public static function unsafe_archive_provider(): array {
        return ['traversal' => ['../outside.txt', false], 'absolute' => ['/outside.txt', false],
            'symlink' => ['link.txt', true]];
    }

    /**
     * Entity declarations are never processed in a SCORM preview manifest.
     */
    public function test_scorm_rejects_entity_declarations(): void {
        $this->expectException(\moodle_exception::class);
        $this->expectExceptionMessage(get_string('previewunavailable', 'local_nextpool'));
        scorm::read_manifest('<!DOCTYPE manifest [<!ENTITY external SYSTEM "file:///etc/passwd">]><manifest/>');
    }
}
