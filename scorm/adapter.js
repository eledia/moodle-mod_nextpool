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
 * Cookie-free SCORM runtime adapter.
 *
 * The only navigation owner. Dependencies and transport are injectable for browser tests.
 *
 * @copyright 2026 eLeDia GmbH
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
export class Player {
    constructor(Engine, initial, send, changed, deliver) {
        this.Engine = Engine;
        this.manifest = initial.manifest;
        this.state = structuredClone(initial.checkpoint);
        this.revision = initial.revision;
        this.packageid = initial.packageid;
        this.send = send;
        this.changed = changed;
        this.deliver = deliver;
        this.pending = null;
        this.preparing = false;
        this.resolving = false;
        this.next = null;
        this.makeEngine();
    }

    makeEngine() {
        this.api = new this.Engine({
            autocommit: false, useAsynchronousCommits: false, enableOfflineSupport: false,
            selfReportSessionTime: false, accumulateSessionTimeOnTerminate: true,
            alwaysSendTotalTime: true, lmsCommitUrl: 'commit', logLevel: 5,
            httpService: {
                updateSettings() {},
                processHttpRequest: () => ({result: this.preparing || this.save() ? 'true' : 'false', errorCode: this.failed ? 391 : 0}),
            },
            sequencing: {activityTree: this.manifest.tree, eventListeners: {
                onActivityDelivery: activity => { this.next = activity.id; },
            }},
        });
        this.finish = this.api.Terminate.bind(this.api);
        this.api.Terminate = parameter => this.terminate(parameter);
        const set = this.api.SetValue.bind(this.api);
        this.api.SetValue = (key, value) => {
            if (this.pending || this.resolving || this.state.transition) {
                this.api.lastErrorCode = '391';
                return 'false';
            }
            const result = set(key, value);
            if (result === 'true') this.changed('unsaved');
            return result;
        };
        if (this.state.activity) this.load(this.state.activity, true);
        if (Object.keys(this.state.sequencing).length &&
                !this.api.deserializeSequencingState(JSON.stringify(this.state.sequencing))) {
            throw new Error('recovery');
        }
    }

    load(id, replay = false) {
        this.api.reset(undefined, {preserveListeners: true, resetTotalTime: true});
        const data = structuredClone(this.state.scos[id] || {cmi: {total_time: 'PT0S'}});
        if (!replay) {
            // A new communication session starts with zero session time. Completed Terminate
            // already accumulated it; crash resumption retains the last committed session below.
            data.cmi.entry = this.state.scos[id] ? 'resume' : 'ab-initio';
        }
        this.api.loadFromJSON(data);
        if (!replay) this.api.cmi.accumulateSessionTime();
    }

    capture() {
        if (this.state.activity && this.manifest.activities[this.state.activity].type === 'sco') {
            // Keep BASE total_time and current session_time, not their sum. Replaying Terminate
            // must accumulate exactly once, including after a lost acknowledgement.
            this.state.scos[this.state.activity] = structuredClone(this.api.renderCMIToJSONObject());
        }
        this.state.sequencing = JSON.parse(this.api.serializeSequencingState());
    }

    persist(resolves) {
        if (!this.pending) {
            this.pending = {requestid: crypto.randomUUID(), revision: this.revision,
                packageid: this.packageid, checkpoint: structuredClone(this.state)};
            if (resolves) this.pending.resolves = resolves;
        }
        this.changed('saving');
        try {
            const ack = this.send(this.pending);
            if (ack.result !== 'true' || ack.errorCode !== 0 || ack.requestid !== this.pending.requestid ||
                    ack.revision !== this.pending.revision + 1) throw new Error('ack');
            this.revision = ack.revision;
            this.pending = null;
            this.failed = false;
            this.changed('saved');
            return true;
        } catch {
            this.failed = true;
            this.changed('error');
            return false;
        }
    }

