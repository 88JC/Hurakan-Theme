import React from 'react';
import type { FileObject } from '@/api/server/files/loadDirectory';
import icons from './materialIcons';

const lookup = (map: Record<string, string>, key: string) =>
    Object.prototype.hasOwnProperty.call(map, key) ? map[key] : undefined;

function resolveIcon(name: string, file?: FileObject, open = false) {
    const key = name.toLowerCase();
    if (file?.isSymlink) return 'folder-link';
    if (file && !file.isFile) {
        return (lookup(icons.folderNames, key) || 'folder') + (open ? '-open' : '');
    }
    const parts = key.split('.');
    return lookup(icons.fileNames, key)
        || (parts.length > 2 && lookup(icons.fileExtensions, parts.slice(-2).join('.')))
        || (parts.length > 1 && lookup(icons.fileExtensions, parts[parts.length - 1]))
        || (file?.mimetype?.startsWith('image/') ? 'image' : file?.isArchiveType() ? 'zip' : 'file');
}

export default function FileIcon({ name, file, open }: { name: string; file?: FileObject; open?: boolean }) {
    return <svg className="hk-material-icon" aria-hidden="true" width="18" height="18">
        <use href={'/themes/hurakan/material-icons.svg#mi-' + resolveIcon(name, file, open)}/>
    </svg>;
}
