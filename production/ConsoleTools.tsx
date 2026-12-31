import React, { useEffect, useRef, useState } from 'react';
import { Terminal } from 'xterm';
import Icon from './Icon';
import { preferences } from './preferences';

const statusTones = new Map([
    ['running', '52;211;153'], ['offline', '180;189;214'],
    ['starting', '125;211;252'], ['stopping', '251;191;36'],
]);

export function createPowerLogger(terminal: Terminal, prelude: string) {
    let previous: string | undefined;
    const muted = '\u001b[38;2;148;163;184m';
    const reset = '\u001b[0m';
    return (state: string) => {
        if (previous === state) return;
        const time = new Date().toTimeString().slice(0, 8);
        const tone = statusTones.get(state) || '180;189;214';
        const status = '\u001b[38;2;' + tone + 'm' + state + reset;
        const style = preferences.terminal || 'linux';
        const stamp = preferences.timestamp !== '0' && terminal.cols >= 54 ? muted + time + reset + '  ' : '';
        const prompt = style === 'minimal' ? '' : terminal.cols >= 49 ? prelude : '\u001b[38;2;155;168;255mwings' + reset + '$ ';
        const message = style !== 'minimal' && terminal.cols >= 33 ? 'Server marked as ' : 'Server ';
        terminal.writeln(stamp + prompt + message + status + '.');
        previous = state;
    };
}

export default function ConsoleTools({terminal, serverId}: {terminal: Terminal; serverId: string}) {
    const [warnings, setWarnings] = useState(false);
    const [expanded, setExpanded] = useState(false);
    const [charts, setCharts] = useState(false);
    const graphs = useRef<HTMLDetailsElement | null>(null);
    const [text, setText] = useState('');
    const ref = useRef<HTMLButtonElement>(null);
    useEffect(() => {
        const details = ref.current?.closest('.hk-live')?.querySelector<HTMLDetailsElement>('.hk-detail-graphs');
        if (!details) return;
        graphs.current = details;
        const sync = () => setCharts(details.open);
        sync();
        details.addEventListener('toggle', sync);
        return () => details.removeEventListener('toggle', sync);
    }, []);
    const download = () => {
        const buffer = terminal.buffer.active;
        const lines = Array.from({ length: buffer.length }, (_, i) => buffer.getLine(i)?.translateToString(true) || '');
        const link = document.createElement('a');
        link.href = URL.createObjectURL(new Blob([lines.join('\n')], { type: 'text/plain' }));
        link.download = serverId + '-console.txt';
        link.click();
        window.setTimeout(() => URL.revokeObjectURL(link.href), 1000);
    };
    useEffect(() => {
        if (!warnings) return;
        const read = () => {
            const buffer = terminal.buffer.active;
            const rows: string[] = [];
            for (let i = 0; i < buffer.length; i++) {
                const line = buffer.getLine(i);
                if (!line) continue;
                if (line.isWrapped && rows.length) rows[rows.length-1] += line.translateToString(true);
                else rows.push(line.translateToString(true));
            }
            setText(rows.filter(v => /warn|error|exception|fatal|failed/i.test(v)).join('\n'));
        };
        read();
        const timer = window.setInterval(read, 1000);
        return () => window.clearInterval(timer);
    }, [warnings, terminal]);
    useEffect(() => {
        const pane = ref.current?.closest('.hk-terminal-bar')?.parentElement;
        if (!expanded || !pane) return;
        pane.classList.add('hk-expanded');
        const close = (e: KeyboardEvent) => { if (e.key === 'Escape') setExpanded(false); };
        window.addEventListener('keydown', close);
        return () => {
            pane.classList.remove('hk-expanded');
            window.removeEventListener('keydown', close);
        };
    }, [expanded]);
    const screenLabel = expanded ? 'Exit full screen' : 'Full screen';
    return <div className="hk-terminal-bar">
        <div className="hk-terminal-label">
            <Icon name="console"/>Console
            <code>container@{serverId} ~</code>
        </div>
        <div className="hk-log-filters" role="group" aria-label="Log filters">
            <button type="button" aria-pressed={!warnings} onClick={() => setWarnings(false)}>All logs</button>
            <button type="button" aria-pressed={warnings} onClick={() => setWarnings(true)}>Warnings</button>
        </div>
        <button type="button" className="hk-chart-toggle" title="Toggle charts" aria-label="Show charts" aria-pressed={charts}
            onClick={() => {
                if (graphs.current) graphs.current.open = !graphs.current.open;
                if (expanded) setExpanded(false);
            }}>
            <Icon name="activity"/>
        </button>
        <button type="button" title="Download logs" aria-label="Download logs" onClick={download}>
            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 3v12m-5-5 5 5 5-5M4 15v5h16v-5"/></svg>
        </button>
        <button type="button" title="Clear logs" aria-label="Clear logs" onClick={() => { terminal.clear(); setText(''); }}>
            <Icon name="trash"/>
        </button>
        <button type="button" ref={ref} title={screenLabel} aria-label={screenLabel} aria-pressed={expanded} onClick={() => setExpanded(!expanded)}>
            <svg viewBox="0 0 24 24" aria-hidden="true"><path d={expanded ? 'M9 3v6H3m12-6v6h6M9 21v-6H3m12 6v-6h6' : 'M3 9V3h6m6 0h6v6M3 15v6h6m6 0h6v-6'}/></svg>
        </button>
        {warnings && <pre className="hk-warnings" tabIndex={0}>{text || 'No warnings in the current buffer.'}</pre>}
    </div>;
}

const levels: Record<string,string> = {
    INFO:'125;211;252', WARN:'251;191;36', WARNING:'251;191;36', ERROR:'248;113;113', DEBUG:'192;160;255',
};
export function highlightLog(line:string) {
    // Preserve output already styled by the server.
    if (line.includes('\x1b[')) return line;
    return line.replace(/\b(INFO|WARN(?:ING)?|ERROR|DEBUG)\b/i,
        label=>'\x1b[38;2;'+levels[label.toUpperCase()]+'m'+label+'\x1b[39m');
}