    save() {
        if (this.resolving) return this.resolve();
        if (this.state.transition) return false;
        if (!this.pending) this.capture();
        return this.persist();
    }

    start() {
        if (Object.values(this.manifest.activities).some(item => item.type !== 'sco')) {
            throw new Error('unsupported-asset-launch');
        }
        if (this.state.transition) {
            // The saved prepare snapshot is the input to the same Terminate path, never a guess
            // based on the last visited resource. No package file is delivered during recovery.
            this.api.Initialize('');
            return this.perform();
        }
        if (this.state.status === 'terminated') {
            this.changed('ended');
            return true;
        }
        if (this.state.status === 'suspended') {
            if (!this.api.processNavigationRequest('resumeAll')) throw new Error('resume');
        } else if (this.state.activity) {
            this.next = this.state.activity;
        } else if (!this.api.processNavigationRequest('start')) {
            throw new Error('start');
        }
        this.state.status = 'active';
        this.state.activity = this.next;
        this.state.sequencing = JSON.parse(this.api.serializeSequencingState());
        if (!this.persist()) return false;
        this.show();
        return true;
    }

    terminate(parameter = '') {
        if (parameter !== '' || (!this.resolving && !this.api.isInitialized())) return this.finish(parameter);
        if (this.resolving) return this.resolve() ? 'true' : this.error();
        if (!this.state.transition) {
            // Flush an uncertain normal Commit first; SetValue is frozen until its receipt arrives.
            if (this.pending && !this.persist()) return this.error();
            this.capture();
            const raw = this.api.adl.nav.request;
            const match = raw.match(/^\{target=([^}]+)\}(choice|jump)$/);
            this.state.transition = {id: crypto.randomUUID(), from: this.state.activity,
                request: match ? match[2] : raw === '_none_' ? 'exit' : raw};
            if (match) this.state.transition.target = match[1];
        }
        if (!this.persist()) return this.error();
        return this.perform() ? 'true' : this.error();
    }

    perform() {
        this.next = null;
        this.preparing = true;
        let result;
        try { result = this.finish(''); } finally { this.preparing = false; }
        if (result !== 'true') {
            this.changed('error');
            return false;
        }
        const transition = this.state.transition;
        this.capture();
        this.state.transition = null;
        this.state.activity = this.next;
        this.state.status = transition.request === 'suspendAll' ? 'suspended' : this.next ? 'active' : 'terminated';
        this.state.result = this.api.getActivityTrackingData(this.manifest.tree.id);
        this.resolving = transition.id;
        return this.resolve();
    }

    resolve() {
        if (!this.persist(this.resolving)) return false;
        this.resolving = false;
        // Defer SCO replacement until its Terminate call has returned to its own stack.
        queueMicrotask(() => this.show());
        return true;
    }

    show() {
        this.delivered = true;
        if (this.state.status !== 'active') {
            this.deliver(null);
            this.changed(this.state.status === 'suspended' ? 'suspended' : 'ended');
            return;
        }
        const id = this.state.activity;
        this.load(id);
        this.deliver(id, this.api);
    }

    navigate(request) {
        if (this.resolving) return this.resolve();
        if (!this.api.isInitialized()) return false;
        if (['continue', 'previous'].includes(request) && this.api.previewNavigationRequest(request).outcome !== 'allowed') {
            return false;
        }
        if (request === 'suspendAll') this.api.SetValue('cmi.exit', 'suspend');
        return this.api.SetValue('adl.nav.request', request) === 'true' && this.terminate('') === 'true';
    }

    choose(id) {
        if (!this.manifest.activities[id] ||
                this.api.GetValue(`adl.nav.request_valid.choice.{target=${id}}`) !== 'true') return false;
        return this.api.SetValue('adl.nav.request', `{target=${id}}choice`) === 'true' && this.terminate('') === 'true';
    }

    error() {
        this.api.lastErrorCode = '391';
        return 'false';
    }
}
