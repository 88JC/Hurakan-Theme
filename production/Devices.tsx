import React, { useEffect, useRef, useState } from 'react';
import http, { httpErrorToHuman } from '@/api/http';
import PageContentBlock from '@/components/elements/PageContentBlock';
import Icon from './Icon';

type Device = { id: string; agent: string; ip: string; seen: number; current: boolean };
type Devices = { sessions: Device[]; email: boolean };

function describe({ agent, current }: Device) {
    const browsers: [RegExp, string][] = [
        [/Edg(?:e|A|iOS)?\//, 'Edge'], [/OPR\//, 'Opera'], [/SamsungBrowser\//, 'Samsung Internet'],
        [/Firefox\/|FxiOS\//, 'Firefox'], [/Brave\//, 'Brave'], [/HeadlessChrome\//, 'Headless Chrome'],
        [/Chrome\/|CriOS\//, 'Chromium-based browser'], [/Safari\//, 'Safari'],
    ];
    const systems: [RegExp, string][] = [
        [/Android/, 'Android'], [/iPhone|iPod/, 'iOS'], [/iPad/, 'iPadOS'], [/Windows/, 'Windows'],
        [/Macintosh/, 'macOS'], [/CrOS/, 'ChromeOS'], [/Linux/, 'Linux'],
    ];
    const browser = current && 'brave' in navigator ? 'Brave' : browsers.find(([re]) => re.test(agent))?.[1] || 'Browser';
    const os = systems.find(([re]) => re.test(agent))?.[1];
    return os ? browser + ' on ' + os : browser;
}

function Seen({ device }: { device: Device }) {
    const date = new Date(device.seen * 1000);
    const day = date.toDateString() === new Date().toDateString() ? 'Today' :
        date.toLocaleDateString(undefined, { month: 'short', day: 'numeric' });
    return <time dateTime={date.toISOString()} title={date.toLocaleString()}>
        {day} · {date.toLocaleTimeString(undefined, { hour: '2-digit', minute: '2-digit' })}
    </time>;
}

function Session({ device, revoke }: { device: Device; revoke?: () => void }) {
    const mobile = /Android|iPhone|iPod|iPad|Mobile/.test(device.agent);
    return <article className={device.current ? 'hk-this-device' : 'hk-other-device'}>
        <div className="hk-session-row">
            <span className="hk-device-icon">
                <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                    strokeWidth="1.65" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
                    {mobile ? <><rect x="6" y="2" width="12" height="20" rx="3"/><path d="M11 18h2"/></> :
                        <><rect x="2" y="4" width="20" height="13" rx="2"/><path d="M12 17v4m-4 0h8"/></>}
                </svg>
            </span>
            <div className="hk-device-name">
                {device.current && <span className="hk-this-label">This device</span>}
                <strong>{describe(device)}</strong>
                <small><Icon name="clock"/>Last seen <Seen device={device}/></small>
            </div>
            {revoke && <button className="hk-revoke" onClick={revoke}><Icon name="logout"/>Sign out</button>}
        </div>
        <details>
            <summary>Session details</summary>
            <dl>
                <dt>IP address</dt><dd>{device.ip}</dd>
                <dt>User agent</dt><dd>{device.agent || 'Unavailable'}</dd>
            </dl>
        </details>
    </article>;
}

export default function AccountDevices() {
    const [data, set] = useState<Devices>();
    const [pending, wait] = useState(false);
    const [error, fail] = useState('');
    const [limit, show] = useState(5);
    const [target, select] = useState<Device>();
    const dialog = useRef<HTMLDialogElement>(null);
    async function refresh(action?: { id: string } | { email: boolean }) {
        wait(true);
        fail('');
        try {
            const url = '/hurakan/devices';
            const result = await (action ? http.post(url, action) : http.get(url));
            set(result.data);
        } catch (e) { fail(httpErrorToHuman(e)); }
        finally { wait(false); }
    }
    useEffect(() => { refresh(); }, []);
    useEffect(() => { if (target) dialog.current?.showModal(); }, [target]);
    const current = data?.sessions.find(d => d.current);
    const others = (data?.sessions || []).filter(d => !d.current).sort((a,b) => b.seen - a.seen);

    return <PageContentBlock title="Devices">
        <section className="hk-devices" aria-label="Devices and sessions">
            <header>
                <h2>Devices &amp; sessions</h2>
                <button disabled={pending} onClick={() => refresh()}><Icon name="restart"/>{pending ? 'Updating…' : 'Refresh'}</button>
            </header>
            {error && <p role="alert">{error}</p>}
            {data && <>
                <div className="hk-device-top">
                    {current && <Session device={current}/>}
                    <div className="hk-login-alerts">
                        <span className="hk-device-icon"><Icon name="bell"/></span>
                        <div>
                            <strong id="hk-alerts-title">Sign-in alerts</strong>
                            <p id="hk-alerts-help">Email me when a new browser signs in.</p>
                        </div>
                        <button role="switch" aria-labelledby="hk-alerts-title" aria-describedby="hk-alerts-help"
                            aria-checked={data.email} disabled={pending} onClick={() => refresh({ email: !data.email })}/>
                    </div>
                </div>
                <section className="hk-session-list">
                    <h3>Other sessions <span>{others.length}</span></h3>
                    {!others.length && <p>No other browser sessions.</p>}
                    {others.slice(0, limit).map(device => <Session key={device.id} device={device}
                        revoke={() => { if (!pending) select(device); }}/>)}
                    {others.length > 5 && <button className="hk-more-sessions" onClick={() => show(limit < others.length ? limit + 5 : 5)}>
                        {limit < others.length ? 'Show more sessions' : 'Show fewer sessions'}
                    </button>}
                </section>
            </>}
            <dialog ref={dialog} aria-labelledby="hk-signout-title" onClose={() => select(undefined)}>
                <h3 id="hk-signout-title">Sign out this session?</h3>
                {target && <strong>{describe(target)} · <Seen device={target}/></strong>}
                <p>This also clears remembered sign-ins on other browsers. You’ll stay signed in on this device.</p>
                <div>
                    <button onClick={() => dialog.current?.close()}>Cancel</button>
                    <button className="hk-revoke" disabled={!target || pending} onClick={() => {
                        if (target) refresh({ id: target.id });
                        dialog.current?.close();
                    }}>Sign out</button>
                </div>
            </dialog>
        </section>
    </PageContentBlock>;
}
