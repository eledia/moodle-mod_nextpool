// This file is part of Moodle - http://moodle.org/
// GPL v3 or later. Copyright 2026 eLeDia GmbH.
// Standalone smoke test of the actual PHP-generated SCORM runtime against both pinned engines.
// Run: node mod_nextpool/tests/preview_runtime_test.cjs
// PHP's URL/escaping helpers are stubbed only to render the runtime without a Moodle installation.
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const assert = require('node:assert/strict');
const {execFileSync} = require('node:child_process');
const plugin = path.resolve(__dirname, '..');
const source = path.join(plugin, 'classes/local/preview/scorm.php');
const php = String.raw`
class moodle_url {
    public function __construct(private string $url) {}
    public function out(bool $escaped = true): string { return $this->url; }
}
function s(string $text): string { return htmlspecialchars($text, ENT_QUOTES); }
require $argv[1];
echo \mod_nextpool\local\preview\scorm::runtime_script();
`;
const html = execFileSync('php', ['-r', php, source], {encoding: 'utf8'});
let requests = 0;
const prohibitNetwork = () => {
    requests++;
    throw new Error('Preview attempted a network request');
};
const context = {
    console, setTimeout, clearTimeout, setInterval, clearInterval, Date, performance,
    XMLHttpRequest: function() { prohibitNetwork(); },
    fetch: prohibitNetwork,
    addEventListener() {}, removeEventListener() {}, location: {href: 'https://example.org/preview'},
    navigator: {sendBeacon: prohibitNetwork},
};
context.window = context;
context.self = context;
vm.createContext(context);
for (const match of html.matchAll(/<script(?: src="([^"]+)")?>([\s\S]*?)<\/script>/g)) {
    const code = match[1]
        ? fs.readFileSync(path.join(plugin, 'thirdparty/scorm-again', path.basename(match[1])), 'utf8')
        : match[2];
    vm.runInContext(code, context);
}
assert.equal(context.API.LMSInitialize(''), 'true');
assert.equal(context.API.LMSSetValue('cmi.core.lesson_status', 'completed'), 'true');
assert.equal(context.API.LMSSetValue('cmi.suspend_data', 'bookmark'), 'true');
assert.equal(context.API.LMSCommit(''), 'true');
assert.equal(context.API.LMSGetValue('cmi.suspend_data'), 'bookmark');
assert.equal(context.API.LMSFinish(''), 'true');
assert.equal(context.API_1484_11.Initialize(''), 'true');
assert.equal(context.API_1484_11.SetValue('cmi.completion_status', 'completed'), 'true');
assert.equal(context.API_1484_11.SetValue('cmi.suspend_data', 'bookmark'), 'true');
assert.equal(context.API_1484_11.Commit(''), 'true');
assert.equal(context.API_1484_11.GetValue('cmi.suspend_data'), 'bookmark');
assert.equal(context.API_1484_11.Terminate(''), 'true');
assert.equal(requests, 0);
console.log('12 SCORM API operations passed; 0 network requests');
