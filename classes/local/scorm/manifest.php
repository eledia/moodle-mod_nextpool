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
 * Explicit, fail-closed SCORM 2004 4th Edition manifest profile.
 *
 * @package mod_nextpool
 * @copyright 2026 eLeDia GmbH
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class manifest {
    /** @var string Content packaging namespace. */
    private const CP = 'http://www.imsglobal.org/xsd/imscp_v1p1';
    /** @var string Sequencing namespace. */
    private const SS = 'http://www.imsglobal.org/xsd/imsss';
    /** @var string SCORM namespace. */
    private const ADL = 'http://www.adlnet.org/xsd/adlcp_v1p3';

    /**
     * Parse a supported package; never silently omit sequencing constructs.
     * @param string $xml Manifest content.
     * @param string[] $files Available archive file paths.
     * @return array Normalised engine input and resource mapping.
     */
    public static function parse(string $xml, array $files): array {
        if (strlen($xml) > 1048576 || preg_match('/<!\s*(DOCTYPE|ENTITY)/i', $xml)) {
            guard::reject('xml');
        }
        $previous = libxml_use_internal_errors(true);
        try {
            $document = new \DOMDocument();
            if (!$document->loadXML($xml, LIBXML_NONET) || $document->doctype) {
                guard::reject('xml');
            }
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
        $root = $document->documentElement;
        if ($root->localName !== 'manifest' || $root->namespaceURI !== self::CP) {
            guard::reject('manifest');
        }
        $xpath = new \DOMXPath($document);
        $xpath->registerNamespace('cp', self::CP);
        if (trim($xpath->evaluate('string(/cp:manifest/cp:metadata/cp:schemaversion)')) !== '2004 4th Edition') {
            guard::reject('edition');
        }
        // Unsupported extensions are rejected, including nested manifests and xml:base.
        foreach ($xpath->query('//*') as $node) {
            if ($node->hasAttributeNS('http://www.w3.org/XML/1998/namespace', 'base')) {
                guard::reject('unsupported-xml-base');
            }
            if ($node->localName === 'manifest' && $node !== $root) {
                guard::reject('unsupported-submanifest');
            }
            if ($node->namespaceURI !== self::CP && $node->namespaceURI !== self::SS) {
                // Metadata is descriptive; extensions affecting delivery are not ignored.
                $parent = $node;
                while ($parent instanceof \DOMElement && $parent->localName !== 'metadata') {
                    $parent = $parent->parentNode;
                }
                if (!($parent instanceof \DOMElement)) {
                    guard::reject('unsupported-extension');
                }
            }
        }
        $attributes = [
            'manifest' => ['identifier', 'version'], 'metadata' => [], 'schema' => [], 'schemaversion' => [],
            'organizations' => ['default'], 'organization' => ['identifier', 'structure'],
            'item' => ['identifier', 'identifierref', 'isvisible', 'parameters'], 'title' => [],
            'resources' => [], 'resource' => ['identifier', 'type', 'href', 'scormType'], 'file' => ['href'],
            'sequencing' => [], 'controlMode' => ['choice', 'choiceExit', 'flow', 'forwardOnly',
                'useCurrentAttemptObjectiveInfo', 'useCurrentAttemptProgressInfo'],
        ];
        foreach ($xpath->query('//*') as $node) {
            $parent = $node->parentNode;
            while ($parent instanceof \DOMElement && $parent->localName !== 'metadata') {
                $parent = $parent->parentNode;
            }
            if ($parent instanceof \DOMElement) {
                continue;
            }
            if (!isset($attributes[$node->localName])) {
                guard::reject('unsupported-element');
            }
            foreach ($node->attributes as $attribute) {
                if (
                    $attribute->namespaceURI === 'http://www.w3.org/2001/XMLSchema-instance' &&
                        $attribute->localName === 'schemaLocation'
                ) {
                    continue;
                }
                if (
                    !in_array($attribute->localName, $attributes[$node->localName], true) ||
                        ($attribute->namespaceURI && !($node->localName === 'resource' &&
                        $attribute->localName === 'scormType' && $attribute->namespaceURI === self::ADL))
                ) {
                    guard::reject('unsupported-attribute');
                }
            }
        }
        $resources = [];
        foreach ($xpath->query('/cp:manifest/cp:resources/cp:resource') as $node) {
            $id = self::identifier($node);
            if (isset($resources[$id])) {
                guard::reject('duplicate-resource');
            }
            $type = $node->getAttributeNS(self::ADL, 'scormType');
            if (!in_array($type, ['sco', 'asset'], true) || $node->getAttribute('type') !== 'webcontent') {
                guard::reject('resource-type');
            }
            $href = $node->getAttribute('href');
            // Launch parameters are separate from resource identity.
            $parts = explode('?', $href, 2);
            $path = guard::path($parts[0]);
            if (!in_array($path, $files, true)) {
                guard::reject('missing-resource');
            }
            foreach ($node->childNodes as $child) {
                if ($child instanceof \DOMElement && $child->localName === 'file') {
                    if (!in_array(guard::path($child->getAttribute('href')), $files, true)) {
                        guard::reject('missing-file');
                    }
                } else if ($child instanceof \DOMElement && $child->localName !== 'metadata') {
                    guard::reject('unsupported-resource-child');
                }
            }
            $resources[$id] = ['type' => $type, 'path' => $path, 'query' => $parts[1] ?? ''];
        }
        $organisations = $xpath->query('/cp:manifest/cp:organizations');
        if ($organisations->length !== 1) {
            guard::reject('organisation');
        }
        $default = $organisations->item(0)->getAttribute('default');
        $selected = null;
        foreach ($xpath->query('/cp:manifest/cp:organizations/cp:organization') as $node) {
            if ($node->getAttribute('identifier') === $default) {
                if ($selected) {
                    guard::reject('duplicate-organisation');
                }
                $selected = $node;
            }
        }
        if (!$selected) {
            guard::reject('organisation');
        }
        $seen = [];
        $activities = [];
        $walk = static function (\DOMElement $node, int $depth) use (&$walk, &$seen, &$activities, $resources): array {
            if ($depth > 32 || count($seen) >= 2000) {
                guard::reject('manifest-size');
            }
            $id = self::identifier($node);
            if (isset($seen[$id])) {
                guard::reject('duplicate-activity');
            }
            $seen[$id] = true;
            $item = ['id' => $id, 'title' => $id];
            $ref = $node->getAttribute('identifierref');
            if ($ref !== '') {
                if (!isset($resources[$ref])) {
                    guard::reject('resource-reference');
                }
                if ($resources[$ref]['type'] !== 'sco') {
                    guard::reject('unsupported-asset-activity');
                }
                $activities[$id] = $resources[$ref] + ['parameters' => $node->getAttribute('parameters')];
            }
            foreach ($node->childNodes as $child) {
                if (!$child instanceof \DOMElement) {
                    continue;
                }
                if ($child->namespaceURI === self::CP && $child->localName === 'title') {
                    $item['title'] = trim($child->textContent);
                } else if ($child->namespaceURI === self::CP && $child->localName === 'item') {
                    $item['children'][] = $walk($child, $depth + 1);
                } else if ($child->namespaceURI === self::SS && $child->localName === 'sequencing') {
                    $item += self::sequencing($child);
                } else if ($child->localName !== 'metadata') {
                    guard::reject('unsupported-item-child');
                }
            }
            if ($ref !== '' && !empty($item['children'])) {
                guard::reject('container-resource');
            }
            if ($node->hasAttribute('isvisible')) {
                $item['isVisible'] = self::boolean($node->getAttribute('isvisible'));
            }
            return $item;
        };
        $tree = $walk($selected, 0);
        if (!$activities) {
            guard::reject('empty-package');
        }
        // Collection references need full resolution before they can be supported.
        if ($xpath->query('//*[local-name()="sequencingCollection"]')->length) {
            guard::reject('unsupported-sequencing-collection');
        }
        return ['edition' => '2004 4th Edition', 'profile' => 1, 'tree' => $tree, 'activities' => $activities];
    }

    /**
     * Parse the supported control-mode subset, explicitly rejecting other rules.
     * @param \DOMElement $node Sequencing element.
     * @return array
     */
    private static function sequencing(\DOMElement $node): array {
        if ($node->attributes->length) {
            guard::reject('unsupported-sequencing-reference');
        }
        $result = [];
        foreach ($node->childNodes as $child) {
            if (!$child instanceof \DOMElement) {
                continue;
            }
            if ($child->namespaceURI !== self::SS || $child->localName !== 'controlMode') {
                guard::reject('unsupported-sequencing-rule');
            }
            foreach ($child->attributes as $attribute) {
                $allowed = ['choice', 'choiceExit', 'flow', 'forwardOnly',
                    'useCurrentAttemptObjectiveInfo', 'useCurrentAttemptProgressInfo'];
                if (!in_array($attribute->name, $allowed, true)) {
                    guard::reject('unsupported-control');
                }
                $result['sequencingControls'][$attribute->name] = self::boolean($attribute->value);
            }
        }
        return $result;
    }

    /**
     * Validate an XML identifier.
     * @param \DOMElement $node Element.
     * @return string
     */
    private static function identifier(\DOMElement $node): string {
        $id = $node->getAttribute('identifier');
        if (!preg_match('/^[A-Za-z_][A-Za-z0-9_.-]{0,199}$/D', $id)) {
            guard::reject('identifier');
        }
        return $id;
    }

    /**
     * Parse an XML boolean without silently accepting invalid values.
     * @param string $value XML value.
     * @return bool
     */
    private static function boolean(string $value): bool {
        if (!in_array($value, ['true', 'false', '1', '0'], true)) {
            guard::reject('boolean');
        }
        return $value === 'true' || $value === '1';
    }
}
