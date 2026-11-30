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

/**
 * Local content-origin entry point of the SCORM runtime.
 *
 * @copyright 2026 eLeDia GmbH
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
import {Player} from './runtime?action=asset&name=adapter';
const base = location.pathname.substring(0, location.pathname.lastIndexOf('/') + 1);
const status = document.querySelector('[role="status"]');
const frame = document.querySelector('iframe');
const config = JSON.parse(document.querySelector('#configuration').textContent);
const buttons = [...document.querySelectorAll('button[data-request]')];
const choice = document.querySelector('select');
const choose = document.querySelector('[data-choose]');
let player;
const changed = key => {
    status.textContent = config.strings[key] || config.strings.error;
    choose.disabled = !player || !player.api.isInitialized() || player.failed;
    [...choice.options].forEach(option => {
        option.disabled = choose.disabled || player.api.GetValue(`adl.nav.request_valid.choice.{target=${option.value}}`) !== 'true';
    });
    buttons.forEach(button => {
        const request = button.dataset.request;
        button.disabled = !player || player.state.status !== 'active' || player.failed ||
            (['continue', 'previous'].includes(request) &&
                player.api.previewNavigationRequest(request).outcome !== 'allowed');
    });
};
const send = request => {
    const xhr = new XMLHttpRequest();
    xhr.open('POST', base + 'runtime?action=commit', false);
    xhr.setRequestHeader('Content-Type', 'application/json');
    xhr.send(JSON.stringify(request));
    if (xhr.status !== 200) throw new Error('commit');
    return JSON.parse(xhr.responseText);
};
try {
    const response = await fetch(base + 'runtime?action=state', {credentials: 'omit', cache: 'no-store'});
    if (!response.ok) throw new Error('state');
    const initial = await response.json();
    const titles = {};
    const addChoices = item => {
        titles[item.id] = item.title || item.id;
        if (initial.manifest.activities[item.id] && item.isVisible !== false) {
            choice.add(new Option(item.title || item.id, item.id));
        }
        (item.children || []).forEach(addChoices);
    };
    addChoices(initial.manifest.tree);
    player = new Player(window.Scorm2004API, initial, send, changed, (id, api) => {
        window.API_1484_11 = api;
        if (!id) {frame.removeAttribute('src'); frame.hidden = true; return;}
        const resource = initial.manifest.activities[id];
        const query = [resource.query, resource.parameters].filter(Boolean).map(v => v.replace(/^[?&]/, '')).join('&');
        frame.title = config.strings.content + ': ' + titles[id];
        frame.hidden = false;
        frame.src = base + resource.path + (query ? '?' + query : '');
        frame.focus();
    });
    const initialize = player.api.Initialize.bind(player.api);
    player.api.Initialize = parameter => {
        const result = initialize(parameter);
        changed(result === 'true' ? 'saved' : 'error');
        return result;
    };
    if (!player.start()) changed('error');
    buttons.forEach(button => button.addEventListener('click', () => {
        if (!player.navigate(button.dataset.request)) changed('error');
    }));
    choose.addEventListener('click', () => {if (!player.choose(choice.value)) changed('error');});
    document.querySelector('[data-save]').addEventListener('click', () => {
        if (player.resolving) player.resolve();
        else if (player.state.transition) player.terminate('');
        else if (!player.delivered) player.start();
        else player.api.Commit('');
    });
} catch {
    changed('error');
}
// No unload write: a closing browser cannot promise a durable synchronous acknowledgement.
