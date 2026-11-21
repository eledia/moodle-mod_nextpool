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

use mod_nextpool\local\scorm\attempt;
use mod_nextpool\local\scorm\delivery;
use mod_nextpool\local\scorm\guard;
use mod_nextpool\local\scorm\manifest;
use mod_nextpool\local\scorm\package;

/**
 * Task37 import, checkpoint and access rejection paths (M05.AC01/02/04/05/07/08).
 *
 * @package mod_nextpool
 * @category test
 * @copyright 2026 eLeDia GmbH
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_nextpool\local\scorm\attempt::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_nextpool\local\scorm\delivery::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_nextpool\local\scorm\guard::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_nextpool\local\scorm\manifest::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_nextpool\local\scorm\package::class)]
final class scorm_test extends \advanced_testcase {
    /** @var \stdClass Test course. */
    private $course;
    /** @var \stdClass Activity. */
    private $module;
    /** @var \stdClass Enrolled teacher. */
    private $teacher;
    /** @var \stdClass Enrolled learner. */
    private $learner;
    /** @var \stdClass Imported package. */
    private $package;

    /**
     * Set up real course users and import through the public service.
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        set_config('scormenabled', 1, 'mod_nextpool');
        set_config('scormorigin', 'https://{launch}.nextpool-content.invalid', 'mod_nextpool');
        $generator = $this->getDataGenerator();
        $this->course = $generator->create_course();
        $this->teacher = $generator->create_user();
        $this->learner = $generator->create_user();
        $generator->enrol_user($this->teacher->id, $this->course->id, 'editingteacher');
        $generator->enrol_user($this->learner->id, $this->course->id, 'student');
        $this->setUser($this->teacher);
        $this->module = $generator->create_module('nextpool', ['course' => $this->course->id, 'playertype' => 'scorm2004']);
        $this->package = $generator->get_plugin_generator('mod_nextpool')->create_scorm_package($this->module->id);
        $this->setUser($this->learner);
    }

    /**
     * A complete checkpoint with package-local identifiers.
     * @param array $launch Launch response.
     * @param int $revision Expected revision.
     * @return \stdClass
     */
    private function request(array $launch, int $revision = 0): \stdClass {
        return (object) ['requestid' => '11111111-1111-4111-8111-' . sprintf('%012d', $revision),
            'revision' => $revision, 'packageid' => $launch['packageid'],
            'checkpoint' => (object) ['scos' => (object) ['a' => (object) ['location' => 'page2', 'suspend_data' => 'state']],
                'sequencing' => (object) ['version' => '1.0'], 'activity' => 'a', 'status' => 'active', 'transition' => null]];
    }

    /**
     * Diagnostic rejection reasons are available to developers without becoming learner-facing text.
     */
    public function test_rejection_reason_is_not_part_of_learner_message(): void {
        try {
            guard::reject('internal-diagnostic-code');
            $this->fail('The request must be rejected.');
        } catch (\moodle_exception $e) {
            $this->assertNull($e->a);
            $this->assertSame('internal-diagnostic-code', $e->debuginfo);
            // Moodle deliberately appends debug info to getMessage() during PHPUnit.
            $message = get_string($e->errorcode, $e->module, $e->a);
            $this->assertStringNotContainsString('internal-diagnostic-code', $message);
        }
    }

    /**
     * Imported versions are immutable and existing attempts remain bound.
     * @return void
     */
    public function test_import_update_keeps_old_attempt_package(): void {
        $launch = attempt::launch($this->module->id);
        $this->setUser($this->teacher);
        $new = $this->getDataGenerator()->get_plugin_generator('mod_nextpool')->create_scorm_package(
            $this->module->id,
            ['new.txt' => 'version 2']
        );
        $this->setUser($this->learner);
        $resumed = attempt::launch($this->module->id, $launch['attemptid']);
        $next = attempt::launch($this->module->id);
        $this->assertSame((int) $this->package->id, $resumed['packageid']);
        $this->assertSame((int) $new->id, $next['packageid']);
    }

    /**
     * Imports are numbered per activity for the notice after an import (bug90).
     * @return void
     */
    public function test_version_number(): void {
        $this->assertSame(1, package::version_number((int) $this->module->id, (int) $this->package->id));
        $this->setUser($this->teacher);
        $new = $this->getDataGenerator()->get_plugin_generator('mod_nextpool')->create_scorm_package(
            $this->module->id,
            ['new.txt' => 'version 2']
        );
        $this->assertSame(2, package::version_number((int) $this->module->id, (int) $new->id));
        $this->assertSame(1, package::version_number((int) $this->module->id, (int) $this->package->id));
        $this->assertSame(0, package::version_number((int) $this->module->id + 1000, (int) $new->id));
    }

    /**
     * A durable acknowledgement can be replayed without overwriting newer state.
     * @return void
     */
    public function test_replay_after_later_commit_does_not_rewrite_state(): void {
        global $DB;
        $launch = attempt::launch($this->module->id);
        $one = $this->request($launch);
        $ack = attempt::commit($launch['launchid'], $launch['token'], $one);
        $two = $this->request($launch, 1);
        $two->checkpoint->scos->a->location = 'page3';
        attempt::commit($launch['launchid'], $launch['token'], $two);
        $this->assertSame($ack, attempt::commit($launch['launchid'], $launch['token'], $one));
        $row = $DB->get_record('nextpool_scorm_attempt', ['id' => $launch['attemptid']]);
        $this->assertSame(2, (int) $row->revision);
        $this->assertSame('page3', json_decode($row->checkpoint)->scos->a->location);
        $this->assertSame(2, $DB->count_records('nextpool_scorm_receipt'));
    }

    /**
     * A reused request id cannot change its payload.
     * @return void
     */
    public function test_changed_replay_is_rejected(): void {
        $launch = attempt::launch($this->module->id);
        $request = $this->request($launch);
        attempt::commit($launch['launchid'], $launch['token'], $request);
        $request->checkpoint->scos->a->location = 'tampered';
        $this->expectExceptionMessage('request-reused');
        attempt::commit($launch['launchid'], $launch['token'], $request);
    }

    /**
     * Old revisions cannot overwrite a newer checkpoint.
     * @return void
     */
    public function test_stale_revision_is_rejected(): void {
        $launch = attempt::launch($this->module->id);
        $request = $this->request($launch);
        attempt::commit($launch['launchid'], $launch['token'], $request);
        $request->requestid = '22222222-2222-4222-8222-222222222222';
        $this->expectExceptionMessage('revision');
        attempt::commit($launch['launchid'], $launch['token'], $request);
    }

    /**
     * Prepare survives a crash; resume requires explicit recovery before content.
     * @return void
     */
    public function test_pending_transition_survives_resume_and_resolves_atomically(): void {
        $launch = attempt::launch($this->module->id);
        $request = $this->request($launch);
        $transitionid = '33333333-3333-4333-8333-333333333333';
        $request->checkpoint->transition = (object) ['id' => $transitionid, 'from' => 'a', 'request' => 'continue'];
        attempt::commit($launch['launchid'], $launch['token'], $request);
        // Simulate losing the browser after prepare: all state comes from the DB on a new lease.
        $resumed = attempt::launch($this->module->id, $launch['attemptid']);
        $this->assertTrue($resumed['recoveryrequired']);
        $this->assertSame('state', $resumed['checkpoint']->scos->a->suspend_data);
        $resolved = $this->request($resumed, 1);
        $resolved->resolves = $transitionid;
        $resolved->checkpoint->activity = 'b';
        $resolved->checkpoint->sequencing = (object) ['currentActivityId' => 'b'];
        attempt::commit($resumed['launchid'], $resumed['token'], $resolved);
        $state = attempt::launch($this->module->id, $resumed['attemptid']);
        $this->assertFalse($state['recoveryrequired']);
        $this->assertSame('b', $state['checkpoint']->activity);
        $this->assertSame('b', $state['checkpoint']->sequencing->currentActivityId);
    }

    /**
     * No next-SCO content is delivered while a transition needs recovery.
     * @return void
     */
    public function test_pending_transition_blocks_content(): void {
        $launch = attempt::launch($this->module->id);
        $request = $this->request($launch);
        $request->checkpoint->transition = (object) ['id' => $request->requestid, 'from' => 'a', 'request' => 'continue'];
        attempt::commit($launch['launchid'], $launch['token'], $request);
        $record = attempt::authorise($launch['launchid'], $launch['token']);
        $this->expectExceptionMessage('recovery-required');
        delivery::file($record, 'b.html');
    }

    /**
     * An invalid package/SCO cannot be committed and leaves no partial state.
     * @return void
     */
    public function test_invalid_checkpoint_leaves_no_receipt_or_revision(): void {
        global $DB;
        $launch = attempt::launch($this->module->id);
        $request = $this->request($launch);
        $request->checkpoint->scos->foreign = (object) ['location' => 'bad'];
        try {
            attempt::commit($launch['launchid'], $launch['token'], $request);
            $this->fail('Expected rejection');
        } catch (\moodle_exception $e) {
            $this->assertStringContainsString('sco', $e->getMessage());
        }
        $this->assertSame(0, $DB->count_records('nextpool_scorm_receipt'));
        $this->assertEquals(0, $DB->get_field('nextpool_scorm_attempt', 'revision', ['id' => $launch['attemptid']]));
    }

    /**
     * Reopening a launch revokes the old browser's write/read lease.
     * @return void
     */
    public function test_lease_rotation_revokes_old_tab(): void {
        $launch = attempt::launch($this->module->id);
        $new = attempt::launch($this->module->id, $launch['attemptid']);
        $this->assertNotSame($launch['origin'], $new['origin']);
        $this->expectExceptionMessage('token');
        attempt::authorise($launch['launchid'], $launch['token']);
    }

    /**
     * Another learner cannot resume an attempt by guessing its id.
     * @return void
     */
    public function test_other_learner_cannot_resume(): void {
        $launch = attempt::launch($this->module->id);
        $other = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($other->id, $this->course->id, 'student');
        $this->setUser($other);
        $this->expectException(\dml_missing_record_exception::class);
        attempt::launch($this->module->id, $launch['attemptid']);
    }

    /**
     * Missing write capability is checked even for an enrolled learner.
     * @return void
     */
    public function test_missing_attempt_capability_is_rejected(): void {
        global $DB;
        $roleid = $DB->get_field('role', 'id', ['shortname' => 'student']);
        assign_capability(
            'mod/nextpool:attempt',
            CAP_PROHIBIT,
            $roleid,
            \core\context\module::instance($this->module->cmid)->id
        );
        $this->expectException(\required_capability_exception::class);
        attempt::launch($this->module->id);
    }

    /**
     * Existing tokens stop working after enrolment is removed.
     * @return void
     */
    public function test_removed_enrolment_revokes_access(): void {
        $launch = attempt::launch($this->module->id);
        $plugin = enrol_get_plugin('manual');
        foreach (enrol_get_instances($this->course->id, true) as $instance) {
            if ($instance->enrol === 'manual') {
                $plugin->unenrol_user($instance, $this->learner->id);
            }
        }
        $this->expectException(\moodle_exception::class);
        attempt::authorise($launch['launchid'], $launch['token']);
    }

    /**
     * Expired leases cannot be used.
     * @return void
     */
    public function test_expired_token_is_rejected(): void {
        global $DB;
        $launch = attempt::launch($this->module->id);
        $DB->set_field('nextpool_scorm_attempt', 'expires', time() - 1, ['id' => $launch['attemptid']]);
        $this->expectExceptionMessage('token');
        attempt::authorise($launch['launchid'], $launch['token']);
    }

    /**
     * Content must use the exact lease host and HTTPS.
     * @return void
     */
    public function test_wrong_origin_is_rejected(): void {
        $launch = attempt::launch($this->module->id);
        delivery::require_origin($launch['launchid'], parse_url($launch['origin'], PHP_URL_HOST), true, $launch['origin']);
        $this->expectExceptionMessage('origin');
        delivery::require_origin($launch['launchid'], 'moodle.example.org', true);
    }

    /**
     * Serving on Moodle's cookie domain is forbidden.
     * @return void
     */
    public function test_shared_cookie_domain_is_rejected(): void {
        global $CFG;
        $CFG->sessioncookiedomain = '.nextpool-content.invalid';
        $this->expectExceptionMessage('content-cookie-domain');
        attempt::launch($this->module->id);
    }

    /**
     * Prototype remains fail-closed when disabled.
     * @return void
     */
    public function test_disabled_prototype_rejects_launch(): void {
        set_config('scormenabled', 0, 'mod_nextpool');
        $this->expectExceptionMessage('disabled');
        attempt::launch($this->module->id);
    }

    /**
     * Manifest rejects DTDs before any entity resolution.
     * @return void
     */
    public function test_external_entity_is_rejected(): void {
        $this->expectExceptionMessage('xml');
        manifest::parse('<!DOCTYPE x [<!ENTITY a SYSTEM "file:///etc/passwd">]><x>&a;</x>', []);
    }

    /**
     * Unsupported rules cannot silently become an unrestricted course.
     * @return void
     */
    public function test_unsupported_sequencing_is_rejected(): void {
        $xml = file_get_contents(__DIR__ . '/fixtures/scorm/imsmanifest.xml');
        $xml = str_replace('<imsss:controlMode choice="true" flow="true"/>', '<imsss:limitConditions attemptLimit="1"/>', $xml);
        $this->expectException(\moodle_exception::class);
        manifest::parse($xml, ['a.html', 'b.html']);
    }

    /**
     * Unsupported editions are diagnosed explicitly.
     * @return void
     */
    public function test_other_edition_is_rejected(): void {
        $xml = str_replace('4th Edition', '3rd Edition', file_get_contents(__DIR__ . '/fixtures/scorm/imsmanifest.xml'));
        $this->expectExceptionMessage('edition');
        manifest::parse($xml, ['a.html', 'b.html']);
    }

    /**
     * ZIP traversal is rejected before storing a package.
     * @return void
     */
    public function test_zip_traversal_is_rejected(): void {
        $this->setUser($this->teacher);
        $this->expectExceptionMessage('path');
        $this->getDataGenerator()->get_plugin_generator('mod_nextpool')->create_scorm_package(
            $this->module->id,
            ['../escape.php' => '<?php']
        );
    }

    /**
     * A learner cannot use the import service.
     * @return void
     */
    public function test_learner_cannot_import(): void {
        $this->expectException(\required_capability_exception::class);
        $this->getDataGenerator()->get_plugin_generator('mod_nextpool')->create_scorm_package($this->module->id);
    }

    /**
     * Privacy deletion removes receipts and revokes credentials for only that learner.
     * @return void
     */
    public function test_delete_learner_preserves_other_attempts(): void {
        global $DB;
        $first = attempt::launch($this->module->id);
        attempt::commit($first['launchid'], $first['token'], $this->request($first));
        $other = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($other->id, $this->course->id, 'student');
        $this->setUser($other);
        $second = attempt::launch($this->module->id);
        attempt::delete($this->module->id, [$this->learner->id]);
        $this->assertSame(0, $DB->count_records('nextpool_scorm_receipt'));
        $this->assertSame(1, $DB->count_records('nextpool_scorm_attempt'));
        $this->assertSame((int) $other->id, (int) attempt::authorise($second['launchid'], $second['token'])->userid);
    }
    /**
     * Authorised files are tied to the immutable package, not the module's latest version.
     * @return void
     */
    public function test_file_delivery_and_foreign_paths(): void {
        $launch = attempt::launch($this->module->id);
        $record = attempt::authorise($launch['launchid'], $launch['token']);
        $this->assertSame('<p>A</p>', delivery::file($record, 'a.html')->get_content());
        $this->expectException(\moodle_exception::class);
        delivery::file($record, '../config.php');
    }

    /**
     * Even the normal Moodle file endpoint must never serve executable package files.
     * @return void
     */
    public function test_pluginfile_denies_scorm_area(): void {
        global $CFG;
        require_once($CFG->dirroot . '/mod/nextpool/lib.php');
        $cm = get_coursemodule_from_instance('nextpool', $this->module->id);
        $context = \core\context\module::instance($cm->id);
        $this->assertFalse(nextpool_pluginfile(
            $this->course,
            $cm,
            $context,
            'scormpackage',
            [$this->package->id, 'a.html'],
            false
        ));
    }

    /**
     * Privacy discovery includes a learner who has no comments.
     * @return void
     */
    public function test_privacy_discovery_and_erasure(): void {
        global $DB;
        $launch = attempt::launch($this->module->id);
        attempt::commit($launch['launchid'], $launch['token'], $this->request($launch));
        $context = \core\context\module::instance($this->module->cmid);
        $contexts = \mod_nextpool\privacy\provider::get_contexts_for_userid($this->learner->id);
        $this->assertContains($context->id, array_map('intval', $contexts->get_contextids()));
        $approved = new \core_privacy\local\request\approved_contextlist(
            $this->learner,
            'mod_nextpool',
            [$context->id]
        );
        \mod_nextpool\privacy\provider::delete_data_for_user($approved);
        $this->assertFalse($DB->record_exists('nextpool_scorm_attempt', ['id' => $launch['attemptid']]));
        $this->assertFalse($DB->record_exists('nextpool_scorm_receipt', ['attemptid' => $launch['attemptid']]));
        $this->assertTrue($DB->record_exists('nextpool_scorm_package', ['id' => $this->package->id]));
    }

    /**
     * Module deletion removes packages, files, checkpoints and receipts together.
     * @return void
     */
    public function test_module_delete_cleans_scorm_data(): void {
        global $DB, $CFG;
        require_once($CFG->dirroot . '/mod/nextpool/lib.php');
        $launch = attempt::launch($this->module->id);
        attempt::commit($launch['launchid'], $launch['token'], $this->request($launch));
        $this->assertTrue(nextpool_delete_instance($this->module->id));
        $this->assertFalse($DB->record_exists('nextpool_scorm_package', ['nextpoolid' => $this->module->id]));
        $this->assertFalse($DB->record_exists('nextpool_scorm_attempt', ['id' => $launch['attemptid']]));
        $this->assertFalse($DB->record_exists('nextpool_scorm_receipt', ['attemptid' => $launch['attemptid']]));
    }
    /**
     * Moodle's real backup/restore remaps package files, without launch credentials.
     * @param bool $userinfo Include learner state.
     * @return void
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('backup_modes')]
    public function test_backup_restore_retains_package_and_attempt_without_credentials(bool $userinfo): void {
        global $CFG, $DB, $USER;
        $launch = attempt::launch($this->module->id);
        attempt::commit($launch['launchid'], $launch['token'], $this->request($launch));
        $this->setAdminUser();
        require_once($CFG->dirroot . '/backup/util/includes/backup_includes.php');
        require_once($CFG->dirroot . '/backup/util/includes/restore_includes.php');
        $CFG->backup_file_logger_level = \backup::LOG_NONE;
        $CFG->keeptempdirectoriesonbackup = true;
        $backup = new \backup_controller(
            \backup::TYPE_1COURSE,
            $this->course->id,
            \backup::FORMAT_MOODLE,
            \backup::INTERACTIVE_NO,
            \backup::MODE_GENERAL,
            $USER->id
        );
        $backup->get_plan()->get_setting('users')->set_value($userinfo);
        $backupid = $backup->get_backupid();
        $backup->execute_plan();
        $backup->destroy();
        $target = $this->getDataGenerator()->create_course();
        $restore = new \restore_controller(
            $backupid,
            $target->id,
            \backup::INTERACTIVE_NO,
            \backup::MODE_GENERAL,
            $USER->id,
            \backup::TARGET_CURRENT_ADDING
        );
        $this->assertTrue($restore->execute_precheck());
        $restore->execute_plan();
        $restore->destroy();
        $module = $DB->get_record('nextpool', ['course' => $target->id], '*', MUST_EXIST);
        $this->assertNotEquals($this->package->id, $module->scormpackageid);
        if ($userinfo) {
            $restored = $DB->get_record('nextpool_scorm_attempt', ['nextpoolid' => $module->id], '*', MUST_EXIST);
            $this->assertEquals($module->scormpackageid, $restored->packageid);
            $this->assertSame('', $restored->tokenhash);
            $this->assertEquals(0, $restored->expires);
            $this->assertSame('page2', json_decode($restored->checkpoint)->scos->a->location);
        } else {
            $this->assertFalse($DB->record_exists('nextpool_scorm_attempt', ['nextpoolid' => $module->id]));
        }
        $cm = get_coursemodule_from_instance('nextpool', $module->id);
        $file = get_file_storage()->get_file(
            \core\context\module::instance($cm->id)->id,
            'mod_nextpool',
            'scormpackage',
            $module->scormpackageid,
            '/',
            'a.html'
        );
        $this->assertSame('<p>A</p>', $file->get_content());
    }
    /**
     * Missing local resources reject the package without replacing the current version.
     * @return void
     */
    public function test_missing_resource_rejects_import_without_mutation(): void {
        global $DB;
        $this->setUser($this->teacher);
        $xml = str_replace(
            'href="a.html"',
            'href="missing.html"',
            file_get_contents(__DIR__ . '/fixtures/scorm/imsmanifest.xml')
        );
        try {
            $this->getDataGenerator()->get_plugin_generator('mod_nextpool')->create_scorm_package(
                $this->module->id,
                [],
                $xml
            );
            $this->fail('Missing resource must reject the archive.');
        } catch (\moodle_exception $e) {
            $this->assertSame('missing-resource', $e->debuginfo);
        }
        $this->assertEquals(
            $this->package->id,
            $DB->get_field('nextpool', 'scormpackageid', ['id' => $this->module->id])
        );
        $this->assertEquals(1, $DB->count_records('nextpool_scorm_package', ['nextpoolid' => $this->module->id]));
    }

    /**
     * Oversized checkpoint requests cannot advance the saved revision.
     * @return void
     */
    public function test_oversized_checkpoint_is_rejected(): void {
        $launch = attempt::launch($this->module->id);
        $request = $this->request($launch);
        $request->checkpoint->scos->a->suspend_data = str_repeat('x', guard::MAX_STATE);
        $this->expectException(\moodle_exception::class);
        attempt::commit($launch['launchid'], $launch['token'], $request);
    }
    /**
     * Archive links, advertised expansion bombs and excessive entries are rejected before import.
     * @return void
     */
    public function test_archive_limits_and_symlinks(): void {
        global $DB, $USER;
        $this->setUser($this->teacher);
        foreach (['link' => 'archive-link', 'size' => 'expanded-size', 'count' => 'archive-count'] as $kind => $reason) {
            $path = make_request_directory() . '/bad.zip';
            $zip = new \ZipArchive();
            $zip->open($path, \ZipArchive::CREATE);
            $zip->addFromString('entry', 'x');
            if ($kind === 'link') {
                $zip->setExternalAttributesName('entry', \ZipArchive::OPSYS_UNIX, 0120777 << 16);
            }
            if ($kind === 'count') {
                for ($i = 0; $i < 2000; $i++) {
                    $zip->addFromString('extra-' . $i, 'x');
                }
            }
            $zip->close();
            if ($kind === 'size') {
                $bytes = file_get_contents($path);
                $central = strpos($bytes, "PK\x01\x02");
                $bytes = substr_replace($bytes, pack('V', 52428801), $central + 24, 4);
                file_put_contents($path, $bytes);
            }
            $source = get_file_storage()->create_file_from_pathname([
                'contextid' => \core\context\user::instance($USER->id)->id, 'component' => 'user',
                'filearea' => 'draft', 'itemid' => file_get_unused_draft_itemid(), 'filepath' => '/', 'filename' => 'bad.zip',
            ], $path);
            try {
                \mod_nextpool\local\scorm\package::import($this->module->id, $source);
                $this->fail('Unsafe archive must be rejected: ' . $kind);
            } catch (\moodle_exception $e) {
                $this->assertSame($reason, $e->debuginfo);
            }
        }
        $this->assertEquals(1, $DB->count_records('nextpool_scorm_package', ['nextpoolid' => $this->module->id]));
    }
    /**
     * Backup with and without personal data.
     * @return array
     */
    public static function backup_modes(): array {
        return ['with users' => [true], 'without users' => [false]];
    }
    /**
     * Asset launches require a separate lifecycle and are explicitly outside this player profile.
     * @return void
     */
    public function test_asset_activity_is_explicitly_rejected(): void {
        $xml = file_get_contents(__DIR__ . '/fixtures/scorm/imsmanifest.xml');
        $xml = str_replace('scormType="sco"', 'scormType="asset"', $xml);
        $this->expectException(\moodle_exception::class);
        $this->expectExceptionMessage('unsupported-asset-activity');
        manifest::parse($xml, ['a.html', 'b.html']);
    }
    /**
     * The import endpoint cannot convert an xAPI activity into a SCORM lab.
     */
    public function test_import_rejects_xapi_activity(): void {
        global $DB;
        $this->setUser($this->teacher);
        $module = $this->getDataGenerator()->create_module('nextpool', ['course' => $this->course->id]);
        try {
            $this->getDataGenerator()->get_plugin_generator('mod_nextpool')->create_scorm_package($module->id);
            $this->fail('An xAPI activity must not be converted by SCORM import.');
        } catch (\moodle_exception $e) {
            $this->assertSame('module', $e->debuginfo);
        }
        $this->assertSame('xapi', $DB->get_field('nextpool', 'playertype', ['id' => $module->id]));
        $this->assertFalse($DB->record_exists('nextpool_scorm_package', ['nextpoolid' => $module->id]));
    }
}
