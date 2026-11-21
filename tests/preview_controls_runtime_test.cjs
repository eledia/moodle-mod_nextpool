// This file is part of Moodle - http://moodle.org/
// GPL v3 or later. Copyright 2026 eLeDia GmbH.
// Execute the actual PHP-generated preview controls; only the HTML wrapping helper is stubbed.
const assert = require('node:assert/strict');
const {execFileSync} = require('node:child_process');
const path = require('node:path');
const vm = require('node:vm');
const php = String.raw`
namespace mod_nextpool\local {
    class launcher {
        public static function insert_script(string $html, string $script): string { return $script . $html; }
        public static function add_compat_script(string $html): string { return $html; }
    }
}
namespace {
    require $argv[1];
    echo \mod_nextpool\local\preview\delivery::prepare_html('');
}
`;
const html = execFileSync('php', ['-r', php, path.resolve(__dirname, '../classes/local/preview/delivery.php')], {
    encoding: 'utf8',
});
const script = html.match(/<script>([\s\S]*?)<\/script>/)[1];
const listeners = {};
const parentMessages = [];
const childMessages = [];
let paused = 0;
const parent = {postMessage: (data) => parentMessages.push(data)};
const child = {postMessage: (data) => childMessages.push(data)};
const context = {
    parent,
    setTimeout: (callback) => callback(),
    document: {querySelectorAll: (selector) => selector === 'iframe'
        ? [{contentWindow: child}] : [{pause: () => paused++}]},
    addEventListener: (name, callback) => { listeners[name] = callback; },
};
context.window = context;
vm.runInNewContext(script, context);
listeners.message({source: child, data: {source: 'local_nextpool_preview', type: 'escape'}});
assert.equal(parentMessages.length, 1, 'Escape from an embedded package frame must reach the modal parent.');
assert.equal(parentMessages[0].type, 'escape');
listeners.message({source: {}, data: {source: 'local_nextpool_preview', type: 'escape'}});
assert.equal(parentMessages.length, 1, 'Unrelated windows must not relay Escape.');
listeners.message({source: parent, data: {type: 'pause'}});
assert.equal(paused, 1);
assert.equal(childMessages.length, 1, 'Pause must reach nested package frames.');
assert.equal(childMessages[0].type, 'pause');
listeners.message({source: child, data: {type: 'pause'}});
assert.equal(paused, 1, 'Only the owning parent may pause this frame.');
listeners.keydown({key: 'Escape', defaultPrevented: true});
assert.equal(parentMessages.length, 1, 'A handled Escape must not close the preview.');
listeners.keydown({key: 'Escape', defaultPrevented: false});
assert.equal(parentMessages.length, 2);
console.log('Nested preview Escape, pause forwarding and source checks passed.');
