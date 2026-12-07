// The source of a page as one text, for tests that check what a page's code does: the public file plus, for a
// page split into controller, service and view (docs/architecture.md), the controller it loads, the classes it
// uses (use Atiera\...) and the views it loads. Each file appears once, in that order.
const fs = require('node:fs');
const path = require('node:path');

const root = path.resolve(__dirname, '..', '..');
const read = file => fs.readFileSync(path.join(root, file), 'utf8');
const loaded = (source, pattern) => [...source.matchAll(pattern)].map(m => m[1]);

/** Files the page is made of, starting with public/<page>. */
function pageFiles(page) {
    const files = [`public/${page}`];
    for (const controller of loaded(read(files[0]), /'\/(app\/Http\/Controllers\/[\w/]+\.php)'/g)) {
        files.push(controller);
        const source = read(controller);
        // Services: "use Atiera\Payroll\PayrollPeriodService;" is app/Payroll/PayrollPeriodService.php (bootstrap/paths.php).
        files.push(...loaded(source, /^use Atiera\\([\w\\]+);$/gm).map(cls => `app/${cls.replace(/\\/g, '/')}.php`));
        files.push(...loaded(source, /'\/(resources\/views\/[\w/-]+\.php)'/g));
    }
    return [...new Set(files)].filter(file => fs.existsSync(path.join(root, file)));
}

/** public/<page> and everything it is made of, as one text. */
function readPage(page) {
    return pageFiles(page.replace(/^public\//, '')).map(read).join('\n');
}

/** A file of the repository; a page under public/ is read with everything it is made of (readPage()). */
function readSource(file) {
    return file.startsWith('public/') ? readPage(file) : read(file);
}

module.exports = { pageFiles, readPage, readSource };
