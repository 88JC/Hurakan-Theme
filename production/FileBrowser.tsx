import React, { useEffect, useState } from 'react';
import { Link } from 'react-router-dom';
import { join } from 'path';
import { FileObject } from '@/api/server/files/loadDirectory';
import { encodePathSegments } from '@/helpers';
import { usePermissions } from '@/plugins/usePermissions';
import { ServerContext } from '@/state/server';
import Icon from './Icon';
import ImagePreview, { isImage } from './ImagePreview';

export default function FileBrowser({ files, children }: React.PropsWithChildren<{ files?: FileObject[] }>) {
    const [open, setOpen] = useState(() => window.innerWidth > 820);
    const [grid, setGrid] = useState(false);
    const id = ServerContext.useStoreState(s => s.server.data!.id);
    const directory = ServerContext.useStoreState(s => s.files.directory);
    useEffect(() => {
        const desktop = window.matchMedia('(min-width:821px)');
        const resize = () => setOpen(desktop.matches);
        const escape = (e: KeyboardEvent) => {
            if (e.key === 'Escape' && !desktop.matches && !e.defaultPrevented &&
                !document.querySelector('dialog[open], [role="dialog"], .hk-image-preview')) setOpen(false);
        };
        desktop.addEventListener('change', resize);
        window.addEventListener('keydown', escape);
        return () => {
            desktop.removeEventListener('change', resize);
            window.removeEventListener('keydown', escape);
        };
    }, []);
    useEffect(() => { if (window.innerWidth <= 820) setOpen(false); }, [directory]);
    const [read, contents] = usePermissions(['file.read', 'file.read-content']);
    const base = '/server/' + id + '/files';
    const entries = (files || []).slice(0, 250).sort((a, b) =>
        Number(a.isFile) - Number(b.isFile) || a.name.localeCompare(b.name));
    return <div className={'hk-browser' + (open ? ' with-tree' : '') + (grid ? ' with-grid' : '')}>
        <button type="button" className="hk-tree-toggle" title="Explorer" aria-label="Explorer"
            aria-expanded={open} onClick={() => setOpen(!open)}><Icon name="columns"/></button>
        {open && <aside className="hk-tree" aria-label="Explorer">
            <h2>Explorer</h2>
            {read && <Link to={base + '#/'}><Icon name="folder"/>container</Link>}
            {read && directory !== '/' && <Link to={base + '#' + encodePathSegments(join(directory, '..'))}>..</Link>}
            {entries.map(file => {
                if (contents && isImage(file)) return <ImagePreview key={file.key} path={join(directory, file.name)} name={file.name}>
                    <Icon name="image"/><span>{file.name}</span>
                </ImagePreview>;
                const label = <><Icon name={file.isFile ? 'file' : 'folder'}/><span>{file.name}</span></>;
                const href = base + (file.isFile ? '/edit' : '') + '#' + encodePathSegments(join(directory, file.name));
                return (file.isFile ? contents && file.isEditable() : read)
                    ? <Link key={file.key} to={href} title={file.name}>{label}</Link>
                    : <div key={file.key}>{label}</div>;
            })}
        </aside>}
        <div className="hk-browser-content">{children}</div>
        <div className="hk-file-layout" role="group" aria-label="File layout">
            <button type="button" title="Grid view" aria-pressed={grid} onClick={() => setGrid(true)}><Icon name="grid"/></button>
            <button type="button" title="List view" aria-pressed={!grid} onClick={() => setGrid(false)}><Icon name="list"/></button>
        </div>
    </div>;
}
