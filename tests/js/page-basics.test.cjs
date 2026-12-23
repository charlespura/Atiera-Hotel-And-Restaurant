/* The same words on every button, and one main button a page (docs/ui-architecture.md). */
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const test = require('node:test');
const ts = require('typescript');

const root = path.join(__dirname, '..', '..', 'resources', 'js');

function* screens(folder) {
    for (const entry of fs.readdirSync(folder, { withFileTypes: true })) {
        const file = path.join(folder, entry.name);
        if (entry.isDirectory()) {
            yield* screens(file);
        } else if (file.endsWith('.tsx')) {
            yield file;
        }
    }
}

/** Every <Button> and <button>, with the file and line to report. */
function* buttons() {
    for (const part of ['pages', 'components']) {
        for (const file of screens(path.join(root, part))) {
            const source = ts.createSourceFile(
                file,
                fs.readFileSync(file, 'utf8'),
                ts.ScriptTarget.Latest,
                true,
                ts.ScriptKind.TSX,
            );
            const found = [];
            const visit = (node) => {
                if (
                    ts.isJsxElement(node) &&
                    /^button$/i.test(
                        node.openingElement.tagName.getText(source),
                    )
                ) {
                    found.push(node);
                }
                ts.forEachChild(node, visit);
            };
            visit(source);
            const name = path.relative(root, file).replaceAll('\\', '/');
            for (const node of found) {
                const { line } = source.getLineAndCharacterOfPosition(
                    node.getStart(source),
                );
                yield { node, source, name, at: `${name}:${line + 1}` };
            }
        }
    }
}

/** The texts a button can show: t('…') and translate('…') inside it. */
function labels(button, source) {
    const texts = [];
    const visit = (node) => {
        if (
            ts.isCallExpression(node) &&
            /^(t|translate)$/.test(node.expression.getText(source)) &&
            node.arguments[0] &&
            ts.isStringLiteralLike(node.arguments[0])
        ) {
            texts.push(node.arguments[0].text);
        }
        ts.forEachChild(node, visit);
    };
    button.children.forEach(visit);
    return texts;
}

test('buttons say Save or Send, never Submit, Update or "Save the thing"', () => {
    const wrong = [];
    let seen = 0;
    for (const { node, source, at } of buttons()) {
        for (const text of labels(node, source)) {
            seen++;
            if (
                /^(Submit|Update)\b/.test(text) ||
                (/^Save\s/.test(text) &&
                    !/^Save (and |draft$|as draft$)/.test(text))
            ) {
                wrong.push(`${at} "${text}"`);
            }
        }
    }
    assert.ok(seen > 200, 'the check still finds the buttons');
    assert.deepEqual(wrong, []);
});

/** The next step for a waiting cook, and the one thing asked of a reader: here the button in each card is the main one. */
const MAIN_IN_LIST = [
    'pages/core2/restaurant/kitchen.tsx',
    'pages/shared/announcements/board.tsx',
];
const GUEST_PAGES = /^pages\/(auth|booking|careers|kiosk)\//;

/** True when the button is drawn once per row: inside .map(...) or a table's `cell`, and not inside a form there. */
function repeated(button, source) {
    for (let node = button.parent; node; node = node.parent) {
        if (
            ts.isJsxElement(node) &&
            /^(form|FormModal|Dialog|ActionModal|ActionForm)$/.test(
                node.openingElement.tagName.getText(source),
            )
        ) {
            return false;
        }
        if (!ts.isArrowFunction(node)) {
            continue;
        }
        const owner = node.parent;
        if (
            (ts.isCallExpression(owner) &&
                owner.expression.getText(source).endsWith('.map')) ||
            (ts.isPropertyAssignment(owner) &&
                owner.name.getText(source) === 'cell')
        ) {
            return true;
        }
    }
    return false;
}

test('a list does not repeat the main button on every row', () => {
    const wrong = [];
    for (const { node, source, name, at } of buttons()) {
        const { tagName, attributes } = node.openingElement;
        const look = attributes.getText(source);
        const main =
            tagName.getText(source) === 'Button'
                ? !/variant=/.test(look)
                : /className="[^"]*ui-button-primary/.test(look);
        if (
            main &&
            !GUEST_PAGES.test(name) &&
            !MAIN_IN_LIST.includes(name) &&
            repeated(node, source)
        ) {
            wrong.push(at);
        }
    }
    assert.deepEqual(wrong, []);
});

test('the shared styles use one set of corners', () => {
    const css = path.join(root, '..', '..', 'public', 'assets', 'css');
    const wrong = [];
    for (const name of [
        'app',
        'components',
        'dashboard',
        'header',
        'hr-modules',
        'sidebar',
    ]) {
        const text = fs.readFileSync(path.join(css, `${name}.css`), 'utf8');
        for (const [, value] of text.matchAll(/border-radius:\s*([^;}]+)/g)) {
            // Below 5px it is a thin bar or a swatch, not a corner.
            const own = [...value.matchAll(/([\d.]+)(px|rem|em)/g)].some(
                ([, size, unit]) => unit !== 'px' || Number(size) > 4,
            );
            if (own) {
                wrong.push(`${name}.css: ${value.trim()}`);
            }
        }
    }
    assert.deepEqual(wrong, [], 'use var(--corner…) from components.css');
});
