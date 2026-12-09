// The source of a page as one text, for tests that check what a page's code does: the public file plus, for a
// page split into controller, service and view (docs/architecture.md), the controller it loads, the classes it
// uses (use Atiera\...) and the views it loads. Each file appears once, in that order.
const fs = require('node:fs');
const path = require('node:path');

const root = path.resolve(__dirname, '..', '..');
const read = file => {
    const base = file === 'README.md' || file.startsWith('docs/') ? path.dirname(root) : root;
    return fs.readFileSync(path.join(base, file), 'utf8').replace(/\r\n/g, '\n');
};
const loaded = (source, pattern) => [...source.matchAll(pattern)].map(m => m[1]);

/** Staff pages without a file: address => controller (app/Http/routes.php, run by public/router.php). */
const routes = Object.fromEntries([...read('app/Http/routes.php').matchAll(/^\s*'([\w/-]+\.php)' => '([\w/-]+\.php)',$/gm)].map(m => [m[1], m[2]]));

/** Files the page is made of: public/<page> (or public/router.php for a routed page), its controller, services, views. */
function pageFiles(page) {
    const routed = routes[page] && !fs.existsSync(path.join(root, 'public', page));
    const files = routed ? ['public/router.php'] : [`public/${page}`];
    const controllers = routed ? [`app/Http/Controllers/${routes[page]}`] : loaded(read(files[0]), /'\/(app\/Http\/Controllers\/[\w/]+\.php)'/g);
    for (const controller of controllers) {
        files.push(controller);
        const source = read(controller);
        // Services: "use Atiera\Hr4\Payroll\PayrollPeriodService;" is app/Hr4/Payroll/PayrollPeriodService.php (bootstrap/paths.php).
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

/** Does the page under public/ exist ("hr3/leave/assign-leave.php")? A routed page or a real file, as app_page_exists(). */
function pageExists(page) {
    page = page.replace(/^\/+/, '').replace(/^public\//, '').split('?')[0];
    return Boolean(routes[page]) || fs.existsSync(path.join(root, 'public', page));
}

module.exports = { pageFiles, readPage, readSource, routes, pageExists };
