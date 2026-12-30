import React, { useEffect, useState } from 'react';
import Icon from './Icon';
import Endpoint from './Endpoint';
import { bytesToString, ip, mbToBytes } from '@/lib/formatters';
import { ServerContext } from '@/state/server';
import { SocketEvent, SocketRequest } from '@/components/server/events';
import UptimeDuration from '@/components/server/UptimeDuration';
import useWebsocketEvent from '@/plugins/useWebsocketEvent';

type Sample = { cpu: number; memory: number; disk: number; uptime: number; rx: number; tx: number; time: number };

function Sparkline({ values, sent = [] }: { values: number[]; sent?: number[] }) {
    const max = Math.max(1, ...values, ...sent);
    const points = (series: number[]) => series.map((v, i) => (i * 160 / Math.max(1, series.length - 1)) + ',' + (38 - v / max * 35)).join(' ');
    const line = points(values);
    return <svg className="resource-chart" viewBox="0 0 160 40" preserveAspectRatio="none" aria-hidden="true">
        <polygon points={'0,40 ' + line + ' 160,40'} fill="currentColor" opacity=".09"/>
        <polyline points={line} stroke="currentColor" strokeWidth="2" fill="none" vectorEffect="non-scaling-stroke"/>
        {!!sent.length && <polyline points={points(sent)} stroke="var(--hk-warning)" strokeDasharray="5 4" strokeWidth="2" fill="none" vectorEffect="non-scaling-stroke"/>}
    </svg>;
}

export default function ResourceStrip() {
    const [samples, setSamples] = useState<Sample[]>([]);
    const [feedback, setFeedback] = useState('');
    const { connected, instance } = ServerContext.useStoreState(state => state.socket);
    const server = ServerContext.useStoreState(state => state.server.data!);
    const status = ServerContext.useStoreState(state => state.status.value);
    const { limits } = server;
    const allocation = server.allocations.find(item => item.isDefault);
    const address = allocation ? (allocation.alias || ip(allocation.ip)) + ':' + allocation.port : '';
    useEffect(() => {
        setSamples([]);
        if (connected && instance) instance.send(SocketRequest.SEND_STATS);
    }, [connected, instance, server.uuid]);
    useEffect(() => {
        if (!feedback) return;
        const timer = window.setTimeout(() => setFeedback(''), 2000);
        return () => window.clearTimeout(timer);
    }, [feedback]);
    useWebsocketEvent(SocketEvent.STATS, data => {
        try {
            const raw = JSON.parse(data);
            const sample: Sample = { cpu: raw.cpu_absolute, memory: raw.memory_bytes, disk: raw.disk_bytes,
                uptime: raw.uptime || 0, rx: raw.network.rx_bytes, tx: raw.network.tx_bytes, time: Date.now() };
            if (!Object.values(sample).every(Number.isFinite)) return;
            setSamples(prev => [...prev.slice(-59), sample]);
        } catch { return; }
    });
    const last = samples[samples.length - 1];
    const rates = (key: 'rx' | 'tx') => samples.slice(1).map((s, i) => {
        const elapsed = s.time - samples[i].time;
        return elapsed > 0 ? Math.max(0, s[key] - samples[i][key]) * 1000 / elapsed : 0;
    });
    const incoming = rates('rx'), outgoing = rates('tx');
    const rate = (series: number[]) => series.length ? bytesToString(series[series.length - 1]) + '/s' : '—';
    const gib = (value: number, precision: number) => (value / (1024 ** 3)).toFixed(precision) + ' GiB';
    const cap = (limit: number) => limit ? gib(mbToBytes(limit), 1) : '∞';
    return <div className="hk-resources">
        <div className="console-meta">
            {address && <button type="button" title="Copy address" onClick={async () => {
                try { await navigator.clipboard.writeText(address); setFeedback('Copied'); }
                catch { setFeedback('Copy unavailable'); }
            }}><Endpoint value={address}/> <Icon name="copy"/></button>}
            <span role="status">{feedback}</span>
            {last && status === 'running' && <span><Icon name="uptime"/><UptimeDuration uptime={last.uptime / 1000}/></span>}
        </div>
        <div className="resource-strip">
            <section className="resource">
                <h2><Icon name="cpu"/> CPU Load</h2>
                <div><strong>{last ? last.cpu.toFixed(1)+'%' : '—'}</strong> / {limits.cpu ? limits.cpu+'%' : '∞'}</div>
                <Sparkline values={samples.map(s => s.cpu)}/>
            </section>
            <section className="resource memory">
                <h2><Icon name="memory"/> Memory</h2>
                <div><strong>{last ? gib(last.memory, 2) : '—'}</strong> / {cap(limits.memory)}</div>
                <Sparkline values={samples.map(s => s.memory)}/>
            </section>
            <section className="resource disk">
                <h2><Icon name="disk"/> Disk</h2>
                <div><strong>{last ? gib(last.disk, 1) : '—'}</strong> / {cap(limits.disk)}</div>
                <div className="disk-track"><div id="disk-fill" style={{width: (last && limits.disk ? Math.min(100, last.disk * 100 / mbToBytes(limits.disk)) : 0)+'%'}}/></div>
            </section>
            <section className="resource traffic">
                <h2><Icon name="transfer"/> Network <small>In {rate(incoming)} <b>Out {rate(outgoing)}</b></small></h2>
                <div id="stat-net"><strong>↓ {last ? bytesToString(last.rx) : '—'}</strong><strong>↑ {last ? bytesToString(last.tx) : '—'}</strong></div>
                <Sparkline values={incoming} sent={outgoing}/>
            </section>
        </div>
    </div>;
}
