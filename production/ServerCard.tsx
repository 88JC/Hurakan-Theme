import React, { useEffect, useState } from 'react';
import { preferences } from './preferences';
import { Link } from 'react-router-dom';
import getServer, { Server } from '@/api/server/getServer';
import getUsage, { ServerStats } from '@/api/server/getServerResourceUsage';
import { ip, mbToBytes } from '@/lib/formatters';
import Icon from './Icon';
import Endpoint from './Endpoint';
import serverSubtitle from './serverSubtitle';

function QuickActions({server, endpoint}: {server: Server; endpoint: string}) {
    const [permissions, setPermissions] = useState<string[]>([]);
    const [notice, setNotice] = useState('');
    const root = '/server/' + server.id;
    const allows = (group: string) => permissions.some(p => p === '*' || p.startsWith(group + '.'));
    useEffect(() => {
        let live = true;
        getServer(server.id).then(([, access]) => { if (live) setPermissions(access); })
            .catch(() => { if (live) setNotice('Cannot load permissions'); });
        return () => { live = false; };
    }, [server.id]);
    return <div className="hk-quick-links">
        <Link to={root}>Open Console</Link>
        {allows('file') && <Link to={root + '/files'}>Open File Manager</Link>}
        {allows('backup') && <Link to={root + '/backups'}>Manage Backups</Link>}
        {endpoint && <button type="button" onClick={async () => {
            try { await navigator.clipboard.writeText(endpoint); setNotice('Copied'); }
            catch { setNotice('Copy unavailable'); }
        }}>Copy Address</button>}
        {notice && <small role="status">{notice}</small>}
    </div>;
}

function Meter({ label, value, limit, cpu = false }: { label: string; value?: number; limit: number; cpu?: boolean }) {
    const gib = (n: number) => n / (1024 ** 3);
    const percent = limit && value !== undefined ? Math.min(100, Math.round(value / limit * 100)) : 0;
    const usage = value === undefined ? '—' : cpu ? value.toFixed(1) + '%' : gib(value).toFixed(1);
    const capacity = label === 'Memory' ? gib(limit).toFixed(1) : String(gib(limit));
    return <div className="metric-pill hk-meter">
        <div className="metric-pill-head"><span><Icon name={cpu ? 'console' : label === 'Memory' ? 'layers' : 'folder'}/>{label}</span>
            <span>{limit ? cpu ? '/' + limit + '%' : value === undefined ? '—' : percent + '%' : 'Unlimited'}</span>
        </div>
        <div className="metric-pill-val">{usage}{!cpu && (limit ? ' / ' + capacity + ' GiB' : ' GiB / Unlimited')}</div>
        {!!limit && value !== undefined && <div className="mini-meter"><div style={{width: percent + '%'}}/></div>}
    </div>;
}

export default function ServerCard({ server }: { server: Server }) {
    const [menu, setMenu] = useState(false);
    const container = React.useRef<HTMLDivElement>(null);
    useEffect(() => {
        if (!menu) return;
        const outside = (e: Event) => { if (!container.current?.contains(e.target as Node)) setMenu(false); };
        const escape = (e: KeyboardEvent) => { if (e.key === 'Escape') setMenu(false); };
        document.addEventListener('pointerdown', outside);
        document.addEventListener('focusin', outside);
        document.addEventListener('keydown', escape);
        return () => {
            document.removeEventListener('pointerdown', outside);
            document.removeEventListener('focusin', outside);
            document.removeEventListener('keydown', escape);
        };
    }, [menu]);
    const [stats, setStats] = useState<ServerStats>();
    const [failed, setFailed] = useState(false);
    const blocked = server.status || server.isTransferring || server.isNodeUnderMaintenance;
    useEffect(() => {
        let stopped = false;
        let timer: number;
        async function refresh() {
            if (!document.hidden) {
                try {
                    const next = await getUsage(server.uuid);
                    if (!stopped) { setStats(next); setFailed(false); }
                } catch { if (!stopped) setFailed(true); }
            }
            if (!stopped) timer = window.setTimeout(refresh, 30000);
        }
        if (!blocked) refresh();
        return () => { stopped = true; window.clearTimeout(timer); };
    }, [server.uuid, blocked]);
    const usage = blocked || failed ? undefined : stats;
    const state = server.isNodeUnderMaintenance ? 'maintenance' : server.isTransferring ? 'transferring' :
        server.status || (failed ? 'unavailable' : usage?.isSuspended ? 'suspended' : usage?.status || 'loading');
    const address = server.allocations.find(a => a.isDefault);
    const endpoint = address ? (address.alias || ip(address.ip)) + ':' + address.port : '';
    const quick = preferences.quick_actions !== '0';
    return <div className="hk-card-wrap" ref={container} onContextMenu={quick ? e => { e.preventDefault(); setMenu(true); } : undefined}>
        <Link to={'/server/' + server.id} className="hk-card hk-server-card" data-state={state} data-status={state}>
        <div className="server-card-top">
            <div className="server-open-btn">
                <span className="server-icon-box"><Icon name="servers"/></span>
                <div className="server-text">
                    <strong>{server.name}</strong>
                    <div className="server-desc">{serverSubtitle(server.node, server.description)}
                        <span className="uuid-chip">{server.id}</span>
                    </div>
                </div>
            </div>
            <span className="hk-card-state">{state.replace(/_/g, ' ')}</span>
        </div>
        <div className="server-card-metrics">
            <div className="metric-pill">
                <div className="metric-pill-head"><span><Icon name="network"/>Endpoint</span><span>{server.node}</span></div>
                <div className="metric-pill-val">{endpoint ? <Endpoint value={endpoint} inCard/> : '—'}</div>
            </div>
            <Meter label="CPU" cpu value={usage?.cpuUsagePercent} limit={server.limits.cpu}/>
            <Meter label="Memory" value={usage?.memoryUsageInBytes} limit={mbToBytes(server.limits.memory)}/>
            <Meter label="Disk" value={usage?.diskUsageInBytes} limit={mbToBytes(server.limits.disk)}/>
        </div>
        </Link>
        {quick && <button className="card-menu-btn" type="button" aria-expanded={menu} aria-label={'Quick actions for ' + server.name}
            onClick={() => setMenu(!menu)}><Icon name="dots"/></button>}
        {menu && <QuickActions endpoint={endpoint} server={server}/>}
    </div>;
}
