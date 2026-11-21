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

namespace mod_nextpool\local\preview;

use local_nextpool\local\preview_result;
use mod_nextpool\local\path;

/**
 * Catalogue SCORM preview with a local in-memory runtime and no SCORM activity or attempts (F16 p176-r).
 *
 * @package   mod_nextpool
 * @copyright 2026 eLeDia GmbH
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class scorm {
    /** @var string File area in the item's context, version id as itemid. */
    public const FILEAREA = 'scormpackage';
    /** @var int Maximum extracted file size, matching the isolated activity importer. */
    private const MAX_ENTRY = 52428800;
    /** @var int Maximum total extracted size. */
    private const MAX_TOTAL = 209715200;

    /**
     * Register the optional provider, keeping the catalogue independent of this module.
     *
     * @param \local_nextpool\hook\collect_preview_providers $hook Provider hook.
     */
    public static function register(\local_nextpool\hook\collect_preview_providers $hook): void {
        $hook->add('scorm', self::class);
    }

    /**
     * Preview the first SCO and provide a simple SCO selector for multi-SCO packages (q178).
     *
     * @param \stdClass $item Item record.
     * @param \stdClass $version Published version.
     * @param int $courseid Course id.
     * @return preview_result
     */
    public static function get_preview(\stdClass $item, \stdClass $version, int $courseid): preview_result {
        $value = token::issue($item, $version, $courseid);
        $scoes = self::extract($item, $version);
        if (!$scoes) {
            return new preview_result(message: get_string('previewunavailable', 'local_nextpool'));
        }
        $chapters = [];
        foreach ($scoes as $sco) {
            $launch = $sco['launch'];
            $file = \mod_nextpool\local\package::strip_query($launch);
            $url = new \moodle_url('/mod/nextpool/preview_content.php/' . $value . '/'
                . implode('/', array_map('rawurlencode', explode('/', $file))));
            $query = parse_url('x:/' . $launch, PHP_URL_QUERY);
            if (is_string($query) && $query !== '') {
                parse_str($query, $params);
                $url->params($params);
            }
            $fragment = parse_url('x:/' . $launch, PHP_URL_FRAGMENT);
            if (is_string($fragment) && $fragment !== '') {
                $url->set_anchor(rawurldecode($fragment));
            }
            $chapters[] = ['title' => $sco['title'], 'url' => $url->out(false), 'frame' => true];
        }
        return count($chapters) === 1 ? new preview_result('frame', $chapters[0]['url'])
            : new preview_result('chapters', chapters: $chapters);
    }

    /**
     * Extract bounded, safe files once for a catalogue version. No activity-side package tables are touched.
     *
     * @param \stdClass $item Item record.
     * @param \stdClass $version Version record.
     * @return array SCO title and launch path pairs.
     */
    public static function extract(\stdClass $item, \stdClass $version): array {
        $snapshot = \local_nextpool\local\version_manager::get_file((int) $version->id);
        if (!$snapshot || $snapshot->get_filesize() > 104857600) {
            throw new \moodle_exception('previewunavailable', 'local_nextpool');
        }
        $zip = new \ZipArchive();
        $localpath = get_file_storage()->get_file_system()->get_local_path_from_storedfile($snapshot, true);
        if ($zip->open($localpath, \ZipArchive::RDONLY) !== true) {
            throw new \moodle_exception('previewunavailable', 'local_nextpool');
        }
        $lock = \core\lock\lock_config::get_lock_factory('mod_nextpool')->get_lock('previewscorm_' . $version->id, 10);
        if (!$lock) {
            $zip->close();
            throw new \moodle_exception('previewunavailable', 'local_nextpool');
        }
        try {
            $manifest = $zip->statName('imsmanifest.xml');
            if (!$manifest || $manifest['size'] > 1048576) {
                throw new \moodle_exception('previewunavailable', 'local_nextpool');
            }
            $xml = self::read_entry($zip, 'imsmanifest.xml', (int) $manifest['size']);
            $scoes = self::read_manifest($xml);
            if (!$scoes) {
                return [];
            }
            $fs = get_file_storage();
            $record = [
                'contextid' => (int) $item->contextid, 'component' => 'local_nextpool', 'filearea' => self::FILEAREA,
                'itemid' => (int) $version->id, 'userid' => \local_nextpool\local\h5p_guard::get_owner(),
            ];
            $total = 0;
            $names = [];
            if ($zip->numFiles > 2000) {
                throw new \moodle_exception('previewunavailable', 'local_nextpool');
            }
            // Validate the whole archive before creating a file, including entries not needed by the first SCO.
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $stat = $zip->statIndex($i);
                $name = (string) $stat['name'];
                $kind = 0;
                $opsys = 0;
                $zip->getExternalAttributesIndex($i, $opsys, $kind);
                $kind = ($kind >> 16) & 0170000;
                $total += $stat['size'];
                if (
                    !path::is_safe($name) || isset($names[$name]) || !empty($stat['encryption_method'])
                        || ($kind && $kind !== 0100000 && $kind !== 0040000)
                        || $stat['size'] > self::MAX_ENTRY || $total > self::MAX_TOTAL
                ) {
                    throw new \moodle_exception('previewunavailable', 'local_nextpool');
                }
                $names[$name] = true;
            }
            foreach ($scoes as $sco) {
                if (!isset($names[\mod_nextpool\local\package::strip_query($sco['launch'])])) {
                    throw new \moodle_exception('previewunavailable', 'local_nextpool');
                }
            }
            $transaction = \core\di::get(\moodle_database::class)->start_delegated_transaction();
            try {
                for ($i = 0; $i < $zip->numFiles; $i++) {
                    $stat = $zip->statIndex($i);
                    $name = (string) $stat['name'];
                    if (str_ends_with($name, '/')) {
                        continue;
                    }
                    [$filepath, $filename] = path::split($name);
                    if (
                        !$fs->file_exists(
                            $record['contextid'],
                            'local_nextpool',
                            self::FILEAREA,
                            $version->id,
                            $filepath,
                            $filename
                        )
                    ) {
                        $target = make_request_directory() . '/entry';
                        self::copy_entry($zip, $name, (int) $stat['size'], $target);
                        $fs->create_file_from_pathname($record + ['filepath' => $filepath, 'filename' => $filename], $target);
                    }
                }
                $transaction->allow_commit();
            } catch (\Throwable $e) {
                $transaction->rollback($e);
            }
            return $scoes;
        } finally {
            $lock->release();
            $zip->close();
        }
    }

    /**
     * Read a checked entry through a counted stream.
     *
     * @param \ZipArchive $zip Open archive.
     * @param string $name Entry name.
     * @param int $size Declared size.
     * @return string
     */
    private static function read_entry(\ZipArchive $zip, string $name, int $size): string {
        $target = make_request_directory() . '/manifest';
        self::copy_entry($zip, $name, $size, $target);
        return file_get_contents($target);
    }

    /**
     * Count actual decompressed bytes, so a false directory size cannot bypass the bound.
     *
     * @param \ZipArchive $zip Open archive.
     * @param string $name Entry name.
     * @param int $size Declared size.
     * @param string $target Temporary path.
     */
    private static function copy_entry(\ZipArchive $zip, string $name, int $size, string $target): void {
        $input = $zip->getStream($name);
        $output = fopen($target, 'wb');
        if (!$input || !$output) {
            if (is_resource($input)) {
                fclose($input);
            }
            if (is_resource($output)) {
                fclose($output);
            }
            throw new \moodle_exception('previewunavailable', 'local_nextpool');
        }
        try {
            if (stream_copy_to_stream($input, $output, $size + 1) !== $size) {
                throw new \moodle_exception('previewunavailable', 'local_nextpool');
            }
        } finally {
            fclose($input);
            fclose($output);
        }
    }

    /**
     * Resolve local SCO resources in organization order, without importing Moodle SCOs.
     *
     * @param string $xml Manifest XML.
     * @return array
     */
    public static function read_manifest(string $xml): array {
        if (preg_match('/<!DOCTYPE|<!ENTITY/i', $xml)) {
            throw new \moodle_exception('previewunavailable', 'local_nextpool');
        }
        $dom = new \DOMDocument();
        if (!@$dom->loadXML($xml, LIBXML_NONET)) {
            throw new \moodle_exception('previewunavailable', 'local_nextpool');
        }
        $resources = [];
        foreach ($dom->getElementsByTagNameNS('*', 'resource') as $resource) {
            $href = trim($resource->getAttribute('href'));
            $type = $resource->getAttributeNS('http://www.adlnet.org/xsd/adlcp_rootv1p2', 'scormtype')
                ?: $resource->getAttributeNS('http://www.adlnet.org/xsd/adlcp_v1p3', 'scormType');
            if ($type !== '' && strtolower($type) !== 'sco') {
                continue;
            }
            $base = '';
            for ($node = $resource; $node instanceof \DOMElement; $node = $node->parentNode) {
                $base = $node->getAttributeNS('http://www.w3.org/XML/1998/namespace', 'base') . $base;
            }
            $href = $base . $href;
            if (path::is_safe(\mod_nextpool\local\package::strip_query($href))) {
                $resources[$resource->getAttribute('identifier')] = $href;
            }
        }
        $result = [];
        // Only the default organization is used, as with the package's normal initial launch.
        $organizations = $dom->getElementsByTagNameNS('*', 'organizations')->item(0);
        $default = $organizations?->getAttribute('default') ?? '';
        $organization = null;
        foreach ($dom->getElementsByTagNameNS('*', 'organization') as $candidate) {
            if ($organization === null || ($default !== '' && $candidate->getAttribute('identifier') === $default)) {
                $organization = $candidate;
            }
            if ($default !== '' && $candidate->getAttribute('identifier') === $default) {
                break;
            }
        }
        if ($organization === null) {
            return [];
        }
        foreach ($organization->getElementsByTagNameNS('*', 'item') as $item) {
            $launch = $resources[$item->getAttribute('identifierref')] ?? null;
            if ($launch !== null) {
                $title = $item->getElementsByTagNameNS('*', 'title')->item(0)?->textContent ?? '';
                $parameters = $item->getAttribute('parameters');
                if ($parameters !== '') {
                    $launch .= (str_contains($launch, '?') ? '&' : '?') . ltrim($parameters, '?&');
                }
                $result[] = ['title' => trim($title) ?: $item->getAttribute('identifier'), 'launch' => $launch];
            }
        }
        return $result;
    }

    /**
     * File delivery stays inside this version's extracted archive.
     *
     * @param \stdClass $item Item record.
     * @param int $versionid Version id.
     * @param string $relative Safe package path.
     * @return \stored_file|null
     */
    public static function find_file(\stdClass $item, int $versionid, string $relative): ?\stored_file {
        if (!path::is_safe($relative) || str_ends_with($relative, '/')) {
            return null;
        }
        [$filepath, $filename] = path::split($relative);
        $file = get_file_storage()->get_file(
            (int) $item->contextid,
            'local_nextpool',
            self::FILEAREA,
            $versionid,
            $filepath,
            $filename
        );
        return $file && !$file->is_directory() ? $file : null;
    }

    /**
     * Both SCORM versions run solely in page memory: no LMS URL and no autocommit timer.
     *
     * @return string Trusted runtime script markup.
     */
    public static function runtime_script(): string {
        $base = new \moodle_url('/mod/nextpool/thirdparty/scorm-again/');
        return '<script src="' . s($base->out(false) . 'scorm12.min.js') . '"></script>'
            . '<script src="' . s($base->out(false) . 'scorm2004.min.js') . '"></script>'
            . '<script>window.API=new Scorm12API({lmsCommitUrl:false,autocommit:false,'
            . 'enableOfflineSupport:false,logLevel:5});'
            . 'window.API_1484_11=new Scorm2004API({lmsCommitUrl:false,autocommit:false,'
            . 'enableOfflineSupport:false,logLevel:5});</script>';
    }
}
