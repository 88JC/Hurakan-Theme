import React, { useEffect, useRef, useState } from 'react';
import { Settings, preferences, Picker, Markdown, Minimap, swatches, formatJSON } from './EditorTools';
import { useStoreState } from '@/state/hooks';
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
import renameFiles from '@/api/server/files/renameFiles';
import loadDirectory, { FileObject } from '@/api/server/files/loadDirectory';
import panelModes from '@/modes';
import ImagePreview, { isImage } from './ImagePreview';
import FileIcon from './FileIcon';
import { FontAwesomeIcon as Icon } from '@fortawesome/react-fontawesome';
import { faColumns, faSearch, faTimes, faSave, faPlus, faCopy } from '@fortawesome/free-solid-svg-icons';

interface Tab { path: string; doc: CodeMirror.Doc; mode: string; saved: number; original:string; revisions:{at:string;content:string}[]; fresh: boolean }
const dirty = (tab: Tab) => !tab.doc.isClean(tab.saved);
const unsaved = 'Discard unsaved changes?';

CodeMirror.defineMode('hurakan-ignore', () => ({
    token(stream: CodeMirror.StringStream) {
        if (stream.sol() && stream.eat('#')) {
            stream.skipToEnd();
            return 'comment';
        }
        if (stream.sol() && stream.eat('!')) return 'keyword';
        if (stream.match(/^\\./)) return 'string-2';
        if (stream.match(/^(?:[*?]+|\[[^\]]+\])/)) return 'atom';
        if (stream.eat('/')) return 'operator';
        stream.next();
        stream.eatWhile(/[^\\/*?\[]/);
        return stream.peek() === '/' ? 'type' : 'string';
    },
}));
CodeMirror.defineMIME('text/x-ignore', 'hurakan-ignore');

const modes = [
    ...panelModes,
    { name: 'Git Ignore', mime: 'text/x-ignore' },
    { name: 'JSX', mime: 'text/jsx' },
    { name: 'TSX', mime: 'text/typescript-jsx' },
    { name: 'Java', mime: 'text/x-java' },
    { name: 'Kotlin', mime: 'text/x-kotlin' },
    { name: 'Less', mime: 'text/x-less' },
];

function languageFor(path: string) {
    const name = basename(path);
    if (/^\.(?:git|docker|npm|eslint|prettier|hg)?ignore$/i.test(name)) return 'text/x-ignore';
    if (/^(?:\.env(?:\..*)?|\.npmrc|\.editorconfig|\.gitconfig|.*\.(?:cfg|env))$/i.test(name)) return 'text/x-properties';
    if (/^(?:\.babelrc|\.eslintrc|\.prettierrc|.*\.(?:jsonc|json5|webmanifest))$/i.test(name)) return 'application/json';
    if (/^dockerfile(?:\..*)?$/i.test(name)) return 'text/x-dockerfile';
    if (/\.(?:bashrc|zshrc|zsh|profile)$/i.test(name)) return 'text/x-sh';
    const aliases: Record<string, string> = {
        mjs: 'text/javascript', cjs: 'text/javascript', mts: 'application/typescript', cts: 'application/typescript',
        jsx: 'text/jsx', tsx: 'text/typescript-jsx', java: 'text/x-java', kt: 'text/x-kotlin', kts: 'text/x-kotlin',
        less: 'text/x-less', py3: 'text/x-python', pyi: 'text/x-python',
    };
    const ext = name.slice(name.lastIndexOf('.') + 1).toLowerCase();
    if (name.includes('.') && Object.prototype.hasOwnProperty.call(aliases, ext)) return aliases[ext];
    const match = findModeByFilename(name) || findModeByFilename(name.toLowerCase());
    return match?.mime || 'text/plain';
}

function Folder(props: {
    uuid: string; path: string; active: string; openFile: (path: string) => void; canRead: boolean;
    canMove: boolean; version: number; destination: string;
}) {
    const { uuid, path, active, openFile, canRead, canMove, version } = props;
    const [items, setItems] = useState<FileObject[]>([]);
    const [error, setError] = useState('');
    useEffect(() => {
        let live = true;
        setError('');
        loadDirectory(uuid, path).then(files => {
            if (live) setItems(files.sort((a,b) => Number(a.isFile) - Number(b.isFile) || a.name.localeCompare(b.name)));
        }).catch(err => { if (live) { setItems([]); setError(httpErrorToHuman(err)); } });
        return () => { live = false; };
    }, [uuid, path, version]);
    return <>
        {error && <p role="alert">{error}</p>}
        {items.map(file => {
            const child = join(path, file.name);
            if (!file.isFile) return <Branch key={child} {...props} path={child} file={file}/>;
            return <div key={child} draggable={canMove} data-file={child}>
                {canRead && isImage(file) ? <ImagePreview name={file.name} path={child} className="code-leaf">
                    <FileIcon name={file.name} file={file}/>{file.name}
                </ImagePreview> :
                <button type="button" className="code-leaf" title={file.name}
                    aria-current={active === child ? 'page' : undefined}
                    disabled={!canRead || !file.isEditable()} onClick={() => openFile(child)}>
                    <FileIcon name={file.name} file={file}/>{file.name}
                </button>}
            </div>;
        })}
    </>;
}

function Branch({ file, ...props }: React.ComponentProps<typeof Folder> & { file: FileObject }) {
    const inside = props.active.startsWith(props.path + '/');
    const [expanded, setExpanded] = useState(inside);
    useEffect(() => { if (inside) setExpanded(true); }, [inside]);
    return <details open={expanded} onToggle={e => setExpanded(e.currentTarget.hasAttribute('open'))}>
        <summary data-folder={props.path} data-target={props.destination === props.path}>
            <FileIcon name={file.name} file={file} open={expanded}/>{file.name}
        </summary>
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
    const [revision, refresh] = useState(0);
    const key = 'hurakan.editor.' + useStoreState(s=>s.user.data!.uuid);
    const [prefs, configure] = useState(()=>preferences(key));
    const wrap = prefs.wrap;
    const [tool, display] = useState('');
    const dialog = useRef<HTMLDialogElement>(null);
    const paused = useRef(new Set<Tab>());
    const versions = useRef(new Map<string,Tab['revisions']>());
    function showTool(name:string) {
        display(name);
        dialog.current?.showModal();
    }
    function dismiss() { dialog.current?.close(); display(''); }
    function replaceText(text:string) {
        if (!active || !write || busy) return;
        const doc = active.doc;
        doc.replaceRange(text,{line:0,ch:0},{line:doc.lastLine(),ch:doc.getLine(doc.lastLine()).length},'hurakan');
        dismiss();
    }
    const [visible, show] = useState(list && window.innerWidth > 820);
    useEffect(() => {
        const mobile = window.matchMedia('(max-width: 820px)');
        const onChange = () => show(list && !mobile.matches);
        mobile.addEventListener('change', onChange);
        return () => mobile.removeEventListener('change', onChange);
    }, [list]);
    const [treeVersion, reloadTree] = useState(0);
    const [dragged, setDragged] = useState('');
    const [destination, setDestination] = useState('');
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
            const mode = languageFor(name);
            const doc = new CodeMirror.Doc(text, mode);
            const revisions = isNew ? [] : versions.current.get(name) || [];
            const tab:Tab = { path: name, doc, mode, original:text, revisions, fresh: isNew, saved: doc.changeGeneration() };
            setTabs(prev => [...prev, tab]);
            select(tab);
        } catch (e) { if (live.current) setMessage(httpErrorToHuman(e)); }
        finally { if (live.current) setBusy(false); }
    }
    function newFile() {
        open(join(folder, 'Untitled-' + ++serial.current), true);
    }
    function endDrag() {
        setDragged('');
        setDestination('');
    }
    function dropFolder(e: React.DragEvent) {
        const dir = (e.target as Element).closest<HTMLElement>('[data-folder]')?.dataset.folder;
        return update && !busy && dragged && dir && dir !== dirname(dragged) ? dir : '';
    }
    async function moveFile(e: React.DragEvent) {
        e.preventDefault();
        const dir = dropFolder(e);
        const source = dragged;
        endDrag();
        if (!dir) return;
        const name = basename(source);
        const target = join(dir, name);
        setBusy(true);
        setMessage('');
        try {
            const files = await loadDirectory(uuid, dir);
            if (!live.current) return;
            if (files.some(f => f.name === name) || tabs.some(t => t.path === target)) {
                return setMessage('Already exists: ' + target);
            }
            await renameFiles(uuid, '/', [{ from: source.slice(1), to: target.slice(1) }]);
            if (!live.current) return;
            // Keep the CodeMirror document, undo history and unsaved edits.
            const tab = tabs.find(t => !t.fresh && t.path === source);
            if (tab) tab.path = target;
            const revisions = versions.current.get(source);
            versions.current.delete(source);
            if (revisions) versions.current.set(target,revisions);
            reloadTree(v => v + 1);
            setMessage('Moved to ' + target);
        } catch (err) { if (live.current) setMessage(httpErrorToHuman(err)); }
        finally { if (live.current) setBusy(false); }
    }
    function close(tab: Tab) {
        if (busy) return;
        if (tabs.length === 1) return exit();
        if (dirty(tab) && !window.confirm(unsaved)) return;
        const next = tabs.filter(item => item !== tab);
        paused.current.delete(tab);
        setTabs(next);
        if (tab === active) select(next[next.length - 1]);
    }
    async function save(tab = active, automatic = false) {
        if (!tab || !create || (!tab.fresh && !update) || busy) return;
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
            if (!tab.fresh && read) {
                const remote = await getFile(uuid,target);
                if (!live.current) return;
                if (remote !== tab.original) {
                    paused.current.add(tab);
                    if (automatic || !window.confirm('This file changed on the server. Overwrite the remote changes?')) {
                        setMessage('Remote changes in '+target+'. Auto Save paused. Review before saving.');
                        return;
                    }
                }
                tab.original = remote;
            }
            await saveFile(uuid, target, content);
            paused.current.delete(tab);
            if (!tab.fresh && tab.original !== content) {
                tab.revisions.unshift({at:new Date().toLocaleString(),content:tab.original});
                tab.revisions.length = Math.min(10,tab.revisions.length);
                versions.current.set(target,tab.revisions);
            }
            tab.original = content;
            if (!live.current) return;
            if (tab.fresh) reloadTree(v => v + 1);
            if (tab.fresh) {
                const detected = languageFor(target);
                if (detected !== 'text/plain') tab.mode = detected;
                cm.current?.setOption('mode',tab.mode);
            }
            tab.path = target;
            if (tab.fresh && !update) cm.current?.setOption('readOnly', true);
            tab.fresh = false;
            tab.saved = snapshot;
            setMessage('');
            refresh(v => v + 1);
        } catch (e) {
            paused.current.add(tab);
            if (live.current) setMessage(httpErrorToHuman(e) + ' Auto Save paused. Retry manually.');
        } finally { if (live.current) setBusy(false); }
    }
    useEffect(() => {
        if (!prefs.auto || !read || busy || !create || !update || tool) return;
        const pending = tabs.find(t=>!t.fresh && dirty(t) && !paused.current.has(t));
        if (!pending) return;
        const timer = window.setTimeout(()=>save(pending,true),1500);
        return ()=>window.clearTimeout(timer);
    },[revision,tabs,busy,prefs.auto,tool]);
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
        const clear = swatches(editor);
        editor.on('cursorActivity', () => {
            const cursor = editor.getCursor();
            setPosition('Ln ' + (cursor.line + 1) + ', Col ' + (cursor.ch + 1));
        });
        editor.on('changes', () => refresh(v => v + 1));
        if (fresh) open(join(path, 'Untitled-' + ++serial.current), true);
        else open(path);
        return () => { live.current = false; clear(); host.replaceChildren(); };
    }, []);
    useEffect(() => {
        if (!active || !cm.current) return;
        cm.current.swapDoc(active.doc);
        cm.current.setOption('readOnly', !write);
        cm.current.focus();
    }, [active, write]);
    useEffect(() => { cm.current?.refresh(); }, [visible]);
    useEffect(() => {
        try { localStorage.setItem(key, JSON.stringify(prefs)); } catch { /* private browsing */ }
        const editor = cm.current!;
        const style = editor.getWrapperElement().style;
        style.setProperty('font-size',prefs.size+'px','important');
        style.setProperty('font-family',prefs.font+',monospace','important');
        editor.setOption('lineWrapping',wrap);
        editor.setOption('tabSize',prefs.spaces);
        editor.setOption('indentUnit',prefs.spaces);
        editor.refresh();
    },[prefs,active]);
    useEffect(() => {
        const warn = (e: BeforeUnloadEvent) => {
            if (hasChanges || busy) { e.preventDefault(); e.returnValue = ''; }
        };
        const shortcut = (e: KeyboardEvent) => {
            if (dialog.current?.open || document.querySelector('.hk-image-preview[open]')) return;
            const key = e.key.toLowerCase();
            if (e.altKey && key === 'z') { e.preventDefault(); configure(p=>({...p,wrap:!p.wrap})); }
            if (!e.ctrlKey && !e.metaKey) return;
            if (key === 'p' && list && read && !busy) { e.preventDefault(); showTool('Search files'); }
            if (key === 'h' && write) { e.preventDefault(); cm.current?.execCommand('replace'); }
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
            <button id="code-wrap" aria-pressed={wrap} onClick={() => configure({...prefs,wrap:!wrap})}>Wrap</button>
            <button title="Editor tools" onClick={()=>showTool('Editor tools')} disabled={busy}>Tools</button>
            {write && <button id="save-editor-btn" disabled={busy} onClick={()=>save()}><Icon icon={faSave}/>Save</button>}
            <button title="Back to Files" onClick={exit}><Icon icon={faTimes}/></button>
        </div>
        <dialog ref={dialog} className="hk-editor-dialog" aria-label={tool} onClose={()=>display('')} data-wide={tool==='Markdown preview'}>
            <header><strong>{tool}</strong><button aria-label="Close tools" onClick={dismiss}>×</button></header>
            {tool==='Editor tools' && <>
                {list && read && <button onClick={()=>display('Search files')}>Search files <kbd>Ctrl P</kbd></button>}
                {write && <button onClick={()=>{dismiss();cm.current?.execCommand('replace');}}>Find &amp; replace <kbd>Ctrl H</kbd></button>}
                {write && active && (/\.json$/i.test(active.path) || active.mode.includes('json')) &&
                    <button onClick={()=>{try {replaceText(formatJSON(active.doc.getValue(),prefs.spaces));}
                        catch(e){window.alert(String(e));}}}>Format JSON</button>}
                {active && /\.(md|markdown|mdown)$/i.test(active.path) && <button onClick={()=>display('Markdown preview')}>Markdown preview</button>}
                {active && <button onClick={()=>display('File history')}>File history <small>{active.revisions.length}</small></button>}
                <Settings value={prefs} change={configure}/>
            </>}
            {tool==='Search files' && <Picker uuid={uuid} open={name=>{dismiss();open(name);}}/>}
            {tool==='Markdown preview' && active && <Markdown text={active.doc.getValue()}/>}
            {tool==='File history' && active && <>
                <small>Up to 10 previous saves per file. Leaving or reloading the editor clears history. Restoring pauses Auto Save until you save manually.</small>
                {active.revisions.map((r,i)=><details key={i}><summary>{r.at} · {r.content.length} characters</summary>
                    <pre>{r.content}</pre>
                    {write && <button onClick={()=>{
                        if (dirty(active) && !window.confirm(unsaved)) return;
                        paused.current.add(active);
                        replaceText(r.content);
                        setMessage('Revision restored. Save manually to apply.');
                    }}>Restore to editor</button>}</details>)}
            </>}
        </dialog>
        <div className="code-body">
            {list && <aside className="code-explorer"
                onDragStart={e => {
                    const file = (e.target as Element).closest<HTMLElement>('[data-file]')?.dataset.file;
                    if (!file || !update || busy) return e.preventDefault();
                    e.dataTransfer.effectAllowed = 'move';
                    e.dataTransfer.setData('application/x-hurakan-file', file);
                    setDragged(file);
                }}
                onDragOver={e => {
                    e.preventDefault();
                    const dir = dropFolder(e);
                    e.dataTransfer.dropEffect = dir ? 'move' : 'none';
                    setDestination(dir);
                }}
                onDragLeave={e => { if (!e.currentTarget.contains(e.relatedTarget as Node)) setDestination(''); }}
                onDragEnd={endDrag} onDrop={moveFile}>
                <h2 data-folder="/" data-target={destination === '/'}>{dragged ? 'Move to /container' : 'Explorer'}</h2>
                <Folder version={treeVersion} path="/" uuid={uuid} active={active?.path || path} openFile={open}
                    canRead={read} canMove={update && !busy} destination={destination}/>
            </aside>}
            <div className="code-main">
                <div id="code-tabs">{tabs.map(tab => <div key={tab.path}>
                    <FileIcon name={basename(tab.path)}/>
                    <button title={tab.path} disabled={busy} aria-pressed={active === tab} onClick={() => select(tab)}>
                        {basename(tab.path)}{dirty(tab) && ' •'}
                    </button>
                    <button title={'Close ' + tab.path} onClick={() => close(tab)}>×</button>
                </div>)}</div>
                <div className="code-location">
                    <div id="code-path">
                        {list ? <>
                            <button onClick={()=>history.push(base+'#/')}>/home/container</button>
                            {folder.split('/').filter(Boolean).map((part,i,parts)=><React.Fragment key={i}> / <button
                                onClick={()=>history.push(base+'#'+encodePathSegments('/'+parts.slice(0,i+1).join('/')))}>{part}</button></React.Fragment>)}
                            {' / '}{basename(active?.path || path)}
                        </> : '/home/container'+(active?.path || path)}
                    </div>
                    <button id="code-copy" title="Copy path" onClick={async () => {
                        try { await navigator.clipboard.writeText('/home/container' + (active?.path || path)); setMessage('Path copied'); }
                        catch { setMessage('Clipboard unavailable'); }
                    }}><Icon icon={faCopy}/></button>
                </div>
                <div className="hk-doc"><div id="code-surface" ref={surface}/>
                    {prefs.map && cm.current && <Minimap editor={cm.current}/>}</div>
            </div>
        </div>
        <div className="code-status">
            <span id="code-info" role="status" title={message} data-state={active && dirty(active) ? 'dirty' : write ? 'saved' : 'readonly'}>
                {message || (busy ? 'Working…' : !write ? 'Read only' : active && dirty(active) ? 'Unsaved changes' : active?.fresh ? 'New file' : 'Saved')}
            </span>
            <button onClick={() => cm.current?.execCommand('jumpToLine')}>{position}</button>
            <span>Spaces: {prefs.spaces}</span><span>UTF-8</span>
            {active && <select id="code-mode" aria-label="Language" value={active.mode} onChange={e => {
                active.mode = e.target.value;
                cm.current?.setOption('mode', active.mode);
                refresh(v => v + 1);
            }}>{modes.map(m => <option key={m.name + m.mime} value={m.mime}>{m.name}</option>)}</select>}
        </div>
    </div>;
}
