import React, { useEffect, useState } from 'react';
import { NavLink, useLocation } from 'react-router-dom';
import Icon from './Icon';
import { preferences } from './preferences';
import { useStoreState } from '@/state/hooks';
import SearchContainer from '@/components/dashboard/search/SearchContainer';
import Can from '@/components/elements/Can';
import http from '@/api/http';

const icons: Record<string, string> = {
    Servers: 'servers', Dashboard: 'home', Console: 'console', Files: 'folder', Databases: 'database', Schedules: 'clock',
    Users: 'users', Backups: 'archive', Network: 'network', Startup: 'rocket', Settings: 'sliders', Activity: 'activity',
    Account: 'user', 'API Credentials': 'key', 'SSH Keys': 'key', 'Admin Panel': 'cogs'
};
export const NavLabel = ({ name }: { name?: string }) => <><Icon name={icons[name || ''] || 'columns'}/><span>{name}</span></>;
interface Props { server?: string }

const shortcutNames = ['Dashboard', 'Console', 'Files', 'Databases', 'Schedules', 'Users', 'Backups', 'Network', 'Startup'];

function NavGroup({ label, children }: React.PropsWithChildren<{ label: string }>) {
    const [expanded, setExpanded] = useState(true);
    const { pathname } = useLocation();
    const links = React.useRef<HTMLDivElement>(null);
    useEffect(() => {
        if (links.current?.querySelector('a.active')) setExpanded(true);
    }, [pathname]);
    return <section className="hk-nav-group" aria-label={label}>
        <button type="button" aria-expanded={expanded} onClick={() => setExpanded(!expanded)}>{label}</button>
        <div ref={links}>{children}</div>
    </section>;
}

// Keep the router's Can wrappers intact so permissions continue to update live.
function serverGroups(children: React.ReactNode) {
    const server: React.ReactNode[] = [];
    const configuration: React.ReactNode[] = [];
    let manage: React.ReactNode;
    function add(item: React.ReactNode) {
        if (!React.isValidElement<{ href?: string; children?: React.ReactNode }>(item)) return;
        if (item.type === 'div' || item.type === React.Fragment) {
            React.Children.forEach(item.props.children, add);
        } else if (item.type === 'a' && item.props.href?.startsWith('/admin/servers/view/')) {
            manage = <a href={item.props.href} target="_blank" rel="noopener noreferrer" title="Manage Server">
                <Icon name="external"/><span>Manage Server</span>
            </a>;
        } else {
            const link = item.type === Can ? item.props.children : item;
            const title = React.isValidElement<{ title?: string }>(link) ? link.props.title : undefined;
            const group = title && ['Network', 'Startup', 'Settings', 'Activity'].includes(title)
                ? configuration : server;
            group.push(item);
        }
    }
    React.Children.forEach(children, add);
    return { server, configuration, manage };
}

