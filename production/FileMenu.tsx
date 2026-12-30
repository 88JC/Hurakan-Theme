import React from 'react';
import { createPortal } from 'react-dom';

interface Props {
    renderToggle: (toggle: (event: React.MouseEvent) => void) => React.ReactNode;
}

export default class FileMenu extends React.PureComponent<Props> {
    state = { open: false };
    private anchor = React.createRef<HTMLDivElement>();
    private menu = React.createRef<HTMLDivElement>();

    triggerMenu = (_x?: number) => this.setState({ open: !this.state.open });

    private dismiss = () => this.setState({ open: false });
    private outside = (event: Event) => {
        const node = event.target as Node;
        if (!this.menu.current?.contains(node) && !this.anchor.current?.contains(node)) this.dismiss();
    };
    private key = (event: KeyboardEvent) => {
        if (event.key === 'Escape') {
            event.preventDefault();
            event.stopPropagation();
            this.dismiss();
            this.anchor.current?.querySelector('button')?.focus();
        }
    };

    componentDidUpdate(_props: Props, previous: { open: boolean }) {
        if (previous.open === this.state.open) return;
        const menu = this.menu.current;
        const anchor = this.anchor.current;
        if (!menu || !anchor) return this.detach();
        const rect = anchor.getBoundingClientRect();
        const gap = 8;
        const below = window.innerHeight - rect.bottom - gap * 2;
        const above = rect.top - gap * 2;
        const flip = below < menu.offsetHeight && above > below;
        menu.style.maxHeight = Math.max(0, flip ? above : below) + 'px';
        menu.style.top = (flip ? rect.top - gap - menu.offsetHeight : rect.bottom + gap) + 'px';
        menu.style.left = Math.max(gap, Math.min(rect.right, window.innerWidth - gap) - menu.offsetWidth) + 'px';
        if (anchor.contains(document.activeElement)) menu.querySelector('button')?.focus({ preventScroll: true });
        document.addEventListener('pointerdown', this.outside, true);
        document.addEventListener('focusin', this.outside, true);
        document.addEventListener('scroll', this.outside, true);
        document.addEventListener('keydown', this.key, true);
        window.addEventListener('resize', this.dismiss);
    }

    private detach() {
        document.removeEventListener('pointerdown', this.outside, true);
        document.removeEventListener('focusin', this.outside, true);
        document.removeEventListener('scroll', this.outside, true);
        document.removeEventListener('keydown', this.key, true);
        window.removeEventListener('resize', this.dismiss);
    }

    componentWillUnmount() { this.detach(); }

    render() {
        return <div ref={this.anchor} className="hk-file-trigger">
            {this.props.renderToggle(() => this.triggerMenu())}
            {this.state.open && createPortal(
                <div ref={this.menu} className="hk-file-menu" role="group" aria-label="File actions"
                    onClick={event => { event.stopPropagation(); this.dismiss(); }}>
                    {this.props.children}
                </div>, document.body
            )}
        </div>;
    }
}
