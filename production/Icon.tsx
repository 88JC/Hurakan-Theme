import React from 'react';

export default function Icon({name}: {name: string}) {
    return <svg className="hk-glyph" aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor"
        strokeWidth="1.75" strokeLinecap="round" strokeLinejoin="round">
        <use href={'/themes/hurakan/icons.svg#i-' + name}/>
    </svg>;
}
