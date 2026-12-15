import { renderToStaticMarkup } from 'react-dom/server';
import { describe, expect, it } from 'vitest';
import LoginForm, { type LoginProps } from '@/components/auth/login-form';
import Verification from '@/components/auth/verification';
import NewPassword from '@/components/auth/new-password';
import SignInHelp from '@/components/auth/sign-in-help';

const props: LoginProps = {
    csrf: 'test-token',
    loginStep: null,
    postedUsername: 'demo',
    loginErrors: [],
    notice: '',
    stepErrors: [],
    stepNotice: '',
    captchaKey: null,
    codeSecondsLeft: 100,
    totpSeconds: 10,
    deviceDays: 30,
    support: { email: null, phone: '', hours: '' },
    issues: { password: 'I cannot sign in with my password' },
    demos: [],
};

describe('Authentication forms', () => {
    it('posts the password and agreement to the front controller', () => {
        const html = renderToStaticMarkup(
            <LoginForm {...props} open={() => {}} />,
        );
        expect(html).toContain('action="/index.php"');
        for (const name of [
            'username',
            'password',
            'terms',
            'remember',
            '_token',
        ])
            expect(html).toContain('name="' + name + '"');
        expect(html).toContain('value="test-token"');
        expect(html).not.toContain('g-recaptcha');
    });
    it('shows the CAPTCHA only when requested by Laravel', () => {
        const html = renderToStaticMarkup(
            <LoginForm {...props} captchaKey="site-key" open={() => {}} />,
        );
        expect(html).toContain('data-sitekey="site-key"');
    });
    it('keeps email and authenticator submissions distinct', () => {
        const email = renderToStaticMarkup(
            <Verification {...props} loginStep="email" />,
        );
        const app = renderToStaticMarkup(
            <Verification {...props} loginStep="2fa" />,
        );
        expect(email).toContain('value="verify_device"');
        expect(email).toContain('name="verification_code"');
        expect(email).toContain('value="resend_code"');
        expect(app).toContain('value="verify_2fa"');
        expect(app).toContain('name="2fa_code"');
        expect(app).not.toContain('resend_code');
    });
    it('uses the recovery token fields only for forgot-password requests', () => {
        const recovery = renderToStaticMarkup(
            <NewPassword csrf="test" resetToken="example" />,
        );
        expect(recovery).toContain('name="oobCode"');
        expect(recovery).toContain('name="reset_password"');
        const setup = renderToStaticMarkup(<NewPassword csrf="test" />);
        expect(setup).not.toContain('oobCode');
        expect(setup).toContain('name="confirm_password"');
    });
    it('shows the sign-in help request form with the IT issue list', () => {
        const html = renderToStaticMarkup(
            <SignInHelp
                csrf="test"
                support={props.support}
                issues={props.issues}
            />,
        );
        expect(html).toContain('action="/sign-in-help"');
        expect(html).toContain('I cannot sign in with my password');
        expect(html).toContain('name="website"');
    });
});
