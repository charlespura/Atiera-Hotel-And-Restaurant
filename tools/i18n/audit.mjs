import fs from 'node:fs';
import path from 'node:path';
import ts from 'typescript';

// Reports static text still outside the translator. This complements the PHP
// missing-key test, which only sees text already wrapped in t()/translate().
const root = 'resources/js';
const skip = new Set(['actions', 'routes', 'wayfinder', 'ui']);
const attributes = new Set([
    'label',
    'title',
    'placeholder',
    'aria-label',
    'alt',
    'empty',
    'blank',
    'description',
    'heading',
    'message',
    'detail',
    'confirm',
    'text',
    'note',
]);
const exempt =
    /^(?:ATIERA|ATIÉRA|HOTEL|Hotel &|©|X$|PDF$|CSV$|Excel$|VAT$|TIN$|SSS$|HR\d|PHP$|km$|KB$|MB$|h$|s$)/;
const pending = [];

function audit(file) {
    const source = fs.readFileSync(file, 'utf8');
    const ast = ts.createSourceFile(
        file,
        source,
        ts.ScriptTarget.Latest,
        true,
        ts.ScriptKind.TSX,
    );
    const seen = new Set();
    function record(node, text) {
        text = text.replace(/\s+/g, ' ').trim();
        if (!/[a-zA-Z]/.test(text) || exempt.test(text) || seen.has(text))
            return;
        seen.add(text);
        const { line } = ast.getLineAndCharacterOfPosition(node.getStart(ast));
        pending.push({ file, line: line + 1, text });
    }
    function display(node) {
        if (
            ts.isStringLiteral(node) ||
            ts.isNoSubstitutionTemplateLiteral(node)
        )
            record(node, node.text);
        if (ts.isTemplateExpression(node)) record(node, node.getText(ast));
        if (ts.isConditionalExpression(node)) {
            display(node.whenTrue);
            display(node.whenFalse);
        }
        if (
            ts.isBinaryExpression(node) &&
            [
                ts.SyntaxKind.QuestionQuestionToken,
                ts.SyntaxKind.BarBarToken,
            ].includes(node.operatorToken.kind)
        )
            display(node.right);
    }
    function visit(node) {
        if (ts.isJsxText(node)) record(node, node.text);
        if (
            ts.isJsxAttribute(node) &&
            attributes.has(node.name.getText(ast)) &&
            node.initializer &&
            ts.isStringLiteral(node.initializer)
        )
            record(node.initializer, node.initializer.text);
        if (
            ts.isPropertyAssignment(node) &&
            attributes.has(node.name.getText(ast).replace(/['"]/g, '')) &&
            ts.isStringLiteral(node.initializer)
        )
            record(node.initializer, node.initializer.text);
        if (
            ts.isJsxExpression(node) &&
            node.expression &&
            (!ts.isJsxAttribute(node.parent) ||
                attributes.has(node.parent.name.getText(ast)))
        )
            display(node.expression);
        ts.forEachChild(node, visit);
    }
    visit(ast);
}
function walk(directory) {
    for (const entry of fs.readdirSync(directory, { withFileTypes: true })) {
        const file = path.join(directory, entry.name);
        if (entry.isDirectory() && !skip.has(entry.name)) walk(file);
        else if (entry.isFile() && /\.tsx?$/.test(file)) audit(file);
    }
}
walk(root);
if (process.argv.includes('--json')) {
    process.stdout.write(JSON.stringify(pending, null, 2) + '\n');
} else {
    const counts = new Map();
    for (const { file } of pending) {
        const area = file.startsWith(root + '/pages/')
            ? file.split('/')[3]
            : 'shared components and helpers';
        counts.set(area, (counts.get(area) ?? 0) + 1);
    }
    console.log(
        'Unwrapped static text candidates (includes repeated text across files):',
    );
    for (const [area, count] of [...counts].sort(([a], [b]) =>
        a.localeCompare(b),
    ))
        console.log(`${area}: ${count}`);
    console.log(
        `Total: ${pending.length}. Use --json for file, line and text.`,
    );
    console.log(
        'Review is still required for PHP messages, dynamic label maps, templates and user-owned content.',
    );
}
