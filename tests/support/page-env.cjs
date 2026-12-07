// The server variables Apache gives a page: a real file under public/ runs as itself; a routed page
// (app/Http/routes.php) or an old address (app/Http/redirects.php) runs public/router.php, as the .htaccess rewrite does.
const fs = require('node:fs');
const path = require('node:path');

const root = path.resolve(__dirname, '..', '..');

/** page: "hr3/leave/assign-leave.php" (no leading slash); prefix: the site folder ("/AtieraHotelAndRestaurant" or ""). */
function pageEnv(page, prefix = '/AtieraHotelAndRestaurant', query = '') {
    const file = path.join(root, 'public', page);
    const routed = !fs.existsSync(file);
    return {
        SCRIPT_FILENAME: routed ? path.join(root, 'public/router.php') : file,
        SCRIPT_NAME: prefix + '/' + (routed ? 'router.php' : page),
        REQUEST_URI: prefix + '/' + page + (query ? '?' + query : ''),
    };
}

module.exports = { pageEnv };