export default function Navigation({ server, children }: React.PropsWithChildren<Props>) {
    const location = useLocation();
    const [open, setOpen] = useState(false);
    const rootAdmin = useStoreState(state => state.user.data!.rootAdmin);
    const [compact, setCompact] = useState(preferences.sidebar === 'compact' ||
        (preferences.sidebar !== 'expanded' && !server));
    const [loggingOut, setLoggingOut] = useState(false);
    const rail = React.useRef<HTMLElement>(null);
    const dialog = React.useRef<HTMLDialogElement>(null);
    const [available, setAvailable] = useState<string[]>([]);
    const shortcutLink = (name: string) => rail.current?.querySelector<HTMLAnchorElement>('a[title="' + name + '"]');
    const showShortcuts = () => {
        setAvailable(shortcutNames.filter(name => shortcutLink(name)));
        dialog.current?.showModal();
    };
    useEffect(() => {
        const handleKey = (e: KeyboardEvent) => {
            if (e.defaultPrevented || e.repeat || e.ctrlKey || e.metaKey || dialog.current?.open) return;
            if (document.querySelector('dialog[open], [role="dialog"], #modal-portal > div > *, #code-workspace')) return;
            if (e.target instanceof Element && e.target.closest('input, textarea, select, [contenteditable=true], .xterm')) return;
            if (e.key === '?' && !e.altKey) {
                e.preventDefault();
                showShortcuts();
            } else if (e.altKey && !e.shiftKey && /^[1-9]$/.test(e.key)) {
                const link = shortcutLink(shortcutNames[Number(e.key) - 1]);
                if (link) { e.preventDefault(); link.click(); setOpen(false); }
            }
        };
        window.addEventListener('keydown', handleKey);
        return () => window.removeEventListener('keydown', handleKey);
    }, []);
    const signOut = () => {
        if (loggingOut) return;
        setLoggingOut(true);
        http.post('/auth/logout').finally(() => window.location.assign('/'));
    };
    useEffect(() => setOpen(false), [location.pathname, location.hash]);
    useEffect(() => {
        if (!open) return;
        const close = (e: KeyboardEvent) => { if (e.key === 'Escape') setOpen(false); };
        const resize = () => { if (window.innerWidth > 820) setOpen(false); };
        window.addEventListener('keydown', close);
        window.addEventListener('resize', resize);
        return () => {
            window.removeEventListener('keydown', close);
            window.removeEventListener('resize', resize);
        };
    }, [open]);
    const servers = <NavLink exact title="Servers" to="/"><NavLabel name="Servers"/></NavLink>;
    const account = <NavLink title="Account" to="/account"><NavLabel name="Account"/></NavLink>;
    const admin = rootAdmin && <a title="Admin Panel" href="/admin"><NavLabel name="Admin Panel"/></a>;
    const groups = server ? serverGroups(children) : null;
    return <>
        {open && <button className="hk-shade" aria-label="Close menu" onClick={() => setOpen(false)}/>}
        <aside ref={rail} className={'hk-links' + (open ? ' open' : '') + (compact ? ' compact' : '')} aria-label="Navigation">
            <header>Navigation
                <button className="hk-collapse" aria-expanded={!compact} title={compact ? 'Expand sidebar' : 'Collapse sidebar'}
                    onClick={() => setCompact(!compact)}><Icon name="columns"/></button>
                <button className="hk-dismiss" aria-label="Close navigation" onClick={() => setOpen(false)}><Icon name="close"/></button>
            </header>
            <div className="hk-nav-scroll">
                <NavLink exact title="Dashboard" to="/"><NavLabel name="Dashboard"/></NavLink>
                {groups && <>
                    <NavGroup label="Server">{groups.server}</NavGroup>
                    <NavGroup label="Configuration">{groups.configuration}</NavGroup>
                </>}
                {rootAdmin && groups && <NavGroup label="Administration">
                    {groups.manage}
                    {admin}
                </NavGroup>}
                {!!preferences.links?.length && <NavGroup label="Links">
                    {preferences.links.map(({url, label, icon}, index) => (
                        <a href={url} key={index} target="_blank" rel="noopener noreferrer" title={label}>
                            <Icon name={icon}/><span>{label}</span>
                        </a>
                    ))}
                </NavGroup>}
            </div>
            {!server && admin}
            {account}
            <button className="hk-nav-search" type="button" title="Shortcuts" aria-haspopup="dialog" onClick={showShortcuts}>
                <Icon name="keyboard"/><span>Shortcuts</span>
            </button>
            <SearchContainer/>
            <button className="hk-nav-search hk-sign-out" type="button" title="Sign Out" disabled={loggingOut} onClick={signOut}>
                <Icon name="logout"/><span>Sign Out</span>
            </button>
        </aside>
        <dialog ref={dialog} className="hk-shortcuts" aria-labelledby="hk-shortcuts-title">
            <h2 id="hk-shortcuts-title">Keyboard Shortcuts</h2>
            {available.map(name => <div key={name}>{name === 'Dashboard' ? 'Servers' : name}
                <kbd>Alt + {shortcutNames.indexOf(name) + 1}</kbd></div>)}
            <div>Open shortcuts <kbd>?</kbd></div>
            <div>Close dialog or menu <kbd>Esc</kbd></div>
            <button type="button" onClick={() => dialog.current?.close()}>Close</button>
        </dialog>
        {!server && location.pathname.startsWith('/account') && <div className="hk-account-head">
            <header className="hk-page-heading">
                <h1>Account</h1>
                <small>Manage your account security, API credentials, SSH keys, and activity.</small>
            </header>
            <nav aria-label="Account sections">{children}</nav>
        </div>}
        <nav className="hk-dock" aria-label={server ? 'Server navigation' : 'Dashboard navigation'}>
            {servers}
            {server ? <>
                <NavLink exact to={server}><Icon name="console"/>Console</NavLink>
                <Can action="file.*"><NavLink to={server + '/files'}><Icon name="folder"/>Files</NavLink></Can>
            </> : account}
            <button aria-expanded={open} onClick={() => setOpen(!open)}><Icon name="menu"/>Menu</button>
        </nav>
    </>;
}
