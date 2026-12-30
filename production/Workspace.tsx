import React, { useEffect, useRef, useState } from 'react';
import { Prompt, useHistory, useLocation, useParams } from 'react-router-dom';
import { basename, dirname, join } from 'path';
import CodeMirror from 'codemirror';
import { findModeByFilename } from '@/components/elements/CodemirrorEditor';
import { ServerContext } from '@/state/server';
import { usePermissions } from '@/plugins/usePermissions';
import { hashToPath, encodePathSegments } from '@/helpers';
import { httpErrorToHuman } from '@/api/http';
import getFile from '@/api/server/files/getFileContents';
import saveFile from '@/api/server/files/saveFileContents';
import loadDirectory, { FileObject } from '@/api/server/files/loadDirectory';
import modes from '@/modes';
import ImagePreview, { isImage } from './ImagePreview';
import ImageIcon from './Icon';
import { FontAwesomeIcon as Icon } from '@fortawesome/react-fontawesome';
import { faFolder, faFileAlt, faColumns, faSearch, faTimes, faSave, faPlus, faCopy } from '@fortawesome/free-solid-svg-icons';

interface Tab { path: string; doc: CodeMirror.Doc; mode: string; saved: number; fresh: boolean }
const dirty = (tab: Tab) => !tab.doc.isClean(tab.saved);
const unsaved = 'Discard unsaved changes?';

function Folder({ uuid, path, active, openFile, canRead }: {
    uuid: string; path: string; active: string; openFile: (path: string) => void; canRead: boolean;
}) {
    const [items, setItems] = useState<FileObject[]>([]);
    const [error, setError] = useState('');
    useEffect(() => {
        let live = true;
        setItems([]); setError('');
        loadDirectory(uuid, path).then(files => {
            if (live) setItems(files.sort((a,b) => Number(a.isFile) - Number(b.isFile) || a.name.localeCompare(b.name)));
        }).catch(err => { if (live) setError(httpErrorToHuman(err)); });
        return () => { live = false; };
    }, [uuid, path]);
    return <>
        {error && <p role="alert">{error}</p>}
        {items.map(file => {
            const child = join(path, file.name);
            if (canRead && isImage(file)) return <ImagePreview key={child} name={file.name} path={child} className="code-leaf">
                <ImageIcon name="image"/>{file.name}
            </ImagePreview>;
            return file.isFile ?
                <button type="button" className="code-leaf" key={child} title={file.name}
                    aria-current={active === child ? 'page' : undefined}
                    disabled={!canRead || !file.isEditable()} onClick={() => openFile(child)}>
                    <Icon icon={faFileAlt}/>{file.name}
                </button> :
                <Branch key={child} path={child} uuid={uuid} active={active} openFile={openFile} canRead={canRead}/>;
        })}
    </>;
}

function Branch(props: React.ComponentProps<typeof Folder>) {
    const inside = props.active.startsWith(props.path + '/');
    const [expanded, setExpanded] = useState(inside);
    useEffect(() => { if (inside) setExpanded(true); }, [inside]);
    return <details open={expanded} onToggle={e => setExpanded(e.currentTarget.hasAttribute('open'))}>
        <summary><Icon icon={faFolder}/>{basename(props.path)}</summary>
        {expanded && <Folder {...props}/>}
    </details>;
}

export default function Workspace() {
    const { action } = useParams<{ action: string }>();
    const { hash } = useLocation();
    const server = ServerContext.useStoreState(s => s.server.data!);
    const [list, read, create, update] = usePermissions(['file.read', 'file.read-content', 'file.create', 'file.update']);
    const allowed = action === 'new' ? create : read;
    return allowed ? <Editor key={JSON.stringify([server.uuid,action,hash,list,read,create,update])}
        uuid={server.uuid} serverName={server.name} base={'/server/' + server.id + '/files'}
        list={list} read={read} create={create} update={update} fresh={action === 'new'} path={hashToPath(hash)}/>
        : <p role="alert">You do not have access to this file.</p>;
}

