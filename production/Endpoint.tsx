import React, { useEffect, useRef, useState } from 'react';

export default function Endpoint({ value, inCard = false }: { value: string; inCard?: boolean }) {
    const [revealed, setRevealed] = useState(false);
    const touch = useRef(false);

    useEffect(() => {
        if (!revealed) return;
        const hide = () => setRevealed(false);
        const timer = window.setTimeout(hide, 4000);
        document.addEventListener('pointerdown', hide);
        document.addEventListener('visibilitychange', hide);
        return () => {
            window.clearTimeout(timer);
            document.removeEventListener('pointerdown', hide);
            document.removeEventListener('visibilitychange', hide);
        };
    }, [revealed]);

    return (
        <span className="hk-endpoint" data-revealed={revealed}
            onPointerDown={event => { touch.current = event.pointerType === 'touch'; }}
            onClick={event => {
                if (!touch.current) return;
                if (inCard) event.preventDefault();
                setRevealed(true);
            }}>
            {value}
        </span>
    );
}
