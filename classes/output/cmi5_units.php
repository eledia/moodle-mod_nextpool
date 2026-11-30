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

namespace mod_nextpool\output;

use mod_nextpool\local\cmi5\course_structure;
use mod_nextpool\local\cmi5\external_hosts;
use mod_nextpool\local\cmi5\launcher;

/**
 * Learning units of a cmi5 package on the activity page (FR-M09-18, -27, -29; q215; task228).
 *
 * Units and blocks follow the outline of the package as nested lists. Up to SHOW_ALL units everything is on one page;
 * larger packages show the top level with links to one page per block, at most PAGE_SIZE items each (p220-m), without
 * JavaScript. Each unit shows its state as text, the server it is loaded from (external units) and whether it opens
 * in a new window, and has its own start button.
 *
 * @package   mod_nextpool
 * @copyright 2026 eLeDia GmbH
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class cmi5_units implements \renderable, \templatable {
    /** @var int Up to this many units the whole outline is on the activity page. */
    public const SHOW_ALL = 200;

    /** @var int Items per block page in large packages. */
    public const PAGE_SIZE = 100;

    /**
     * Constructor.
     *
     * @param \cm_info $cm Course module.
     * @param array $structure Course structure of the applied version.
     * @param array $evaluation Evaluated units by hash (satisfaction::evaluate()->units); empty for teachers' view.
     * @param string $display Display of the activity.
     * @param string $block Hash of the block page to show in a large package; '' for the top level.
     * @param int $page Page of the block, from 0.
     */
    public function __construct(
        /** @var \cm_info Course module. */
        protected \cm_info $cm,
        /** @var array Course structure. */
        protected array $structure,
        /** @var array Evaluated units by hash. */
        protected array $evaluation,
        /** @var string Display of the activity. */
        protected string $display,
        /** @var string Block page. */
        protected string $block = '',
        /** @var int Page of the block. */
        protected int $page = 0
    ) {
    }

    #[\Override]
    public function export_for_template(\renderer_base $output): array {
        $large = count($this->structure['units']) > self::SHOW_ALL;
        $parent = $large && $this->block !== '' ? $this->block : null;
        $items = $this->children($parent);
        $data = [
            'large' => $large,
            'items' => [],
            'block' => null,
            'pages' => null,
            'launchurl' => (new \moodle_url('/mod/nextpool/launch.php'))->out(false),
            'sesskey' => sesskey(),
        ];
        if ($parent !== null) {
            $block = $this->get_block($parent);
            if ($block === null) {
                $parent = null;
                $items = $this->children(null);
            } else {
                $data['block'] = [
                    'title' => course_structure::text($block['title']),
                    'backurl' => $this->url($block['parent'] ?? '')->out(false),
                ];
            }
        }
        if ($large) {
            $count = count($items);
            $pages = (int) ceil($count / self::PAGE_SIZE);
            $page = max(0, min($this->page, $pages - 1));
            $items = array_slice($items, $page * self::PAGE_SIZE, self::PAGE_SIZE);
            if ($pages > 1) {
                $data['pages'] = $output->render(new \paging_bar($count, $page, self::PAGE_SIZE, $this->url($parent ?? '')));
            }
        }
        foreach ($items as $item) {
            $data['items'][] = $this->export_item($item, !$large, 0);
        }
        return $data;
    }

    /**
     * Template data of a unit or block.
     *
     * @param array $item ['type' => unit|block] + the unit or block.
     * @param bool $nested Whether the children of a block are listed here (else the block links to its page).
     * @param int $depth Nesting depth, for the heading level.
     * @return array
     */
    private function export_item(array $item, bool $nested, int $depth): array {
        if ($item['type'] === 'block') {
            $children = [];
            if ($nested) {
                foreach ($this->children($item['hash']) as $child) {
                    $children[] = $this->export_item($child, true, $depth + 1);
                }
            }
            return [
                'isblock' => true,
                'title' => course_structure::text($item['title']),
                'heading' => min(6, 3 + $depth),
                'items' => $children,
                'url' => $nested ? null : $this->url($item['hash'])->out(false),
                'count' => $nested ? null : $this->count_units($item['hash']),
            ];
        }
        $state = $this->evaluation[$item['hash']] ?? null;
        $statekey = 'cmi5unit_notstarted';
        if ($state && $state->satisfied) {
            $statekey = 'cmi5unit_satisfied';
        } else if ($state && $state->started) {
            $statekey = 'cmi5unit_started';
        }
        $title = course_structure::text($item['title']);
        $window = launcher::opens_window($item, $this->display);
        return [
            'isblock' => false,
            'title' => $title,
            'hash' => $item['hash'],
            'cmid' => $this->cm->id,
            'state' => get_string($statekey, 'mod_nextpool'),
            'done' => $state && $state->satisfied,
            'score' => $state && $state->score !== null
                ? get_string('cmi5unit_score', 'mod_nextpool', format_float($state->score, 0)) : null,
            'host' => $item['external'] ? external_hosts::get_host($item['url']) : null,
            'window' => $window,
            'startlabel' => get_string('cmi5unit_start', 'mod_nextpool', $title),
        ];
    }

    /**
     * Units and blocks directly below a block (or at the top level), in document order.
     *
     * @param string|null $parent Block hash; null for the top level.
     * @return array[] Each with type unit or block.
     */
    private function children(?string $parent): array {
        $items = [];
        foreach ($this->structure['blocks'] as $block) {
            if ($block['parent'] === $parent) {
                $items[] = ['type' => 'block'] + $block;
            }
        }
        foreach ($this->structure['units'] as $unit) {
            if ($unit['parent'] === $parent) {
                $items[] = ['type' => 'unit'] + $unit;
            }
        }
        usort($items, fn($a, $b) => ($a['order'] ?? 0) <=> ($b['order'] ?? 0));
        return $items;
    }

    /**
     * Number of units in a block and its sub-blocks.
     *
     * @param string $hash Block hash.
     * @return int
     */
    private function count_units(string $hash): int {
        $count = 0;
        foreach ($this->children($hash) as $child) {
            $count += $child['type'] === 'block' ? $this->count_units($child['hash']) : 1;
        }
        return $count;
    }

    /**
     * A block by its hash.
     *
     * @param string $hash Block hash.
     * @return array|null
     */
    private function get_block(string $hash): ?array {
        foreach ($this->structure['blocks'] as $block) {
            if ($block['hash'] === $hash) {
                return $block;
            }
        }
        return null;
    }

    /**
     * Activity page of a block in a large package.
     *
     * @param string $block Block hash; '' for the top level.
     * @return \moodle_url
     */
    private function url(string $block): \moodle_url {
        $params = ['id' => $this->cm->id];
        if ($block !== '') {
            $params['block'] = $block;
        }
        return new \moodle_url('/mod/nextpool/view.php', $params);
    }
}