function Editor({ uuid, serverName, base, list, read, create, update, fresh, path }: {
    uuid: string; serverName: string; base: string; list: boolean; read: boolean;
    create: boolean; update: boolean; fresh: boolean; path: string;
}) {
    const history = useHistory();
    const surface = useRef<HTMLDivElement>(null);
    const cm = useRef<CodeMirror.Editor>();
    const [tabs, setTabs] = useState<Tab[]>([]);
    const [active, setActive] = useState<Tab>();
    const [busy, setBusy] = useState(false);
    const [message, setMessage] = useState('');
    const [position, setPosition] = useState('');
    const [, refresh] = useState(0);
    const [wrap, setWrap] = useState(false);
    const [visible, show] = useState(list && window.innerWidth > 820);
    useEffect(() => {
        const mobile = window.matchMedia('(max-width: 820px)');
        const onChange = () => show(list && !mobile.matches);
        mobile.addEventListener('change', onChange);
        return () => mobile.removeEventListener('change', onChange);
    }, [list]);
    const [treeVersion, reloadTree] = useState(0);
    const live = useRef(true);
    const serial = useRef(0);
    // Panel 1.11.11 checks file.create on /files/write and file.update in its edit UI.
    const write = !!active && create && (active.fresh || update);
    const hasChanges = tabs.some(dirty);
    const folder = active ? dirname(active.path) : fresh ? path : dirname(path);
    const exit = () => history.push(base + '#' + encodePathSegments(folder));

    function select(tab: Tab) {
        setActive(tab);
        setMessage('');
        if (window.innerWidth <= 820) show(false);
    }
    async function open(name: string, isNew = false) {
        if (busy || (isNew ? !create : !read)) return;
        const existing = tabs.find(tab => tab.path === name);
        if (existing) return select(existing);
        setBusy(true);
        try {
            const text = isNew ? '' : await getFile(uuid, name);
            if (!live.current) return;
            const mode = findModeByFilename(name)?.mime || 'text/plain';
            const doc = new CodeMirror.Doc(text, mode);
            const tab = { path: name, doc, mode, fresh: isNew, saved: doc.changeGeneration() };
            setTabs(prev => [...prev, tab]);
            select(tab);
        } catch (e) { if (live.current) setMessage(httpErrorToHuman(e)); }
        finally { if (live.current) setBusy(false); }
    }
    function newFile() {
        open(join(folder, 'Untitled-' + ++serial.current), true);
    }
    function close(tab: Tab) {
        if (busy) return;
        if (tabs.length === 1) return exit();
        if (dirty(tab) && !window.confirm(unsaved)) return;
        const next = tabs.filter(item => item !== tab);
        setTabs(next);
        if (tab === active) select(next[next.length - 1]);
    }
    async function save() {
        if (!active || !write || busy) return;
        const tab = active;
        let target = tab.path;
        if (tab.fresh) {
            const name = window.prompt('Save file as', basename(tab.path));
            if (!name) return;
            if (name === '.' || name === '..' || /[\\/\x00]/.test(name)) return setMessage('Invalid file name.');
            target = join(dirname(tab.path), name);
            if (tabs.some(other => other !== tab && other.path === target)) return setMessage('Already open in another tab.');
        }
        const snapshot = tab.doc.changeGeneration(true);
        const content = tab.doc.getValue();
        setBusy(true);
        try {
            if (tab.fresh && !list && !window.confirm('Cannot check whether this file already exists. Saving may overwrite ' + target + '. Continue?')) return;
            if (tab.fresh && list) {
                const files = await loadDirectory(uuid, dirname(tab.path));
                if (files.some(f => f.name === basename(target))) throw new Error('File already exists. Open it from Explorer.');
            }
            if (!live.current) return;
            await saveFile(uuid, target, content);
            if (!live.current) return;
            if (tab.fresh) reloadTree(v => v + 1);
            if (tab.fresh) {
                tab.mode = findModeByFilename(target)?.mime || tab.mode;
                cm.current?.setOption('mode',tab.mode);
            }
            tab.path = target;
            if (tab.fresh && !update) cm.current?.setOption('readOnly', true);
            tab.fresh = false;
            tab.saved = snapshot;
            setMessage('');
            refresh(v => v + 1);
        } catch (e) { if (live.current) setMessage(httpErrorToHuman(e)); }
        finally { if (live.current) setBusy(false); }
    }
    useEffect(() => {
        live.current = true;
        const host = surface.current!;
        const options = {
            lineNumbers: true, lineWrapping: false, tabSize: 4, indentUnit: 4,
            readOnly: true, matchBrackets: true, foldGutter: true,
            gutters: ['CodeMirror-linenumbers', 'CodeMirror-foldgutter'],
        };
        const editor = CodeMirror(host, options);
        cm.current = editor;
        editor.on('cursorActivity', () => {
            const cursor = editor.getCursor();
            setPosition('Ln ' + (cursor.line + 1) + ', Col ' + (cursor.ch + 1));
        });
        editor.on('changes', () => refresh(v => v + 1));
        if (fresh) open(join(path, 'Untitled-' + ++serial.current), true);
        else open(path);
        return () => { live.current = false; host.replaceChildren(); };
    }, []);
    useEffect(() => {
        if (!active || !cm.current) return;
        cm.current.swapDoc(active.doc);
        cm.current.setOption('readOnly', !write);
        cm.current.focus();
    }, [active, write]);
    useEffect(() => { cm.current?.refresh(); }, [visible]);
    useEffect(() => { cm.current?.setOption('lineWrapping', wrap); }, [wrap]);
    useEffect(() => {
        const warn = (e: BeforeUnloadEvent) => {
            if (hasChanges || busy) { e.preventDefault(); e.returnValue = ''; }
        };
        const shortcut = (e: KeyboardEvent) => {
            if (document.querySelector('.hk-image-preview[open]')) return;
            const key = e.key.toLowerCase();
            if (e.altKey && key === 'z') { e.preventDefault(); setWrap(w => !w); }
            if (!e.ctrlKey && !e.metaKey) return;
            if (key === 's') { e.preventDefault(); save(); }
            if (key === 'b' && list) { e.preventDefault(); show(v => !v); }
        };
        window.addEventListener('beforeunload', warn);
        window.addEventListener('keydown', shortcut);
        return () => {
            window.removeEventListener('beforeunload', warn);
            window.removeEventListener('keydown', shortcut);
        };
    }, [active, busy, hasChanges, write]);
    return <div id="code-workspace" className="hk-production-editor" data-explorer={visible ? 'show' : 'hide'}>
        <Prompt when={hasChanges || busy} message={busy ? 'A file operation is in progress. Leave anyway?' : unsaved}/>
        <div className="code-bar">
            {list && <button title="Toggle Explorer" aria-expanded={visible} onClick={() => show(!visible)}><Icon icon={faColumns}/></button>}
            <span id="code-server">{serverName}</span>
            {create && <button title="New file" disabled={busy} onClick={newFile}><Icon icon={faPlus}/></button>}
            <button title="Find" onClick={() => cm.current?.execCommand('find')}><Icon icon={faSearch}/></button>
            <button id="code-wrap" aria-pressed={wrap} onClick={() => setWrap(!wrap)}>Wrap</button>
            {write && <button id="save-editor-btn" disabled={busy} onClick={save}><Icon icon={faSave}/>Save</button>}
            <button title="Back to Files" onClick={exit}><Icon icon={faTimes}/></button>
        </div>
        <div className="code-body">
            {list && <aside className="code-explorer"><h2>Explorer</h2>
                <Folder key={treeVersion} path="/" uuid={uuid} active={active?.path || path} openFile={open} canRead={read}/>
            </aside>}
            <div className="code-main">
                <div id="code-tabs">{tabs.map(tab => <div key={tab.path}>
                    <Icon icon={faFileAlt}/>
                    <button title={tab.path} disabled={busy} aria-pressed={active === tab} onClick={() => select(tab)}>
                        {basename(tab.path)}{dirty(tab) && ' •'}
                    </button>
                    <button title={'Close ' + tab.path} onClick={() => close(tab)}>×</button>
                </div>)}</div>
                <div className="code-location">
                    <div id="code-path">/home/container{active?.path || path}</div>
                    <button id="code-copy" title="Copy path" onClick={async () => {
                        try { await navigator.clipboard.writeText('/home/container' + (active?.path || path)); setMessage('Path copied'); }
                        catch { setMessage('Clipboard unavailable'); }
                    }}><Icon icon={faCopy}/></button>
                </div>
                <div id="code-surface" ref={surface}/>
            </div>
        </div>
        <div className="code-status">
            <span id="code-info" role="status" title={message} data-state={active && dirty(active) ? 'dirty' : write ? 'saved' : 'readonly'}>
                {message || (busy ? 'Working…' : !write ? 'Read only' : active && dirty(active) ? 'Unsaved changes' : active?.fresh ? 'New file' : 'Saved')}
            </span>
            <button onClick={() => cm.current?.execCommand('jumpToLine')}>{position}</button>
            <span>Spaces: 4</span><span>UTF-8</span>
            {active && <select id="code-mode" aria-label="Language" value={active.mode} onChange={e => {
                active.mode = e.target.value;
                cm.current?.setOption('mode', active.mode);
                refresh(v => v + 1);
            }}>{modes.map(m => <option key={m.name + m.mime} value={m.mime}>{m.name}</option>)}</select>}
        </div>
    </div>;
}

