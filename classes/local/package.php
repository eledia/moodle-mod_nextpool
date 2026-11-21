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

namespace mod_nextpool\local;

use local_nextpool\local\h5p_guard;
use local_nextpool\local\version_manager;

/**
 * xAPI packages: check a version snapshot and unpack it once per version (plan §4.2).
 *
 * R1 knows TinCan packages (tincan.xml in the top folder, q32). validate() names the format,
 * so cmi5 (cmi5.xml) can be added in R2 next to it.
 *
 * Unpacked files live in local_nextpool, context of the item, file area xapipackage,
 * itemid = version id. All placements of a version share them; they are delivered only
 * through mod/nextpool/content.php. They belong to the guest user, so core's H5P player never
 * shows or deploys an .h5p file in a package (bug238, see {@see h5p_guard}).
 *
 * @package   mod_nextpool
 * @copyright 2026 eLeDia GmbH
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class package {
    /** @var string Package format TinCan (tincan.xml). */
    public const FORMAT_TINCAN = 'tincan';

    /** @var string Manifest of a TinCan package. */
    public const TINCAN_MANIFEST = 'tincan.xml';

    /** @var int Default of the setting maxunpackedsize in megabytes, used when the site sets no upload limit (q38). */
    public const DEFAULT_MAX_UNPACKED_MB = 500;

    /** @var int Seconds a start waits while another request unpacks the same version (bug63, Q-18). */
    public const LOCK_TIMEOUT = 60;

    /** @var int Maximum archive entries, matching the SCORM importer (bug132). */
    public const MAX_ENTRIES = 2000;

    /** @var int Maximum tincan.xml metadata size in memory. */
    public const MAX_MANIFEST_SIZE = 1048576;

    /**
     * Check a package and read its launch data.
     *
     * @param \stored_file $zip Version snapshot.
     * @return array{format:string,activityid:string,launch:string,title:string,description:string}
     *     launch is relative to the package root and may carry a query string.
     * @throws \moodle_exception With a string of mod_nextpool (error_package_*) if the package is not valid.
     */
    public static function validate(\stored_file $zip): array {
        $copy = make_request_directory() . '/package.zip';
        $zip->copy_content_to($copy);
        return self::validate_file($copy);
    }

    /**
     * Check a package in a local file and read its launch data (M06: direct upload, import from a storage location).
     *
     * Same rules as {@see validate()}: ZIP, safe paths, unpacked size, tincan.xml in the top folder, one launch file.
     *
     * @param string $path Absolute path of the ZIP file.
     * @return array{format:string,activityid:string,launch:string,title:string,description:string}
     * @throws \moodle_exception With a string of mod_nextpool (error_package_*) if the package is not valid.
     */
    public static function validate_file(string $path): array {
        $archive = new \ZipArchive();
        if (!is_readable($path) || $archive->open($path, \ZipArchive::RDONLY) !== true) {
            throw new \moodle_exception('error_package_notzip', 'mod_nextpool');
        }
        try {
            $names = [];
            $declaredsize = 0;
            $maxsize = self::get_max_unpacked_size();
            if ($archive->numFiles > self::MAX_ENTRIES) {
                throw new \moodle_exception('error_package_toomanyfiles', 'mod_nextpool', '', self::MAX_ENTRIES);
            }
            for ($i = 0; $i < $archive->numFiles; $i++) {
                $stat = $archive->statIndex($i);
                $name = (string) $stat['name'];
                $opsys = 0;
                $attributes = 0;
                $archive->getExternalAttributesIndex($i, $opsys, $attributes);
                $kind = ($attributes >> 16) & 0170000;
                if (
                    !path::is_safe($name) || isset($names[$name]) || !empty($stat['encryption_method'])
                        || ($kind && $kind !== 0100000 && $kind !== 0040000)
                ) {
                    throw new \moodle_exception('error_package_unsafepath', 'mod_nextpool', '', s($name));
                }
                $names[$name] = true;
                $declaredsize += (int) $stat['size'];
            }
            if ($maxsize > 0 && $declaredsize > $maxsize) {
                throw new \moodle_exception('error_package_toolarge', 'mod_nextpool', '', display_size($maxsize));
            }
            $manifeststat = $archive->statName(self::TINCAN_MANIFEST);
            if ($manifeststat === false) {
                throw new \moodle_exception('error_package_notincan', 'mod_nextpool');
            }
            if ($manifeststat['size'] > self::MAX_MANIFEST_SIZE) {
                throw new \moodle_exception('error_package_xml', 'mod_nextpool');
            }
            $xml = '';
            $actualsize = 0;
            for ($i = 0; $i < $archive->numFiles; $i++) {
                $stat = $archive->statIndex($i);
                $name = (string) $stat['name'];
                if (str_ends_with($name, '/')) {
                    continue;
                }
                $stream = $archive->getStream($name);
                if ($stream === false) {
                    throw new \moodle_exception('error_package_notzip', 'mod_nextpool');
                }
                $entrysize = 0;
                try {
                    while (!feof($stream)) {
                        $chunk = fread($stream, 65536);
                        if ($chunk === false) {
                            throw new \moodle_exception('error_package_notzip', 'mod_nextpool');
                        }
                        if ($chunk === '') {
                            break;
                        }
                        $length = strlen($chunk);
                        $entrysize += $length;
                        $actualsize += $length;
                        if ($entrysize > (int) $stat['size'] || ($maxsize > 0 && $actualsize > $maxsize)) {
                            throw new \moodle_exception('error_package_toolarge', 'mod_nextpool', '', display_size($maxsize));
                        }
                        if ($name === self::TINCAN_MANIFEST) {
                            $xml .= $chunk;
                        }
                    }
                    if ($entrysize !== (int) $stat['size']) {
                        throw new \moodle_exception('error_package_notzip', 'mod_nextpool');
                    }
                } finally {
                    fclose($stream);
                }
            }
        } finally {
            $archive->close();
        }
        $manifest = self::read_tincan($xml);
        $launchfile = self::strip_query($manifest['launch']);
        if (!path::is_safe($launchfile) || str_ends_with($launchfile, '/') || !isset($names[$launchfile])) {
            throw new \moodle_exception('error_package_launch', 'mod_nextpool', '', s($manifest['launch']));
        }
        return ['format' => self::FORMAT_TINCAN] + $manifest;
    }

    /**
     * Largest unpacked size of a package.
     *
     * The site's maximum upload size, not PHP's upload limit (bug48). If the site sets none
     * (maxbytes = 0, "Server limit"), the setting maxunpackedsize of this plugin applies (q38).
     *
     * @return int Bytes; 0 for no limit.
     */
    public static function get_max_unpacked_size(): int {
        global $CFG;
        $sitelimit = (int) ($CFG->maxbytes ?? 0);
        if ($sitelimit > 0) {
            return $sitelimit;
        }
        $megabytes = get_config('mod_nextpool', 'maxunpackedsize');
        $megabytes = $megabytes === false || $megabytes === '' ? self::DEFAULT_MAX_UNPACKED_MB : max(0, (int) $megabytes);
        return $megabytes * 1024 * 1024;
    }

    /**
     * Unpack a version into the file area xapipackage, unless that happened already.
     *
     * An unpacked version only reads its tincan.xml: launches do not copy or scan the ZIP again (bug32).
     *
     * Only one request unpacks a version. Others wait up to $timeout seconds and then use its result;
     * if it takes longer, they fail with error_package_busy instead of the generic lock timeout (bug63, Q-18).
     *
     * @param \stdClass $item Item record.
     * @param \stdClass $version Version record of the item.
     * @param int $timeout Seconds to wait for another request that unpacks the same version.
     * @return array Launch data of the package, see validate().
     * @throws \moodle_exception If the snapshot is missing, the package is not valid or still being unpacked.
     */
    public static function extract(\stdClass $item, \stdClass $version, int $timeout = self::LOCK_TIMEOUT): array {
        $manifest = self::get_manifest($item, $version);
        if ($manifest !== null) {
            return $manifest;
        }
        $zip = self::get_snapshot($version);
        $contextid = (int) $item->contextid;
        $fs = get_file_storage();
        $lock = \core\lock\lock_config::get_lock_factory('mod_nextpool')->get_lock('package_' . $version->id, $timeout);
        if (!$lock) {
            throw new \moodle_exception('error_package_busy', 'mod_nextpool');
        }
        try {
            // Another request may have unpacked the version while this one waited.
            $manifest = self::get_manifest($item, $version);
            if ($manifest !== null) {
                return $manifest;
            }
            $manifest = self::validate($zip);
            if (!self::is_extracted($contextid, (int) $version->id)) {
                $fs->delete_area_files($contextid, 'local_nextpool', version_manager::FILEAREA_XAPIPACKAGE, $version->id);
                $result = get_file_packer('application/zip')->extract_to_storage(
                    $zip,
                    $contextid,
                    'local_nextpool',
                    version_manager::FILEAREA_XAPIPACKAGE,
                    (int) $version->id,
                    '/',
                    h5p_guard::get_owner()
                );
                $failed = !is_array($result) || array_filter($result, static fn($r) => $r !== true);
                if ($failed) {
                    $fs->delete_area_files($contextid, 'local_nextpool', version_manager::FILEAREA_XAPIPACKAGE, $version->id);
                    throw new \moodle_exception('error_package_notzip', 'mod_nextpool');
                }
            }
        } finally {
            $lock->release();
        }
        return $manifest;
    }

    /**
     * Launch data of an unpacked version, read from its tincan.xml.
     *
     * @param \stdClass $item Item record.
     * @param \stdClass $version Version record.
     * @return array|null See validate(); null if the version is not unpacked or its manifest is invalid.
     */
    public static function get_manifest(\stdClass $item, \stdClass $version): ?array {
        $file = self::get_file($item, (int) $version->id, self::TINCAN_MANIFEST);
        if (!$file || $file->get_filesize() > self::MAX_MANIFEST_SIZE) {
            return null;
        }
        try {
            return ['format' => self::FORMAT_TINCAN] + self::read_tincan($file->get_content());
        } catch (\moodle_exception $e) {
            return null;
        }
    }

    /**
     * A file of an unpacked version.
     *
     * @param \stdClass $item Item record.
     * @param int $versionid Version id.
     * @param string $path Relative path in the package, without query string.
     * @return \stored_file|null Null if the path is unsafe or the file does not exist.
     */
    public static function get_file(\stdClass $item, int $versionid, string $path): ?\stored_file {
        if (!path::is_safe($path) || str_ends_with($path, '/')) {
            return null;
        }
        [$filepath, $filename] = path::split($path);
        $file = get_file_storage()->get_file(
            (int) $item->contextid,
            'local_nextpool',
            version_manager::FILEAREA_XAPIPACKAGE,
            $versionid,
            $filepath,
            $filename
        );
        return $file && !$file->is_directory() ? $file : null;
    }

    /**
     * Snapshot file of a version.
     *
     * @param \stdClass $version Version record.
     * @return \stored_file
     * @throws \moodle_exception If the snapshot is missing.
     */
    public static function get_snapshot(\stdClass $version): \stored_file {
        $file = version_manager::get_file((int) $version->id);
        if (!$file) {
            throw new \moodle_exception('error_snapshotmissing', 'local_nextpool', '', (int) $version->versionnr);
        }
        return $file;
    }

    /**
     * Whether the package of a version has been unpacked.
     *
     * @param int $contextid Context of the item.
     * @param int $versionid Version id.
     * @return bool
     */
    private static function is_extracted(int $contextid, int $versionid): bool {
        return get_file_storage()->file_exists(
            $contextid,
            'local_nextpool',
            version_manager::FILEAREA_XAPIPACKAGE,
            $versionid,
            '/',
            self::TINCAN_MANIFEST
        );
    }

    /**
     * Read the launched activity from tincan.xml.
     *
     * @param string $xml Content of tincan.xml.
     * @return array{activityid:string,launch:string,title:string,description:string}
     * @throws \moodle_exception If the XML is invalid or not exactly one activity has a launch file.
     */
    private static function read_tincan(string $xml): array {
        if (strlen($xml) > self::MAX_MANIFEST_SIZE || preg_match('/<!\s*(DOCTYPE|ENTITY)/i', $xml)) {
            throw new \moodle_exception('error_package_xml', 'mod_nextpool');
        }
        $dom = new \DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $loaded = $dom->loadXML($xml, LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        if (!$loaded) {
            throw new \moodle_exception('error_package_xml', 'mod_nextpool');
        }
        $launched = [];
        foreach ($dom->getElementsByTagNameNS('*', 'activity') as $activity) {
            $launch = self::first_child($activity, 'launch');
            if ($launch !== null) {
                $launched[] = [$activity, $launch];
            }
        }
        if (count($launched) !== 1) {
            throw new \moodle_exception('error_package_activity', 'mod_nextpool');
        }
        [$activity, $launch] = $launched[0];
        $activityid = trim($activity->getAttribute('id'));
        $launchpath = trim($launch->textContent);
        if ($activityid === '' || $launchpath === '') {
            throw new \moodle_exception('error_package_activity', 'mod_nextpool');
        }
        $name = self::first_child($activity, 'name');
        $description = self::first_child($activity, 'description');
        return [
            'activityid' => $activityid,
            'launch' => $launchpath,
            'title' => $name !== null ? trim($name->textContent) : '',
            'description' => $description !== null ? trim($description->textContent) : '',
        ];
    }

    /**
     * First child element with a local name.
     *
     * @param \DOMElement $parent Parent element.
     * @param string $localname Local name, any namespace.
     * @return \DOMElement|null
     */
    private static function first_child(\DOMElement $parent, string $localname): ?\DOMElement {
        foreach ($parent->childNodes as $child) {
            if ($child instanceof \DOMElement && $child->localName === $localname) {
                return $child;
            }
        }
        return null;
    }

    /**
     * Launch path without query string and fragment.
     *
     * @param string $launch Launch path from the manifest.
     * @return string
     */
    public static function strip_query(string $launch): string {
        return (string) preg_replace('/[?#].*$/s', '', $launch);
    }
}
