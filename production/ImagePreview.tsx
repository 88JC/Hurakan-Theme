import React, { useEffect, useRef, useState } from 'react';
import { createPortal } from 'react-dom';
import { FileObject } from '@/api/server/files/loadDirectory';
import getFileDownloadUrl from '@/api/server/files/getFileDownloadUrl';
import { usePermissions } from '@/plugins/usePermissions';
import { ServerContext } from '@/state/server';
import Icon from './Icon';

export const isImage = (file: FileObject) => file.isFile && (
    /^image\//i.test(file.mimetype) || /\.(?:avif|bmp|gif|ico|jpe?g|png|svg|webp)$/i.test(file.name)
);

function Preview({ path, name, close }: { path: string; name: string; close: () => void }) {
    const uuid = ServerContext.useStoreState(s => s.server.data!.uuid);
    const dialog = useRef<HTMLDialogElement>(null);
    const [src, setSrc] = useState('');
    const [size, setSize] = useState('');
    const [failed, setFailed] = useState(false);
    useEffect(() => {
        const element = dialog.current!;
        element.showModal();
        let active = true;
        getFileDownloadUrl(uuid, path).then(url => {
            if (active) setSrc(url);
        }).catch(() => { if (active) setFailed(true); });
        return () => { active = false; element.close(); };
    }, [uuid, path]);

    return createPortal(<dialog ref={dialog} className="hk-image-preview" aria-label={name}
        onCancel={close} onClick={e => { e.stopPropagation(); if (e.target === e.currentTarget) close(); }}>
        <header><Icon name="image"/><strong title={name}>{name}</strong><span>{size}</span>
            <button type="button" onClick={close} aria-label="Close preview">×</button>
        </header>
        <div>
            {failed ? <p role="alert">Unable to preview this image. Check access or try downloading it.</p> : <>
                {!size && <p role="status">Loading image…</p>}
                {src && <img src={src} alt={name} referrerPolicy="no-referrer" onError={() => setFailed(true)}
                    onLoad={({ currentTarget: img }) => setSize(img.naturalWidth + ' × ' + img.naturalHeight)}/>}
            </>}
        </div>
    </dialog>, document.body);
}

export default function ImagePreview({ path, name, children, className }: React.PropsWithChildren<{
    path: string; name: string; className?: string;
}>) {
    const [allowed] = usePermissions(['file.read-content']);
    const [open, setOpen] = useState(false);
    return <>
        <button type="button" className={'hk-image-link ' + (className || '')} disabled={!allowed}
            aria-haspopup="dialog" title={name} onClick={() => setOpen(true)}>{children}</button>
        {open && allowed && <Preview key={path} path={path} name={name} close={() => setOpen(false)}/>}
    </>;
}
