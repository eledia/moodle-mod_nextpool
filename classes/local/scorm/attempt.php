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

namespace mod_nextpool\local\scorm;

/**
 * Version-bound attempts and crash-atomic checkpoints with replay receipts.
 *
 * @package mod_nextpool
 * @copyright 2026 eLeDia GmbH
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class attempt {
    /** @var string Canonical request and transition identifier shape. */
    private const UUID_PATTERN = '/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D';

    /**
     * Start a new attempt or resume a named attempt; rotate its exclusive lease.
     * @param int $instance Activity instance.
     * @param int $resume Existing attempt id, zero for an explicit new attempt.
     * @return array Launch credentials and checkpoint.
     */
    public static function launch(int $instance, int $resume = 0): array {
        global $DB, $USER;
        guard::module($instance, (int) $USER->id);
        $launchid = bin2hex(random_bytes(16));
        $origin = delivery::origin($launchid);
        $lock = guard::lock($instance);
        try {
            guard::module($instance, (int) $USER->id);
            if ($resume) {
                $record = $DB->get_record('nextpool_scorm_attempt', ['id' => $resume,
                    'nextpoolid' => $instance, 'userid' => $USER->id], '*', MUST_EXIST);
            } else {
                $module = $DB->get_record('nextpool', ['id' => $instance], '*', MUST_EXIST);
                $package = $DB->get_record('nextpool_scorm_package', ['id' => $module->scormpackageid,
                    'nextpoolid' => $instance], '*', MUST_EXIST);
                $number = 1 + (int) $DB->get_field_sql('SELECT MAX(attemptno) FROM {nextpool_scorm_attempt}
                    WHERE nextpoolid = ? AND userid = ?', [$instance, $USER->id]);
                $record = (object) ['nextpoolid' => $instance, 'userid' => $USER->id,
                    'packageid' => $package->id, 'attemptno' => $number, 'revision' => 0,
                    'checkpoint' => guard::json((object) ['scos' => new \stdClass(), 'sequencing' => new \stdClass(),
                        'activity' => null, 'status' => 'active', 'transition' => null]),
                    'timecreated' => time(), 'timemodified' => time()];
            }
            $transaction = $DB->start_delegated_transaction();
            $token = bin2hex(random_bytes(32));
            $record->tokenhash = hash('sha256', $token);
            $record->launchid = $launchid;
            $record->expires = time() + HOURSECS;
            if ($resume) {
                $DB->update_record('nextpool_scorm_attempt', $record);
            } else {
                $record->id = $DB->insert_record('nextpool_scorm_attempt', $record);
            }
            $transaction->allow_commit();
            return ['attemptid' => (int) $record->id, 'packageid' => (int) $record->packageid,
                'launchid' => $launchid, 'token' => $token, 'origin' => $origin, 'expires' => $record->expires,
                'revision' => (int) $record->revision, 'checkpoint' => json_decode($record->checkpoint),
                'recoveryrequired' => !empty(json_decode($record->checkpoint)->transition)];
        } catch (\Throwable $e) {
            if (isset($transaction) && !$transaction->is_disposed()) {
                $transaction->rollback($e);
            }
            throw $e;
        } finally {
            $lock->release();
        }
    }

    /**
     * Authorise a token without using Moodle cookies; recheck enrolment and capability.
     * @param string $launchid Launch identifier.
     * @param string $token Bearer token.
     * @return \stdClass
     */
    public static function authorise(string $launchid, string $token): \stdClass {
        global $DB;
        if (!preg_match('/^[a-f0-9]{32}$/D', $launchid) || !preg_match('/^[a-f0-9]{64}$/D', $token)) {
            guard::reject('token');
        }
        $record = $DB->get_record('nextpool_scorm_attempt', ['launchid' => $launchid]);
        if (!$record || $record->expires <= time() || !hash_equals($record->tokenhash, hash('sha256', $token))) {
            guard::reject('token');
        }
        guard::module((int) $record->nextpoolid, (int) $record->userid);
        return $record;
    }

    /**
     * Commit a complete post-transition checkpoint in one DB transaction.
     * @param string $launchid Launch identifier.
     * @param string $token Bearer token.
     * @param \stdClass $request Revision, requestid, packageid and full checkpoint.
     * @return array Acknowledgement issued only after the transaction commits.
     */
    public static function commit(string $launchid, string $token, \stdClass $request): array {
        global $DB;
        $record = self::authorise($launchid, $token);
        $lock = guard::lock((int) $record->nextpoolid);
        try {
            // Recheck under the same lock used by lease rotation.
            $record = self::authorise($launchid, $token);
            if (
                !isset($request->requestid, $request->revision, $request->packageid, $request->checkpoint) ||
                    !is_string($request->requestid) || !preg_match(self::UUID_PATTERN, $request->requestid) ||
                    !is_int($request->revision) || $request->revision < 0 ||
                    !is_int($request->packageid) || $request->packageid !== (int) $record->packageid
            ) {
                guard::reject('request');
            }
            $json = guard::json($request);
            if (strlen($json) > guard::MAX_STATE) {
                guard::reject('state-size');
            }
            $hash = hash('sha256', $json);
            $receipt = $DB->get_record('nextpool_scorm_receipt', ['attemptid' => $record->id,
                'requestid' => $request->requestid]);
            if ($receipt) {
                if (!hash_equals($receipt->payloadhash, $hash)) {
                    guard::reject('request-reused');
                }
                return self::ack($receipt->requestid, (int) $receipt->revision);
            }
            if ($request->revision !== (int) $record->revision) {
                guard::reject('revision');
            }
            $package = $DB->get_record('nextpool_scorm_package', ['id' => $record->packageid], '*', MUST_EXIST);
            self::validate_checkpoint($request->checkpoint, json_decode($package->manifestjson));
            $previous = json_decode($record->checkpoint);
            if ($previous->status === 'terminated') {
                guard::reject('terminated');
            }
            if (!empty($previous->transition)) {
                // A durable prepare record must be resolved before any other transition can proceed.
                if (
                    ($request->resolves ?? '') !== $previous->transition->id ||
                        $request->checkpoint->transition !== null
                ) {
                    guard::reject('recovery-required');
                }
            } else if (!empty($request->resolves)) {
                guard::reject('unexpected-resolution');
            }
            $transaction = $DB->start_delegated_transaction();
            $revision = (int) $record->revision + 1;
            $DB->update_record('nextpool_scorm_attempt', (object) ['id' => $record->id,
                'revision' => $revision, 'checkpoint' => guard::json($request->checkpoint), 'timemodified' => time()]);
            $DB->insert_record('nextpool_scorm_receipt', (object) ['attemptid' => $record->id,
                'requestid' => $request->requestid, 'payloadhash' => $hash, 'revision' => $revision, 'timecreated' => time()]);
            $transaction->allow_commit();
            return self::ack($request->requestid, $revision);
        } catch (\Throwable $e) {
            if (isset($transaction) && !$transaction->is_disposed()) {
                $transaction->rollback($e);
            }
            throw $e;
        } finally {
            $lock->release();
        }
    }

    /**
     * Validate checkpoint structure and its package-scoped SCO identifiers.
     * @param mixed $state Complete checkpoint.
     * @param \stdClass $manifest Immutable manifest configuration.
     * @return void
     */
    public static function validate_checkpoint(mixed $state, \stdClass $manifest): void {
        if (
            !$state instanceof \stdClass || !isset($state->scos, $state->sequencing, $state->status) ||
                !property_exists($state, 'activity') || !property_exists($state, 'transition') ||
                !$state->scos instanceof \stdClass ||
                !$state->sequencing instanceof \stdClass || !in_array($state->status, ['active', 'suspended', 'terminated'], true)
        ) {
            guard::reject('checkpoint');
        }
        if ($state->activity !== null && (!is_string($state->activity) || !isset($manifest->activities->{$state->activity}))) {
            guard::reject('activity');
        }
        foreach ($state->scos as $id => $cmi) {
            if (!isset($manifest->activities->$id) || $manifest->activities->$id->type !== 'sco' || !$cmi instanceof \stdClass) {
                guard::reject('sco');
            }
        }
        if ($state->transition !== null) {
            $transition = $state->transition;
            $requests = ['continue', 'previous', 'choice', 'jump', 'exit', 'exitAll', 'abandon', 'abandonAll',
                'suspendAll', 'retry', 'retryAll', '_none_'];
            if (
                !$transition instanceof \stdClass || !isset($transition->id, $transition->request, $transition->from) ||
                    !is_string($transition->id) || !preg_match(self::UUID_PATTERN, $transition->id) ||
                    !in_array($transition->request, $requests, true) || !is_string($transition->from) ||
                    !isset($manifest->activities->{$transition->from}) ||
                    !isset($state->scos->{$transition->from}) || $state->activity !== $transition->from
            ) {
                guard::reject('transition');
            }
            if (in_array($transition->request, ['choice', 'jump'], true)) {
                if (
                    !isset($transition->target) || !is_string($transition->target) ||
                        !isset($manifest->activities->{$transition->target})
                ) {
                    guard::reject('transition-target');
                }
            }
        }
        if (isset($state->result)) {
            $result = $state->result;
            if (
                !$result instanceof \stdClass ||
                    !in_array($result->completionStatus ?? '', ['completed', 'incomplete', 'not attempted', 'unknown'], true) ||
                    !in_array($result->successStatus ?? '', ['passed', 'failed', 'unknown'], true) ||
                    (isset($result->score) && (!is_numeric($result->score) ||
                        !is_finite((float) $result->score) || $result->score < -1 || $result->score > 1))
            ) {
                guard::reject('result');
            }
        }
        // Opaque engine state is bounded JSON, never PHP-deserialised or trusted as authorisation.
        if (strlen(guard::json($state)) > guard::MAX_STATE) {
            guard::reject('state-size');
        }
    }

    /**
     * Construct the stable replay acknowledgement.
     * @param string $requestid Request identifier.
     * @param int $revision Committed revision.
     * @return array
     */
    private static function ack(string $requestid, int $revision): array {
        return ['result' => 'true', 'errorCode' => 0, 'requestid' => $requestid, 'revision' => $revision];
    }

    /**
     * Remove all attempts and receipts selected by a privacy/delete operation.
     * @param int $instance Module instance.
     * @param int[]|null $userids Null means all users in the module.
     * @param bool $deletemodule Also delete the module and its immutable packages under the same lock.
     * @return void
     */
    public static function delete(int $instance, ?array $userids = null, bool $deletemodule = false): void {
        global $DB;
        $lock = guard::lock($instance);
        try {
            $transaction = $DB->start_delegated_transaction();
            foreach ($DB->get_records('nextpool_scorm_attempt', ['nextpoolid' => $instance]) as $record) {
                if ($userids !== null && !in_array((int) $record->userid, array_map('intval', $userids), true)) {
                    continue;
                }
                $DB->delete_records('nextpool_scorm_receipt', ['attemptid' => $record->id]);
                $DB->delete_records('nextpool_scorm_attempt', ['id' => $record->id]);
            }
            if ($deletemodule) {
                $cm = get_coursemodule_from_instance('nextpool', $instance);
                if ($cm) {
                    $context = \core\context\module::instance($cm->id);
                    get_file_storage()->delete_area_files($context->id, 'mod_nextpool');
                }
                $DB->delete_records('nextpool_scorm_package', ['nextpoolid' => $instance]);
                $DB->delete_records('nextpool', ['id' => $instance]);
            }
            $transaction->allow_commit();
        } catch (\Throwable $e) {
            if (isset($transaction) && !$transaction->is_disposed()) {
                $transaction->rollback($e);
            }
            throw $e;
        } finally {
            $lock->release();
        }
    }
}
