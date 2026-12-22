import { renderToStaticMarkup } from 'react-dom/server';
import { expect, test, vi } from 'vitest';
import { PrivacyForm } from '@/components/shell/privacy-step';

vi.mock('@inertiajs/react', () => ({
    usePage: () => ({ props: {} }),
    useForm: (data: object) => ({
        data,
        errors: {},
        processing: false,
        setData: vi.fn(),
        transform: vi.fn(),
        post: vi.fn(),
    }),
}));

test('asks for the notice and a free face choice, with nothing ticked in advance', () => {
    const html = renderToStaticMarkup(
        <PrivacyForm pending={{ notice: true, face: true }} />,
    );
    expect(html).toContain('name="acknowledge"');
    expect(html.match(/type="radio"/g)).toHaveLength(2);
    expect(html).not.toContain('checked=""');
    expect(html).toContain('/shared/user/privacy-policy.php');
});

test('shows only what is still open', () => {
    const html = renderToStaticMarkup(
        <PrivacyForm pending={{ notice: false, face: true }} />,
    );
    expect(html).not.toContain('name="acknowledge"');
    expect(html).toContain('name="face"');
});
