const test = require('node:test');
const assert = require('node:assert/strict');
const plan = require('./release.cjs');

test('no release for an empty range or maintenance only', () => {
    assert.equal(plan('v1.1.0', []), null);
    assert.equal(plan('v1.1.0', ['docs: update README', 'ci: automate releases', 'chore: clean up']), null);
});

test('patch and minor changes support scopes and numeric rollover', () => {
    for (const type of ['fix', 'perf', 'revert']) {
        assert.equal(plan('v1.1.9', [type + '(files): correct menu placement']).tag, 'v1.1.10');
    }
    assert.equal(plan('v1.9.5', ['feat: preview images']).tag, 'v1.10.0');
});

test('a mixed push produces one release with grouped notes', () => {
    const result = plan('v1.1.2', ['fix: menu', 'docs: guide', 'feat(files): preview', 'fix: sidebar']);
    assert.equal(result.tag, 'v1.2.0');
    assert.match(result.changes, /files: preview/);
    assert.match(result.changes, /menu\n- sidebar/);
    assert.doesNotMatch(result.changes, /guide/);
});

test('breaking changes take priority and reset minor and patch', () => {
    for (const message of ['feat(api)!: remove option', 'refactor!: drop support',
        'fix: rename\n\nBREAKING CHANGE: change option', 'feat: rename\n\nBREAKING-CHANGE: change option']) {
        assert.equal(plan('v1.3.8', ['feat: UI', message, 'fix: menu']).tag, 'v2.0.0');
    }
});

test('reject unrecognized base versions', () => {
    assert.throws(() => plan('v1.0.0-beta.1', ['fix: typo']));
});
