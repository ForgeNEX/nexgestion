'use strict';

const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const root = path.resolve(__dirname, '..');
const source = fs.readFileSync(path.join(root, 'assets/js/core-session-security.js'), 'utf8');
const window = {
    CRM_SESSION_SECURITY_CONFIG: {
        endpoint: '/actions/security/session.php',
        csrfToken: 'test-csrf-token',
        testMode: true
    }
};
const sandbox = {
    window,
    Date,
    Math,
    Number,
    String,
    JSON,
    Promise,
    console
};

vm.runInNewContext(source, sandbox, { filename: 'core-session-security.js' });

const hooks = window.__crmSessionSecurityTestHooks;
assert.ok(hooks, 'the explicit test configuration exposes session ordering hooks');

const policy = (warningSeconds) => ({
    idle_timeout_active: true,
    security_idle_warning_seconds: warningSeconds
});
const payload = (lastActivityAt, deadlineAt, serverNow, warningSeconds) => ({
    ok: true,
    authenticated: true,
    policy: policy(warningSeconds),
    session: {
        last_activity_at: lastActivityAt,
        deadline_at: deadlineAt,
        server_now: serverNow
    }
});

assert.equal(hooks.applyServerPayload(payload(100, 160, 100, 60)), true);
assert.deepEqual(hooks.getState().deadline_at, 160);
assert.deepEqual(hooks.getState().last_activity_at, 100);

assert.equal(hooks.applyRemoteDeadline({
    type: 'session-activity',
    source: 'another-tab',
    last_activity_at: 120,
    deadline_at: 180,
    server_now: 120
}), true);
assert.deepEqual(hooks.getState().deadline_at, 180);
assert.deepEqual(hooks.getState().last_activity_at, 120);

assert.equal(hooks.applyRemoteDeadline({
    type: 'session-activity',
    source: 'delayed-tab',
    last_activity_at: 120,
    deadline_at: 140,
    server_now: 130
}), false);
assert.deepEqual(hooks.getState().deadline_at, 180);

// A response that was generated before the other tab refreshed must not put
// this tab back on its earlier activity/deadline pair.
assert.equal(hooks.applyServerPayload(payload(100, 160, 110, 60)), true);
assert.deepEqual(hooks.getState().deadline_at, 180);
assert.deepEqual(hooks.getState().last_activity_at, 120);

// Equal activity is ordered by current server time, allowing a policy change
// to shorten the deadline only when that state is current.
assert.equal(hooks.applyServerPayload(payload(120, 150, 130, 30)), true);
assert.deepEqual(hooks.getState().deadline_at, 150);
assert.deepEqual(hooks.getState().last_activity_at, 120);
assert.deepEqual(hooks.getState().policy.security_idle_warning_seconds, 30);

console.log('advanced_security_session_client_test: PASS');
