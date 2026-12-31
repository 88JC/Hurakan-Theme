import React, { useEffect, useRef, useState } from 'react';
import type CodeMirror from 'codemirror';
import http from '@/api/http';
import loadDirectory from '@/api/server/files/loadDirectory';
import { join } from 'path';

export const defaults = {auto:false, wrap:false, map:false, size:14, spaces:4, font:'JetBrains Mono'};
type Options = typeof defaults;
export function preferences(key: string): Options {
    try {
        const p = JSON.parse(localStorage.getItem(key) || '{}');
        return { auto:p.auto === true, wrap:p.wrap === true, map:p.map === true,
            size: [12,13,14,15,16,18,20,22].includes(p.size) ? p.size : 14,
            spaces:[2,4,8].includes(p.spaces) ? p.spaces : 4,
            font:['JetBrains Mono','Fira Code','Consolas','monospace'].includes(p.font) ? p.font : defaults.font };
    } catch { return defaults; }
}

export function Settings({value, change}: {value:Options; change:(p:Options)=>void}) {
    return <div className="hk-editor-options">
        <label>Font<select value={value.font} onChange={e => change({...value,font:e.target.value})}>
            {['JetBrains Mono','Fira Code','Consolas','monospace'].map(f=><option key={f}>{f}</option>)}
        </select></label>
        <label>Font size<select value={value.size} onChange={e=>change({...value,size:+e.target.value})}>
            {[12,13,14,15,16,18,20,22].map(n=><option key={n}>{n}</option>)}
        </select></label>
        <label>Tab size<select value={value.spaces} onChange={e=>change({...value,spaces:+e.target.value})}>
            {[2,4,8].map(n=><option key={n}>{n}</option>)}
        </select></label>
        {(['wrap','map','auto'] as const).map((k,i)=><label key={k}>
            <input type="checkbox" checked={value[k]} onChange={e=>change({...value,[k]:e.target.checked})}/>
            {['Word wrap','Minimap','Auto Save'][i]}</label>)}
        <small>Auto Save writes existing files after 1.5 seconds without typing. Save new files manually first.</small>
    </div>;
}

// Validate first, then reflow tokens without rounding large IDs or dropping duplicate keys.
export function formatJSON(text:string, size:number) {
    JSON.parse(text);
    const tokens = text.match(/"(?:[^"\\]|\\.)*"|[{}\[\],:]|[^\s{}\[\],:"]+/g)!;
    let depth = 0;
    const newline = () => '\n' + ' '.repeat(depth*size);
    return tokens.map((t,i)=>{
        if (t==='{' || t==='[') {
            if (++depth>128) throw new Error('JSON nesting exceeds 128 levels.');
            return t + (['}',']'].includes(tokens[i+1]) ? '' : newline());
        }
        if (t==='}' || t===']') {
            depth--;
            return (['{','['].includes(tokens[i-1]) ? '' : newline()) + t;
        }
        return t===',' ? ','+newline() : t===':' ? ': ' : t;
    }).join('') + (text.endsWith('\n') ? '\n' : '');
}

export function Picker({uuid, open}: {uuid:string; open:(path:string)=>void}) {
    const [files,set] = useState<string[]>([]);
    const [query,search] = useState('');
    const [status,report] = useState('');
    const [limit,extend] = useState(30);
    const queue = useRef(['/']);
    const failed = useRef(0);
    useEffect(()=>{
        let alive = true;
        async function scan() {
            report('Searching folders…');
            for (let i=0; alive && i<30 && queue.current.length; i++) {
                const dir = queue.current.shift()!;
                try {
                    const entries = await loadDirectory(uuid,dir);
                    if (!alive) return;
                    const paths:string[] = [];
                    for (const file of entries) {
                        const path = join(dir,file.name);
                        if (file.isSymlink) continue;
                        if (!file.isFile) queue.current.push(path);
                        else if (file.isEditable()) paths.push(path);
                    }
                    set(prev=>prev.concat(paths));
                } catch { failed.current++; }
            }
            if (alive) report((queue.current.length ? 'More folders available.' : 'Search complete.') +
                (failed.current ? ' Unavailable folders: '+failed.current : ''));
        }
        scan();
        return ()=>{ alive=false; };
    },[uuid,limit]);
    const results = files.filter(f=>f.toLowerCase().includes(query.toLowerCase()));
    return <>
        <input autoFocus type="search" placeholder="Search editable files…" aria-label="Search editable files"
            value={query} onChange={e=>search(e.target.value)}
            onKeyDown={e=>{if(e.key==='Enter' && results.length) open(results[0]);}}/>
        <small>{status} {results.length} matches</small>
        {queue.current.length>0 && !status.startsWith('Searching') &&
            <button onClick={()=>extend(limit+30)}>Search more folders</button>}
        {results.slice(0,80).map(f=><button key={f} onClick={()=>open(f)}>{f}</button>)}
    </>;
}

