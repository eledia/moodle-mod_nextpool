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

namespace mod_nextpool\local\cmi5;

use mod_nextpool\local\package;
use mod_nextpool\local\path;

/**
 * cmi5 course structure (cmi5.xml): parser, checks and data model (cmi5 13, 14; FR-M09-01, -02, -29 to -31).
 *
 * The XML must conform to the CourseStructure.xsd of cmi5 "Quartz" (shipped in thirdparty/cmi5). All values are
 * trimmed (cmi5 13.1). Titles and descriptions keep all their languages (q218); text() picks one.
 *
 * The parsed structure is a plain array (cacheable):
 * - course: id, hash, title (lang => text), description (lang => text)
 * - blocks: list of id, hash, parent (hash or null), order, title, description
 * - units: list in document order of id, hash, parent (block hash or null), order, title, description, url, external,
 *   launchmethod, moveon, masteryscore (float|null), launchparameters (string|null), entitlementkey (string|null),
 *   activitytype (string|null)
 * - languages: languages that occur, in order of first use
 *
 * @package   mod_nextpool
 * @copyright 2026 eLeDia GmbH
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class course_structure {
    /** @var string Namespace of the course structure. */
    public const NS = 'https://w3id.org/xapi/profiles/cmi5/v1/CourseStructure.xsd';

    /** @var string File name of the course structure in a package (cmi5 14.0). */
    public const FILENAME = 'cmi5.xml';

    /** @var int Largest course structure in bytes (p220-h). */
    public const MAX_SIZE = 10485760;

    /** @var string Launch method: the unit needs its own window. */
    public const LAUNCH_OWNWINDOW = 'OwnWindow';

    /** @var string Launch method: the platform chooses (default). */
    public const LAUNCH_ANYWINDOW = 'AnyWindow';

    /**
     * Short stable hash of a publisher id, used in the platform's ids (adr35).
     *
     * @param string $publisherid Id from the course structure.
     * @return string 16 hex characters.
     */
    public static function hash(string $publisherid): string {
        return substr(sha1($publisherid), 0, 16);
    }

    /**
     * Whether an XML document is a cmi5 course structure (root courseStructure in the cmi5 namespace).
     *
     * @param string $xml Start of the document is enough.
     * @return bool
     */
    public static function is_course_structure(string $xml): bool {
        return (bool) preg_match('~<(?:[A-Za-z_][\w.-]*:)?courseStructure\b[^>]*' . preg_quote(self::NS, '~') . '~s', $xml);
    }

    /**
     * Parse and check a course structure.
     *
     * @param string $xml Content of cmi5.xml.
     * @param array|null $files Paths in the package (path => true) to check relative unit URLs; null for a course
     *     structure without package, where every URL must be absolute (cmi5 14.2, q217).
     * @param string|null $hosts Setting cmi5externalhosts for absolute URLs; null for the stored one.
     * @return array See the class comment.
     * @throws \moodle_exception With a string of mod_nextpool if the structure is not valid.
     */
    public static function parse(string $xml, ?array $files, ?string $hosts = null): array {
        return self::read($xml, $files, $hosts, true);
    }

    /**
     * Parse a course structure that was checked when its version was accepted, without checking unit URLs again.
     *
     * @param string $xml Content of cmi5.xml.
     * @return array See the class comment.
     * @throws \moodle_exception If the XML is not a valid course structure.
     */
    public static function parse_unchecked(string $xml): array {
        return self::read($xml, null, null, false);
    }

    /**
     * Parse a course structure.
     *
     * @param string $xml Content of cmi5.xml.
     * @param array|null $files Paths in the package; null for a course structure without package.
     * @param string|null $hosts Setting cmi5externalhosts; null for the stored one.
     * @param bool $checkurls Whether unit URLs are checked against the package and the address list.
     * @return array See the class comment.
     * @throws \moodle_exception If the structure is not valid.
     */
    private static function read(string $xml, ?array $files, ?string $hosts, bool $checkurls): array {
        if (strlen($xml) > self::MAX_SIZE || preg_match('/<!\s*(DOCTYPE|ENTITY)/i', $xml)) {
            throw new \moodle_exception('error_package_xml', 'mod_nextpool');
        }
        $dom = new \DOMDocument();
        $previous = libxml_use_internal_errors(true);
        try {
            $loaded = $dom->loadXML($xml, LIBXML_NONET);
            $valid = $loaded && $dom->schemaValidate(self::get_schema_path(), LIBXML_NONET);
            $errors = libxml_get_errors();
            libxml_clear_errors();
        } finally {
            libxml_use_internal_errors($previous);
        }
        if (!$loaded) {
            throw new \moodle_exception('error_package_xml', 'mod_nextpool');
        }
        if (!$valid) {
            $first = $errors ? trim($errors[0]->message) . ' (line ' . $errors[0]->line . ')' : '';
            throw new \moodle_exception('error_cmi5_schema', 'mod_nextpool', '', s($first));
        }
        $root = $dom->documentElement;
        $structure = ['course' => null, 'blocks' => [], 'units' => [], 'languages' => []];
        $ids = [];
        foreach (self::children($root) as $child) {
            if ($child->localName === 'course') {
                $id = self::id($child, $ids);
                $structure['course'] = [
                    'id' => $id,
                    'hash' => self::hash($id),
                    'title' => self::texts($child, 'title', $structure['languages']),
                    'description' => self::texts($child, 'description', $structure['languages']),
                ];
            }
        }
        self::walk($root, null, $structure, $ids, $checkurls ? ['files' => $files, 'hosts' => $hosts] : null);
        if (!$structure['units']) {
            throw new \moodle_exception('error_cmi5_nounit', 'mod_nextpool');
        }
        return $structure;
    }

    /**
     * Text of a language map in the best language: the user's language, then its main language, then the first.
     *
     * @param array $texts Language => text, as parse() returns them; '' for a langstring without language.
     * @param string|null $lang Moodle language code; null for the current language.
     * @return string
     */
    public static function text(array $texts, ?string $lang = null): string {
        if (!$texts) {
            return '';
        }
        $lang = strtolower(str_replace('_', '-', $lang ?? current_language()));
        $main = explode('-', $lang)[0];
        foreach ([$lang, $main] as $wanted) {
            foreach ($texts as $code => $text) {
                if (strtolower((string) $code) === $wanted) {
                    return $text;
                }
            }
        }
        foreach ($texts as $code => $text) {
            if (explode('-', strtolower((string) $code))[0] === $main) {
                return $text;
            }
        }
        return reset($texts);
    }

    /**
     * Summary of the moveOn rules of a package for teachers (M09.AC09), e.g. "3 learning units: 2 × completed and
     * passed, 1 × completed".
     *
     * @param array $structure Course structure.
     * @return string
     */
    public static function rules_summary(array $structure): string {
        $counts = array_count_values(array_column($structure['units'], 'moveon'));
        $parts = [];
        foreach ($counts as $moveon => $count) {
            $parts[] = $count . ' × ' . get_string('cmi5moveon_' . strtolower($moveon), 'mod_nextpool');
        }
        return get_string('cmi5rulessummary', 'mod_nextpool', (object) [
            'units' => count($structure['units']),
            'rules' => implode(', ', $parts),
        ]);
    }

    /**
     * A unit by its hash.
     *
     * @param array $structure Parsed structure.
     * @param string $hash Unit hash.
     * @return array|null
     */
    public static function get_unit(array $structure, string $hash): ?array {
        foreach ($structure['units'] as $unit) {
            if ($unit['hash'] === $hash) {
                return $unit;
            }
        }
        return null;
    }

    /**
     * Absolute path of the shipped schema.
     *
     * @return string
     */
    public static function get_schema_path(): string {
        return dirname(__DIR__, 3) . '/thirdparty/cmi5/CourseStructure.xsd';
    }

    /**
     * Collect the units and blocks below an element in document order.
     *
     * @param \DOMElement $element courseStructure or block.
     * @param string|null $parent Hash of the enclosing block.
     * @param array $structure Structure, filled in place.
     * @param array $ids Ids seen so far (id => true), filled in place.
     * @param array|null $check files (paths in the package, null without package) and hosts (setting
     *     cmi5externalhosts, null for the stored one) to check unit URLs; null to skip the check.
     */
    private static function walk(
        \DOMElement $element,
        ?string $parent,
        array &$structure,
        array &$ids,
        ?array $check
    ): void {
        foreach (self::children($element) as $child) {
            if ($child->localName === 'block') {
                $id = self::id($child, $ids);
                $hash = self::hash($id);
                $structure['blocks'][] = [
                    'id' => $id,
                    'hash' => $hash,
                    'parent' => $parent,
                    'order' => count($structure['blocks']) + count($structure['units']),
                    'title' => self::texts($child, 'title', $structure['languages']),
                    'description' => self::texts($child, 'description', $structure['languages']),
                ];
                self::walk($child, $hash, $structure, $ids, $check);
            } else if ($child->localName === 'au') {
                $structure['units'][] = self::unit($child, $parent, $structure, $ids, $check);
            }
        }
    }

    /**
     * One assignable unit.
     *
     * @param \DOMElement $au au element.
     * @param string|null $parent Hash of the enclosing block.
     * @param array $structure Structure (languages are added).
     * @param array $ids Ids seen so far.
     * @param array|null $check See walk().
     * @return array
     * @throws \moodle_exception If the launch URL is not allowed or the file is missing.
     */
    private static function unit(
        \DOMElement $au,
        ?string $parent,
        array &$structure,
        array &$ids,
        ?array $check
    ): array {
        $id = self::id($au, $ids);
        $url = trim((string) self::child_text($au, 'url'));
        $external = external_hosts::is_absolute($url);
        if ($check !== null) {
            self::check_url($url, $external, $check['files'], $check['hosts']);
        }
        $mastery = trim($au->getAttribute('masteryScore'));
        $launchparameters = self::child_text($au, 'launchParameters');
        $entitlementkey = self::child_text($au, 'entitlementKey');
        $activitytype = trim($au->getAttribute('activityType'));
        return [
            'id' => $id,
            'hash' => self::hash($id),
            'parent' => $parent,
            'order' => count($structure['blocks']) + count($structure['units']),
            'title' => self::texts($au, 'title', $structure['languages']),
            'description' => self::texts($au, 'description', $structure['languages']),
            'url' => $url,
            'external' => $external,
            'launchmethod' => trim($au->getAttribute('launchMethod')) ?: self::LAUNCH_ANYWINDOW,
            'moveon' => trim($au->getAttribute('moveOn')) ?: 'NotApplicable',
            'masteryscore' => $mastery === '' ? null : (float) $mastery,
            'launchparameters' => $launchparameters === null ? null : trim($launchparameters),
            'entitlementkey' => $entitlementkey === null ? null : trim($entitlementkey),
            'activitytype' => $activitytype === '' ? null : $activitytype,
        ];
    }

    /**
     * Check the launch URL of a unit: an absolute URL must be on the address list, a relative one must name a file
     * of the package (cmi5 14.1, 14.2; q207, q217).
     *
     * @param string $url Launch URL.
     * @param bool $external Whether it is absolute.
     * @param array|null $files Paths in the package; null for a course structure without package.
     * @param string|null $hosts Setting cmi5externalhosts; null for the stored one.
     * @throws \moodle_exception If the URL is not allowed.
     */
    private static function check_url(string $url, bool $external, ?array $files, ?string $hosts): void {
        if ($external) {
            if (!external_hosts::is_allowed($url, $hosts)) {
                throw new \moodle_exception('error_cmi5_external', 'mod_nextpool', '', s($url));
            }
            return;
        }
        $file = package::strip_query($url);
        $inpackage = $files !== null && path::is_safe($file) && !str_ends_with($file, '/') && isset($files[$file]);
        if (!$inpackage) {
            $error = $files === null ? 'error_cmi5_relativeurl' : 'error_package_launch';
            throw new \moodle_exception($error, 'mod_nextpool', '', s($url));
        }
    }

    /**
     * The trimmed id attribute; ids must be unique in the structure (cmi5 13.1.4).
     *
     * @param \DOMElement $element Element with an id attribute.
     * @param array $ids Ids seen so far, filled in place.
     * @return string
     * @throws \moodle_exception If the id is used twice.
     */
    private static function id(\DOMElement $element, array &$ids): string {
        $id = trim($element->getAttribute('id'));
        if (isset($ids[$id])) {
            throw new \moodle_exception('error_cmi5_duplicateid', 'mod_nextpool', '', s($id));
        }
        $ids[$id] = true;
        return $id;
    }

    /**
     * Texts of a textType child (title, description) by language.
     *
     * @param \DOMElement $parent Parent element.
     * @param string $name title or description.
     * @param array $languages Languages seen so far, filled in place.
     * @return array<string,string> Language => trimmed text; '' as key for a langstring without language.
     */
    private static function texts(\DOMElement $parent, string $name, array &$languages): array {
        $texts = [];
        foreach (self::children($parent) as $child) {
            if ($child->localName !== $name) {
                continue;
            }
            foreach (self::children($child) as $langstring) {
                if ($langstring->localName !== 'langstring') {
                    continue;
                }
                $lang = trim($langstring->getAttribute('lang'));
                if (!isset($texts[$lang])) {
                    $texts[$lang] = trim(preg_replace('/\s+/u', ' ', $langstring->textContent));
                }
                if ($lang !== '' && !in_array($lang, $languages, true)) {
                    $languages[] = $lang;
                }
            }
            break;
        }
        return $texts;
    }

    /**
     * Text of the first child element in the cmi5 namespace with a local name.
     *
     * @param \DOMElement $parent Parent element.
     * @param string $name Local name.
     * @return string|null Null if there is no such child.
     */
    private static function child_text(\DOMElement $parent, string $name): ?string {
        foreach (self::children($parent) as $child) {
            if ($child->localName === $name) {
                return $child->textContent;
            }
        }
        return null;
    }

    /**
     * Child elements in the cmi5 namespace (vendor extensions in other namespaces are ignored, cmi5 13.1.5).
     *
     * @param \DOMElement $parent Parent element.
     * @return \DOMElement[]
     */
    private static function children(\DOMElement $parent): array {
        $children = [];
        foreach ($parent->childNodes as $child) {
            if ($child instanceof \DOMElement && $child->namespaceURI === self::NS) {
                $children[] = $child;
            }
        }
        return $children;
    }
}
