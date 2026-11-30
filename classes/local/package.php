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
use mod_nextpool\local\cmi5\course_structure;

/**
 * xAPI packages: check a version snapshot and unpack it once per version (plan §4.2).
 *
 * Two formats (q32, M09): TinCan packages (tincan.xml in the top folder) and cmi5 course structures (cmi5.xml in
 * the top folder of a ZIP, or the course structure file alone with absolute unit URLs, q217). A ZIP with both
 * files is cmi5 (q213). validate() names the format.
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

    /** @var string Package format cmi5 (cmi5.xml). */
    public const FORMAT_CMI5 = 'cmi5';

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
            return self::validate_standalone($path);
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
            // A ZIP with cmi5.xml is a cmi5 package, even if it also has tincan.xml (q213).
            $manifestname = $archive->statName(course_structure::FILENAME) !== false
                ? course_structure::FILENAME : self::TINCAN_MANIFEST;
            $manifeststat = $archive->statName($manifestname);
            if ($manifeststat === false) {
                throw new \moodle_exception('error_package_notincan', 'mod_nextpool');
            }
            $manifestlimit = $manifestname === course_structure::FILENAME ? course_structure::MAX_SIZE : self::MAX_MANIFEST_SIZE;
            if ($manifeststat['size'] > $manifestlimit) {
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
                        if ($name === $manifestname) {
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
        if ($manifestname === course_structure::FILENAME) {
            return self::cmi5_manifest(course_structure::parse($xml, $names));
        }
        $manifest = self::read_tincan($xml);
        $launchfile = self::strip_query($manifest['launch']);
        if (!path::is_safe($launchfile) || str_ends_with($launchfile, '/') || !isset($names[$launchfile])) {
            throw new \moodle_exception('error_package_launch', 'mod_nextpool', '', s($manifest['launch']));
        }
        return ['format' => self::FORMAT_TINCAN] + $manifest;
    }

    /**
     * Check a cmi5 course structure file without package (q217, cmi5 14.2): every unit URL must be absolute.
     *
     * @param string $path Absolute path of the file.
     * @return array See cmi5_manifest().
     * @throws \moodle_exception error_package_notzip if the file is neither a ZIP nor a course structure.
     */
    private static function validate_standalone(string $path): array {
        $size = is_readable($path) ? filesize($path) : false;
        if ($size === false || $size === 0 || $size > course_structure::MAX_SIZE) {
            throw new \moodle_exception('error_package_notzip', 'mod_nextpool');
        }
        $xml = (string) file_get_contents($path);
        if (!course_structure::is_course_structure(substr($xml, 0, 4096))) {
            throw new \moodle_exception('error_package_notzip', 'mod_nextpool');
        }
        return self::cmi5_manifest(course_structure::parse($xml, null), true);
    }

    /**
     * Launch data of a cmi5 version in the shape of validate(), plus the course structure.
     *
     * @param array $structure Parsed course structure, see course_structure.
     * @param bool $standalone Whether the version is the course structure file without package.
     * @return array{format:string,activityid:string,title:string,description:string,standalone:bool,structure:array}
     *     activityid is the publisher id of the course; title and description in the current language (q218).
     */
    private static function cmi5_manifest(array $structure, bool $standalone = false): array {
        $course = $structure['course'];
        return [
            'format' => self::FORMAT_CMI5,
            'activityid' => $course['id'],
            'title' => course_structure::text($course['title']),
            'description' => course_structure::text($course['description']),
            'standalone' => $standalone,
            'structure' => $structure,
        ];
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
            if (!empty($manifest['standalone'])) {
                // A course structure without package: keep it as cmi5.xml, so that get_manifest() reads it like any.
                $fs->delete_area_files($contextid, 'local_nextpool', version_manager::FILEAREA_XAPIPACKAGE, $version->id);
                $fs->create_file_from_storedfile([
                    'contextid' => $contextid,
                    'component' => 'local_nextpool',
                    'filearea' => version_manager::FILEAREA_XAPIPACKAGE,
                    'itemid' => (int) $version->id,
                    'filepath' => '/',
                    'filename' => course_structure::FILENAME,
                    'userid' => h5p_guard::get_owner(),
                ], $zip);
            } else if (!self::is_extracted($contextid, (int) $version->id)) {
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
        $cmi5 = self::get_file($item, (int) $version->id, course_structure::FILENAME);
        if ($cmi5) {
            return self::get_cmi5_manifest($cmi5, (int) $version->id);
        }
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
     * Launch data of an unpacked cmi5 version; the parsed structure is cached per version (p220-j).
     *
     * Unit URLs were checked when the version was accepted; whether an external address is still allowed is checked
     * again at each launch (FR-M09-26), so the structure is read here without the address list.
     *
     * @param \stored_file $file cmi5.xml of the version.
     * @param int $versionid Version id.
     * @return array|null See cmi5_manifest(); null if the file is too large or invalid.
     */
    private static function get_cmi5_manifest(\stored_file $file, int $versionid): ?array {
        $cache = \cache::make('mod_nextpool', 'cmi5manifest');
        $cached = $cache->get($versionid);
        if (is_array($cached)) {
            return self::cmi5_manifest($cached['structure'], $cached['standalone']);
        }
        if ($file->get_filesize() > course_structure::MAX_SIZE) {
            return null;
        }
        try {
            $structure = course_structure::parse_unchecked($file->get_content());
        } catch (\moodle_exception $e) {
            return null;
        }
        $standalone = !self::has_other_files($file, $versionid);
        $cache->set($versionid, ['structure' => $structure, 'standalone' => $standalone]);
        return self::cmi5_manifest($structure, $standalone);
    }

    /**
     * Whether the unpacked area of a version has files besides cmi5.xml (else it is a course structure alone).
     *
     * @param \stored_file $file cmi5.xml of the version.
     * @param int $versionid Version id.
     * @return bool
     */
    private static function has_other_files(\stored_file $file, int $versionid): bool {
        $files = get_file_storage()->get_area_files(
            $file->get_contextid(),
            'local_nextpool',
            version_manager::FILEAREA_XAPIPACKAGE,
            $versionid,
            'id',
            false
        );
        return count($files) > 1;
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
        $fs = get_file_storage();
        foreach ([course_structure::FILENAME, self::TINCAN_MANIFEST] as $manifest) {
            if ($fs->file_exists($contextid, 'local_nextpool', version_manager::FILEAREA_XAPIPACKAGE, $versionid, '/', $manifest)) {
                return true;
            }
        }
        return false;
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
