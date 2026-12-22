/* The same words on every button (docs/ui-architecture.md, "Button words"). */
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
