import React, { forwardRef } from 'react';
import { preferences } from '@/components/hurakan/preferences';
import { Form } from 'formik';
import FlashMessageRender from '@/components/FlashMessageRender';
import { useStoreState } from '@/state/hooks';

type Props = React.FormHTMLAttributes<HTMLFormElement> & { title?: string };

export default forwardRef<HTMLFormElement, Props>(({ title, children, ...props }, ref) => {
    const name = useStoreState(state => state.settings.data!.name);
    return <div className="hk-auth-stage">
        <div className="hk-auth-box">
            <div className="auth-visual">
                <div className="hk-auth-brand"><img src={preferences.logo_url || '/themes/hurakan/public/assets/logo/hurakan-delta-color.png'} alt=""/>{name}</div>
                <img className="auth-illustration" src="/themes/hurakan/public/assets/logo/auth-rack.svg" alt=""/>
            </div>
            <div className="auth-content">
                {title && <h1 id="h-auth">{title}</h1>}
                <FlashMessageRender/>
                <Form {...props} ref={ref} id="login-form">{children}</Form>
            </div>
        </div>
        <footer className="hk-auth-credit">&copy; {new Date().getFullYear()} <a href="https://github.com/hurakan-dev" target="_blank" rel="noopener">Hurakan</a></footer>
    </div>;
});
