<?php
/**
 * Keyboard shortcuts dialog for every department. Included by the shared header.
 * Pages come from the sidebar (resources/views/layouts/navigation.php sets $GLOBALS['APP_SIDEBAR_SECTIONS']),
 * department keys and direct jumps from config/keyboard-shortcuts.php.
 */
require_once dirname(__DIR__, 3) . '/bootstrap/paths.php';
require_once APP_ROOT . '/config/keyboard-shortcuts.php';

function renderShortcutsModal(): void
{
    require_once APP_ROOT . '/app/Support/system/page-access.php';
    $escape = static fn ($value): string => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');

    $jumps = array_values(array_filter(keyboard_shortcut_jumps(), static fn (array $jump): bool => hr_url_allowed($jump['url'])));

    // Departments the person can see in the sidebar, each with its key and up to nine numbered pages.
    $departments = [];
    foreach ((array) ($GLOBALS['APP_SIDEBAR_SECTIONS'] ?? []) as $heading => $pages) {
        $key = null;
        foreach (keyboard_shortcut_sections() as $prefix => $sectionKey) {
            if (strpos((string) $heading, $prefix) === 0) {
                $key = $sectionKey;
                break;
            }
        }
        if ($key === null || !$pages) {
            continue;
        }
        $departments[$key] = ['title' => (string) $heading, 'pages' => array_slice(array_values($pages), 0, 9)];
    }

    $shortcutData = ['jumps' => (object) [], 'departments' => (object) []];
    foreach ($jumps as $jump) {
        $shortcutData['jumps']->{$jump['key']} = ['title' => $jump['title'], 'url' => $jump['url']];
    }
    foreach ($departments as $key => $department) {
        $shortcutData['departments']->{(string) $key} = $department;
    }

    $keys = static function (array $sequence) use ($escape): string {
        $html = '<span class="shortcut-card-keys" aria-label="' . $escape(implode(' then ', $sequence)) . '">';
        foreach ($sequence as $key) {
            $html .= '<kbd>' . $escape($key) . '</kbd>';
        }
        return $html . '</span>';
    };
    ?>
    <div id="shortcutsModal" class="ui-modal shortcuts-modal hidden" data-ui-modal aria-labelledby="shortcuts-modal-title" hidden
        data-shortcuts="<?= $escape(json_encode($shortcutData, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)) ?>">
        <section class="ui-modal-panel ui-modal-panel-wide shortcuts-modal-panel">
            <header class="shortcuts-modal-header">
                <div>
                    <p class="shortcuts-modal-eyebrow">ATIERA · ALL DEPARTMENTS</p>
                    <h2 id="shortcuts-modal-title">Keyboard shortcuts</h2>
                    <p class="shortcuts-modal-description">Jump to any page you can open, in every department.</p>
                </div>
                <button type="button" class="ui-icon-button" data-ui-modal-close onclick="closeShortcutsModal()" aria-label="Close keyboard shortcuts">×</button>
            </header>

            <label class="shortcuts-modal-search" for="shortcutsFilter">
                <span class="sr-only">Filter shortcuts</span>
                <input id="shortcutsFilter" class="ui-input" type="search" placeholder="Find a page or department…" autocomplete="off" data-ui-modal-initial-focus>
            </label>

            <div class="shortcuts-modal-hint">
                Press the keys one after another: <kbd>G</kbd> then a department key opens its first page;
                add a number to open that page, e.g. <kbd>G</kbd> <kbd>3</kbd> <kbd>2</kbd>.
            </div>

            <div class="shortcuts-modal-groups" data-shortcuts-groups>
                <section class="shortcuts-group shortcuts-group-wide" data-shortcuts-group>
                    <h3>Quick actions</h3>
                    <div class="shortcuts-group-items shortcuts-group-items-grid">
                        <button type="button" class="shortcut-card" data-shortcut-item data-shortcut-action="search">
                            <span class="shortcut-card-copy"><strong>Global search</strong><small>Find pages and records you can access</small></span><?= $keys(['/']) ?>
                        </button>
                        <?php foreach ($jumps as $jump): ?>
                            <a class="shortcut-card" data-shortcut-item href="<?= $escape($jump['url']) ?>">
                                <span class="shortcut-card-copy"><strong><?= $escape($jump['title']) ?></strong><small><?= $escape($jump['description']) ?></small></span><?= $keys(['G', $jump['key']]) ?>
                            </a>
                        <?php endforeach; ?>
                    </div>
                </section>

                <?php foreach ($departments as $key => $department): ?>
                    <section class="shortcuts-group shortcuts-dept" data-shortcuts-group data-shortcuts-search="<?= $escape(strtolower($department['title'])) ?>">
                        <h3><span><?= $escape($department['title']) ?></span><?= $keys(['G', (string) $key]) ?></h3>
                        <div class="shortcuts-dept-rows">
                            <?php foreach ($department['pages'] as $index => $page): ?>
                                <a class="shortcuts-dept-row" data-shortcut-item href="<?= $escape($page['url']) ?>">
                                    <span class="shortcuts-dept-title"><?= $escape($page['title']) ?></span>
                                    <?= $keys(['G', (string) $key, (string) ($index + 1)]) ?>
                                </a>
                            <?php endforeach; ?>
                        </div>
                    </section>
                <?php endforeach; ?>
            </div>
            <p class="shortcuts-no-results" data-shortcuts-empty hidden>No shortcuts match that search.</p>

            <footer class="shortcuts-modal-footer">Press <kbd>?</kbd> anytime to open this list · <kbd>Esc</kbd> cancels a shortcut.</footer>
        </section>
    </div>
    <div id="shortcutChordStatus" class="shortcut-chord-status" role="status" aria-live="polite" hidden></div>

    <script>
    (function () {
        if (window.__appShortcutsReady) return;
        window.__appShortcutsReady = true;

        // Read on every key press: partial navigation replaces the header (and this data) on each page,
        // and strips <script> data blocks, so the dialog element carries it as an attribute.
        var data = { jumps: {}, departments: {} };
        function loadData() {
            var modal = document.getElementById('shortcutsModal');
            try { data = JSON.parse(modal && modal.getAttribute('data-shortcuts')) || { jumps: {}, departments: {} }; }
            catch (e) { data = { jumps: {}, departments: {} }; }
        }

        // stage 0: idle · 1: G pressed, waiting for a department or jump key · 2: department chosen, waiting for a number
        var stage = 0;
        var department = null;
        var timer = null;

        function getModal() { return document.getElementById('shortcutsModal'); }

        function esc(value) {
            return String(value).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; });
        }

        function status(html) {
            var box = document.getElementById('shortcutChordStatus');
            if (!box) return;
            if (!html) { box.hidden = true; return; }
            box.innerHTML = html;
            box.hidden = false;
        }

        function reset() {
            stage = 0;
            department = null;
            window.clearTimeout(timer);
            status('');
        }

        function navigate(url) {
            reset();
            if (window.HRNavigation) window.HRNavigation.navigate(url);
            else window.location.href = url;
        }

        function showDepartmentHint() {
            var items = Object.keys(data.jumps).map(function (k) { return '<span><kbd>' + esc(k) + '</kbd> ' + esc(data.jumps[k].title) + '</span>'; })
                .concat(Object.keys(data.departments).map(function (k) { return '<span><kbd>' + esc(k) + '</kbd> ' + esc(data.departments[k].title) + '</span>'; }));
            status('<strong>Go to…</strong><div class="shortcut-chord-list">' + items.join('') + '</div>');
        }

        function showPageHint(dept) {
            var items = dept.pages.map(function (p, i) { return '<span><kbd>' + (i + 1) + '</kbd> ' + esc(p.title) + '</span>'; });
            status('<strong>' + esc(dept.title) + '</strong><div class="shortcut-chord-list">' + items.join('') + '</div><small>Press a number, or wait to open ' + esc(dept.pages[0].title) + '.</small>');
        }

        function focusGlobalSearch() {
            var input = document.getElementById('inputSearch');
            if (!input) return;
            var sidebar = document.getElementById('sidebar');
            var revealAndFocus = function () {
                if (!input.getClientRects().length) {
                    var icon = document.querySelector('.app-sidebar .search-icon');
                    if (icon) icon.click();
                }
                window.setTimeout(function () { input.focus(); }, 0);
            };
            if (window.matchMedia('(max-width: 767px)').matches && sidebar && !sidebar.classList.contains('sidebar-open')) {
                var menuButton = document.getElementById('mobile-menu-button');
                if (menuButton) menuButton.click();
                revealAndFocus();
            } else if (input.getClientRects().length && !(sidebar && sidebar.inert)) {
                input.focus();
            } else {
                revealAndFocus();
            }
        }

        function openShortcutsModal() {
            var modal = getModal();
            if (!modal) return;
            reset();
            modal.hidden = false;
            modal.classList.remove('hidden');
            var filter = document.getElementById('shortcutsFilter');
            if (filter) {
                filter.value = '';
                filterShortcuts(filter);
                filter.focus();
            }
            if (window.HRUI) window.HRUI.refresh(modal);
        }

        function closeShortcutsModal() {
            var modal = getModal();
            reset();
            if (!modal) return;
            modal.hidden = true;
            modal.classList.add('hidden');
        }

        window.openShortcutsModal = openShortcutsModal;
        window.closeShortcutsModal = closeShortcutsModal;

        function filterShortcuts(filter) {
            var modal = getModal();
            if (!modal) return;
            var query = filter.value.trim().toLowerCase();
            var visible = 0;
            Array.from(modal.querySelectorAll('[data-shortcuts-group]')).forEach(function (group) {
                // A search that names the department shows all of its pages.
                var groupMatch = query && (group.getAttribute('data-shortcuts-search') || '').includes(query);
                var shown = 0;
                Array.from(group.querySelectorAll('[data-shortcut-item]')).forEach(function (item) {
                    var match = !query || groupMatch || item.textContent.toLowerCase().includes(query);
                    item.hidden = !match;
                    if (match) shown += 1;
                });
                group.hidden = shown === 0;
                visible += shown;
            });
            var empty = modal.querySelector('[data-shortcuts-empty]');
            if (empty) empty.hidden = visible > 0;
        }

        document.addEventListener('input', function (event) {
            if (event.target && event.target.id === 'shortcutsFilter') filterShortcuts(event.target);
        });

        document.addEventListener('click', function (event) {
            if (!event.target || !event.target.closest) return;
            if (event.target.closest('[data-shortcut-action="search"]')) {
                closeShortcutsModal();
                focusGlobalSearch();
            } else if (event.target.closest('#shortcutsModal a[data-shortcut-item]')) {
                closeShortcutsModal();
            }
        });

        function isEditing(node) {
            return !!(node && (node.isContentEditable || (node.closest && node.closest('input, textarea, select, [role="textbox"], [role="combobox"]'))));
        }

        document.addEventListener('keydown', function (event) {
            if (event.defaultPrevented || event.isComposing || event.keyCode === 229 || event.repeat) return;
            var path = typeof event.composedPath === 'function' ? event.composedPath() : [event.target];
            if (path.some(isEditing) || isEditing(document.activeElement)) return;

            if (event.key === 'Escape') { reset(); return; }

            if (event.key === '?' && !event.metaKey && !event.ctrlKey && !event.altKey) {
                event.preventDefault();
                openShortcutsModal();
                return;
            }

            var modal = getModal();
            if ((modal && !modal.hidden) || event.metaKey || event.ctrlKey || event.altKey) return;
            var key = event.key.length === 1 ? event.key.toUpperCase() : event.key;
            if (key === 'Shift') return;

            if (stage === 2) {
                window.clearTimeout(timer);
                event.preventDefault();
                var page = /^[1-9]$/.test(key) ? department.pages[Number(key) - 1] : (key === 'Enter' ? department.pages[0] : null);
                if (page) navigate(page.url);
                else reset();
                return;
            }

            if (stage === 1) {
                window.clearTimeout(timer);
                if (data.jumps[key]) {
                    event.preventDefault();
                    navigate(data.jumps[key].url);
                } else if (data.departments[key]) {
                    event.preventDefault();
                    stage = 2;
                    department = data.departments[key];
                    showPageHint(department);
                    // No number within a moment: open the department's first page.
                    timer = window.setTimeout(function () { navigate(department.pages[0].url); }, 1200);
                } else {
                    reset();
                }
                return;
            }

            if (event.shiftKey) return;
            if (key === 'G') {
                event.preventDefault();
                loadData();
                stage = 1;
                showDepartmentHint();
                timer = window.setTimeout(reset, 2500);
                return;
            }
            if (key === '/') {
                event.preventDefault();
                focusGlobalSearch();
            }
        });
    })();
    </script>
    <?php
}
