export default function serverSubtitle(node: string, description?: string | null): string {
    const label = description?.trim();
    if (!label || label === node) return node;
    const detail = label.startsWith(node) ? label.slice(node.length).trimStart() : '';
    const suffix = detail.startsWith('/') ? detail.slice(1).trimStart() : label;
    return suffix ? node + ' / ' + suffix : node;
}
