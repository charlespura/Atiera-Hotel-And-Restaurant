import { readdirSync, readFileSync } from 'node:fs';
import path from 'node:path';
import { createInertiaApp } from '@inertiajs/react';
import { renderToString } from 'react-dom/server';
import { describe, expect, test } from 'vitest';

// Renders each React page with the props Laravel gave it (saved by tests/Database/ReactPagesTest.php with
// REACT_PAGE_DUMP=<folder>), so an error while rendering, such as a component used outside its provider, fails here.
const folder = process.env.REACT_PAGE_DUMP;
const pages = import.meta.glob('../../resources/js/pages/**/*.tsx');
const files = folder ? readdirSync(folder).filter((f) => f.endsWith('.json')).sort() : [];

describe.skipIf(!folder)('React pages render with their real props', () => {
    test('the folder has pages', () => {
        expect(files.length).toBeGreaterThan(50);
    });

    const render = createInertiaApp({
        resolve: (name: string) => {
            const page = pages[`../../resources/js/pages/${name}.tsx`];
            if (!page) {
                throw new Error(`No page file for ${name}`);
            }
            return page();
        },
    }) as unknown as Promise<(page: unknown, render: typeof renderToString) => Promise<{ body: string }>>;

    test.each(files)('%s', async (file) => {
        const page = JSON.parse(readFileSync(path.join(folder as string, file), 'utf8'));
        const { body } = await (await render)(page, renderToString);
        expect(body).toContain('data-page');
    });
});