export function Markdown({text}:{text:string}) {
    const [result,set] = useState('');
    const [error,fail] = useState('');
    useEffect(()=>{
        let alive = true;
        if (!text.trim()) { fail('This document is empty.'); return; }
        http.post('/hurakan/markdown',{text}).then(({data})=>{if(alive)set(data.html || '<p>Empty preview</p>');})
            .catch(()=>{if(alive)fail('Preview unavailable. Check the file size and connection.');});
        return ()=>{alive=false;};
    },[text]);
    if (!result) return <p>{error || 'Rendering…'}</p>;
    return <iframe title="Markdown preview" sandbox="" referrerPolicy="no-referrer"
        srcDoc={'<meta http-equiv="Content-Security-Policy" content="default-src \'none\'; style-src \'unsafe-inline\'; base-uri \'none\'"><style>body{color:#eef0fa;font:15px/1.65 system-ui;overflow-wrap:anywhere}pre,code{background:#222944;padding:3px;border-radius:4px}pre{padding:14px;overflow:auto}a{color:#9baaff;pointer-events:none}blockquote{border-left:3px solid #879aff;padding-left:1em}img{display:none}</style>'+result}/>;
}

export function Minimap({editor}:{editor:CodeMirror.Editor}) {
    const canvas = useRef<HTMLCanvasElement>(null);
    useEffect(()=>{
        const el = canvas.current!;
        const ctx = el.getContext('2d')!;
        let frame = 0;
        function paint(){
            frame=0;
            el.width=80;
            el.height=el.clientHeight;
            const count=editor.lineCount();
            const scale=Math.min(3,el.height/count);
            ctx.fillStyle='#65749d';
            for(let i=0;i<count;i+=Math.max(1,Math.ceil(count/Math.max(el.height,1)))){
                const line=editor.getLine(i);
                const left=line.search(/\S/);
                if(left>=0) ctx.fillRect(left*.7,Math.floor(i*scale),Math.min(80,(line.length-left)*.7),Math.max(1,scale-1));
            }
            const v=editor.getViewport();
            ctx.fillStyle='rgba(135,154,255,.28)';
            ctx.fillRect(0,v.from*scale,80,Math.max(3,(v.to-v.from)*scale));
        }
        function schedule(){if(!frame)frame=requestAnimationFrame(paint);}
        const observer=new ResizeObserver(schedule);
        observer.observe(el);
        editor.on('scroll',schedule);
        editor.on('changes',schedule);
        editor.on('swapDoc',schedule);
        return ()=>{observer.disconnect();cancelAnimationFrame(frame);editor.off('scroll',schedule);editor.off('changes',schedule);editor.off('swapDoc',schedule);};
    },[editor]);
    return <canvas ref={canvas} className="hk-minimap" title="Jump to line" onClick={e=>{
        const count=editor.lineCount();
        editor.setCursor(Math.min(count-1,Math.floor(e.nativeEvent.offsetY/Math.min(3,e.currentTarget.height/count))),0);
        editor.focus();
    }}/>;
}

export function swatches(editor:CodeMirror.Editor) {
    const marks:CodeMirror.TextMarker[]=[];
    let frame=0;
    function draw(){
        frame=0;
        editor.operation(()=>{
            marks.splice(0).forEach(m=>m.clear());
            const {from,to}=editor.getViewport();
            const pattern=/#(?:[\da-f]{8}|[\da-f]{6}|[\da-f]{4}|[\da-f]{3})\b|\brgba?\([\d\s.,%/]+\)/gi;
            for(let line=from;line<to && marks.length<180;line++){
                const value=editor.getLine(line).slice(0,4096);
                let match;
                while((match=pattern.exec(value)) && marks.length<180){
                    if(!CSS.supports('color',match[0])) continue;
                    const widget=document.createElement('span');
                    widget.className='hk-swatch';
                    widget.style.backgroundColor=widget.title=match[0];
                    marks.push(editor.getDoc().setBookmark({line,ch:match.index},{widget}));
                }
            }
        });
    }
    function schedule(){if(!frame)frame=requestAnimationFrame(draw);}
    editor.on('changes',schedule);
    editor.on('swapDoc',schedule);
    editor.on('scroll',schedule);
    editor.on('refresh',schedule);
    return ()=>{cancelAnimationFrame(frame);marks.forEach(m=>m.clear());};
}
