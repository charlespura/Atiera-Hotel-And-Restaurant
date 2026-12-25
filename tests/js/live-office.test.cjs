// The Live Office draws a whole hotel in 3D. That must cost nothing on any other page, and everything it draws with is
// shipped with the app.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const test = require('node:test');

const root = path.resolve(__dirname, '../..');
const js = path.join(root, 'resources/js');
const PAGE = path.join(js, 'pages/shared/executive/live-office.tsx');
const HOME = path.join(js, 'lib/live-office');

const walk = (dir) =>
    fs
        .readdirSync(dir, { recursive: true })
        .map((file) => path.join(dir, String(file)));
const sources = walk(js).filter(
    (file) => /\.(tsx?|js)$/.test(file) && !file.endsWith('.d.ts'),
);

/** The files a source loads together with itself: `import … from`, `export … from` and `import '…'`, not `import('…')`. */
function loads(file) {
    const code = fs.readFileSync(file, 'utf8').replace(/\/\*[\s\S]*?\*\//g, '');
    const names = [
        ...code.matchAll(
            /^\s*(?:import|export)\s(?!type\b)(?:[^'"();]*?\sfrom\s*)?['"]([^'"]+)['"]/gm,
        ),
    ].map((match) => match[1]);
    return names.map((name) => {
        const at = name.startsWith('@/')
            ? path.join(js, name.slice(2))
            : name.startsWith('.')
              ? path.resolve(path.dirname(file), name)
              : null;
        if (!at) return name; // a package
        return (
            ['', '.ts', '.tsx', '.js', '/index.ts', '/index.tsx']
                .map((end) => at + end)
                .find(
                    (full) => fs.existsSync(full) && fs.statSync(full).isFile(),
                ) ?? name
        );
    });
}

/** Everything that comes along when `file` is opened. */
function reaches(file, seen = new Set()) {
    if (seen.has(file)) return seen;
    seen.add(file);
    if (sources.includes(file))
        for (const next of loads(file)) reaches(next, seen);
    return seen;
}
const is3d = (name) =>
    name === 'three' ||
    name.startsWith('three/') ||
    name === `${HOME}.js` ||
    name.startsWith(`${HOME}/`);

test('only the Live Office page loads the 3D: every other page stays as light as it was', () => {
    assert.ok(
        [...reaches(PAGE)].some((name) => name === 'three'),
        'the check follows imports as far as three.js',
    );

    const starts = [
        path.join(js, 'app.tsx'),
        ...sources.filter(
            (file) =>
                file.includes(`${path.sep}pages${path.sep}`) && file !== PAGE,
        ),
    ];
    const heavy = starts
        .filter((file) => [...reaches(file)].some(is3d))
        .map((file) => path.relative(root, file));
    assert.deepEqual(heavy, [], 'these pages would download three.js');

    const users = sources.filter(
        (file) =>
            file !== PAGE &&
            !is3d(file) &&
            /(?:from|import)\s*\(?\s*['"](?:three|[^'"]*lib\/live-office)/.test(
                fs.readFileSync(file, 'utf8'),
            ),
    );
    assert.deepEqual(
        users.map((file) => path.relative(root, file)),
        [],
        'nothing else asks for it later either',
    );
});

test('leaving the Live Office stops it and gives the memory of the graphics card back', () => {
    const page = fs.readFileSync(PAGE, 'utf8');
    assert.match(
        page,
        /useEffect\(\(\) => mountOffice\(config\), \[config\]\)/,
        'React calls the clean-up when the page is left',
    );
    const code = fs.readFileSync(`${HOME}.js`, 'utf8');
    const cleanUp = code.slice(code.lastIndexOf('return () => {'));
    for (const step of [
        'scope.dispose()',
        'cancelAnimationFrame(frameId)',
        'crowd?.dispose()',
        'building?.dispose()',
        'stage?.dispose()',
    ]) {
        assert.ok(cleanUp.includes(step), step);
    }
    assert.match(
        fs.readFileSync(path.join(HOME, 'stage.js'), 'utf8'),
        /forceContextLoss\(\)/,
    );
});

test('every person and surface is shipped, small enough, and from a source we may use', () => {
    const { people } = JSON.parse(
        fs.readFileSync(
            path.join(root, 'tools/live-office/people.json'),
            'utf8',
        ),
    );
    const size = (file) => fs.statSync(file).size;
    for (const key of Object.keys(people)) {
        for (const end of ['bin', 'webp']) {
            const file = path.join(HOME, 'models', `${key}.${end}`);
            assert.ok(fs.existsSync(file), `${key}.${end}`);
            assert.ok(size(file) < 200_000, `${key}.${end} is under 200 KB`);
        }
    }
    const outfits = [
        ...fs
            .readFileSync(path.join(HOME, 'crew.js'), 'utf8')
            .matchAll(/'([mf]-[a-z]+)'/g),
    ].map((match) => match[1]);
    assert.ok(outfits.length > 10);
    for (const key of outfits) assert.ok(people[key], `${key} can be worn`);
    const all = [
        ...walk(path.join(HOME, 'models')),
        ...walk(path.join(HOME, 'surfaces')),
    ];
    assert.ok(
        all.reduce((sum, file) => sum + size(file), 0) < 6_000_000,
        'all of it together is under 6 MB',
    );
    for (const dir of ['models', 'surfaces'])
        assert.ok(
            fs.existsSync(path.join(HOME, dir, 'LICENSE.md')),
            `${dir}/LICENSE.md`,
        );
});
