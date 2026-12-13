// Vitest settings for tests/react: the project's vite.config.ts is left out on purpose (its Laravel and font
// plugins fetch fonts and need a build), so only the "@" alias and React's JSX are set here.
import path from 'node:path';

const root = path.resolve(import.meta.dirname, '../..');

export default {
    root,
    resolve: { alias: { '@': path.join(root, 'resources/js') } },
    oxc: { jsx: { runtime: 'automatic' } },
    test: { include: ['tests/react/*.test.tsx'], environment: 'node' },
};
