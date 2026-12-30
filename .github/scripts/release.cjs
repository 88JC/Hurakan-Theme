const { execFileSync } = require('node:child_process');
const { writeFileSync, appendFileSync } = require('node:fs');

const stable = /^v(0|[1-9]\d*)\.(0|[1-9]\d*)\.(0|[1-9]\d*)$/;

function plan(previous, messages) {
    const version = stable.exec(previous);
    if (!version) throw new Error('Expected a stable vMAJOR.MINOR.PATCH release');
    const groups = [[], [], []];
    for (const message of messages) {
        const [subject] = message.split(/\r?\n/);
        const header = /^(\w[\w-]*)(?:\(([^)]+)\))?(!)?:\s+(.+)$/.exec(subject);
        const breaking = /^BREAKING[ -]CHANGE:\s*(.+)$/m.exec(message);
        const type = header?.[1];
        const level = breaking || header?.[3] ? 0 : type === 'feat' ? 1 : ['fix', 'perf', 'revert'].includes(type) ? 2 : -1;
        if (level < 0) continue;
        const scope = header?.[2] ? header[2] + ': ' : '';
        const summary = scope + (header?.[4] || subject);
        groups[level].push('- ' + summary + (breaking ? ' — ' + breaking[1] : ''));
    }
    const bump = groups.findIndex(group => group.length);
    if (bump < 0) return null;
    const parts = version.slice(1).map(Number);
    parts[bump]++;
    parts.fill(0, bump + 1);
    const headings = ['Breaking changes', 'New features', 'Fixes and improvements'];
    const changes = groups.map((group, i) => group.length ? '### ' + headings[i] + '\n\n' + group.join('\n') : '')
        .filter(Boolean).join('\n\n');
    return { tag: 'v' + parts.join('.'), changes };
}

if (require.main === module) {
    const previous = process.argv[2];
    if (!stable.test(previous)) throw new Error('Invalid latest release tag');
    const git = (...args) => execFileSync('git', args, { encoding: 'utf8' });
    git('merge-base', '--is-ancestor', previous, 'HEAD');
    const messages = git('log', '--reverse', '-z', '--format=%B', previous + '..HEAD').split('\0');
    const next = plan(previous, messages);
    if (!next) {
        console.log('No release needed since ' + previous);
    } else {
        const url = process.env.GITHUB_SERVER_URL + '/' + process.env.GITHUB_REPOSITORY;
        const notes = [
            next.changes,
            '### Installation',
            'Back up your Panel files and database. Download **panel.tar.gz** and verify it against **panel.tar.gz.sha256**.',
            '[Installation guide](' + url + '/blob/' + next.tag + '/README.md#installation) | ' +
                '[Full changelog](' + url + '/compare/' + previous + '...' + next.tag + ')',
        ];
        writeFileSync('release-notes.md', notes.join('\n\n') + '\n');
        appendFileSync(process.env.GITHUB_OUTPUT, 'tag=' + next.tag + '\n');
        console.log(previous + ' -> ' + next.tag);
    }
}

module.exports = plan;
