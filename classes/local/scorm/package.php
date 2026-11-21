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
 * Immutable package import into the Moodle File API.
 *
 * @package mod_nextpool
 * @copyright 2026 eLeDia GmbH
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class package {
    /** @var string Extracted resource area; never served by normal pluginfile. */
    public const FILEAREA = 'scormpackage';
    /** @var int Compressed archive limit. */
    public const MAX_ZIP = 104857600;

    /**
     * Number of a package version within its activity: 1 for the first import, counting up.
     *
     * Package records are never deleted while the activity exists, so the count is stable (bug90).
     *
     * @param int $instance Module instance.
     * @param int $packageid Package record of that instance.
     * @return int
     */
    public static function version_number(int $instance, int $packageid): int {
        global $DB;
        return $DB->count_records_select(
            'nextpool_scorm_package',
            'nextpoolid = :instance AND id <= :packageid',
            ['instance' => $instance, 'packageid' => $packageid]
        );
    }

    /**
     * Import a ZIP and make it the default for new attempts only.
     * @param int $instance Module instance.
     * @param \stored_file $source Authorised draft or catalogue snapshot.
     * @return \stdClass Immutable package record.
     */
    public static function import(int $instance, \stored_file $source): \stdClass {
        global $DB, $USER;
        $cm = guard::module($instance, (int) $USER->id, true);
        $validated = self::validate_archive($source);
        $zipfile = $validated['archive'];
        $extracted = $validated['files'];
        $config = $validated['config'];
        $lock = guard::lock($instance);
        try {
            $cm = guard::module($instance, (int) $USER->id, true);
            $transaction = $DB->start_delegated_transaction();
            $record = (object) [
                'nextpoolid' => $instance,
                'contenthash' => hash_file('sha256', $zipfile),
                'manifestjson' => guard::json((object) $config),
                'timecreated' => time(),
            ];
            $record->id = $DB->insert_record('nextpool_scorm_package', $record);
            $context = \core\context\module::instance($cm->id);
            $fs = get_file_storage();
            $base = ['contextid' => $context->id, 'component' => 'mod_nextpool',
                'filearea' => self::FILEAREA, 'itemid' => $record->id];
            foreach ($extracted as $path => $file) {
                $directory = dirname($path);
                $fs->create_file_from_pathname($base + [
                    'filepath' => $directory === '.' ? '/' : '/' . $directory . '/',
                    'filename' => basename($path),
                    'license' => $source->get_license(),
                    'author' => $source->get_author(),
                ], $file);
            }
            $fs->create_file_from_pathname([
                'contextid' => $context->id, 'component' => 'mod_nextpool', 'filearea' => 'scormarchive',
                'itemid' => $record->id, 'filepath' => '/', 'filename' => 'package.zip',
            ], $zipfile);
            $DB->update_record('nextpool', (object) ['id' => $instance, 'playertype' => 'scorm2004',
                'scormpackageid' => $record->id]);
            $transaction->allow_commit();
            rebuild_course_cache($cm->course, true);
            return $record;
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
     * Validate an immutable archive for import or restore using exactly the same profile and quotas (bug133).
     *
     * No database rows or permanent files are written here.
     *
     * @param \stored_file $source Archive.
     * @return array Archive path, extracted temporary file paths and validated manifest configuration.
     */
    public static function validate_archive(\stored_file $source): array {
        if ($source->is_directory() || $source->get_filesize() > self::MAX_ZIP) {
            guard::reject('archive-size');
        }
        $temp = make_request_directory();
        $zipfile = $temp . '/source.zip';
        $source->copy_content_to($zipfile);
        $zip = new \ZipArchive();
        if ($zip->open($zipfile) !== true) {
            guard::reject('archive');
        }
        $paths = [];
        $extracted = [];
        $total = 0;
        try {
            if ($zip->numFiles > 2000) {
                guard::reject('archive-count');
            }
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $stat = $zip->statIndex($i);
                $name = $stat['name'];
                $directory = str_ends_with($name, '/');
                $path = guard::path($directory ? substr($name, 0, -1) : $name);
                if (isset($paths[$path])) {
                    guard::reject('duplicate-path');
                }
                $paths[$path] = true;
                $opsys = 0;
                $attributes = 0;
                $zip->getExternalAttributesIndex($i, $opsys, $attributes);
                $kind = ($attributes >> 16) & 0170000;
                if ($kind && $kind !== 0100000 && $kind !== 0040000) {
                    guard::reject('archive-link');
                }
                if (!empty($stat['encryption_method'])) {
                    guard::reject('encrypted-archive');
                }
                if ($name === 'imsmanifest.xml' && $stat['size'] > 1048576) {
                    guard::reject('xml');
                }
                $total += $stat['size'];
                if ($stat['size'] > 52428800 || $total > 209715200) {
                    guard::reject('expanded-size');
                }
                if ($directory) {
                    continue;
                }
                $target = $temp . '/entry-' . $i;
                $input = $zip->getStream($name);
                $output = fopen($target, 'wb');
                if (!$input || !$output) {
                    guard::reject('archive-read');
                }
                try {
                    $copied = stream_copy_to_stream($input, $output, $stat['size'] + 1);
                    if ($copied !== $stat['size']) {
                        guard::reject('archive-read');
                    }
                } finally {
                    fclose($input);
                    fclose($output);
                }
                $extracted[$path] = $target;
            }
        } finally {
            $zip->close();
        }
        if (!isset($extracted['imsmanifest.xml'])) {
            guard::reject('manifest-missing');
        }
        $config = manifest::parse(file_get_contents($extracted['imsmanifest.xml']), array_keys($extracted));
        return ['archive' => $zipfile, 'files' => $extracted, 'config' => $config];
    }
}
