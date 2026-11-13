<?php
/**
 * Keyboard Shortcuts Helper
 * Include this file to add keyboard shortcut functionality
 */

// Include the shortcuts definition
require_once dirname(__DIR__, 3) . '/bootstrap/paths.php';
require_once HR3_ROOT . '/config/keyboard-shortcuts.php';

// Get current user role (you need to implement this based on your auth system)
function getCurrentUserRole() {
    // This should be implemented based on your authentication system
    // For now, returning a default - you'll need to modify this

    if (isset($_SESSION['user_role'])) {
        return $_SESSION['user_role'];
    }
    return 'Employee'; // Default role
}

// Function to render shortcuts modal with role-based filtering
function renderShortcutsModal() {
    global $KEYBOARD_SHORTCUTS;
    
    // Get current user role
    $userRole = getCurrentUserRole();
    
    // Filter shortcuts by user role
    $filteredShortcuts = array_filter($KEYBOARD_SHORTCUTS, function($shortcut) use ($userRole) {
        return in_array($userRole, $shortcut['roles']);
    });
    
    // Detect platform (simplified - you might want better detection)
    $platform = (strpos($_SERVER['HTTP_USER_AGENT'], 'Mac') !== false) ? 'mac' : 'windows';
    
    $groupedShortcuts = [];
    foreach ($filteredShortcuts as $shortcut) {
        $groupedShortcuts[$shortcut['category']][] = $shortcut;
    }
    ?>
    <!-- Keyboard Shortcuts Modal -->
    <div id="shortcutsModal" class="ui-modal shortcuts-modal" style="display: none;" data-ui-modal="" role="dialog" aria-modal="true" aria-labelledby="shortcuts_helper-shortcutsModal-title">
        <div class="ui-modal-panel shortcuts-modal-content">
            <div class="shortcuts-modal-header">
                <h2 id="shortcuts_helper-shortcutsModal-title" class="ui-modal-title">Keyboard Shortcuts <span class="role-badge"><?php echo htmlspecialchars($userRole); ?></span></h2>
                <button class="ui-button ui-button-secondary close-btn" onclick="closeShortcutsModal()" data-ui-modal-close="" aria-label="Close dialog" type="button">&times;</button>
            </div>
            <div class="shortcuts-modal-body">
                <div class="platform-indicator">
                    <span class="platform-badge <?php echo $platform; ?>">
                        <?php echo $platform === 'mac' ? '🍎 Mac Shortcuts' : '🪟 Windows Shortcuts'; ?>
                    </span>
                </div>
                
                <?php if (empty($groupedShortcuts)): ?>
                    <div class="no-shortcuts">
                        <p>No shortcuts available for your role.</p>
                    </div>
                <?php else: ?>
                    <?php foreach ($groupedShortcuts as $category => $shortcuts): ?>
                        <?php if (!empty($shortcuts)): ?>
                            <div class="shortcut-category">
                                <h3><?php echo htmlspecialchars($category); ?></h3>
                                <div class="ui-table-scroll w-full overflow-x-auto">
<table class="ui-table shortcuts-table">
                                    <thead>
                                        <tr>
                                            <th>Action</th>
                                            <th>Shortcut</th>
                                            <th>Description</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($shortcuts as $shortcut): ?>
                                            <?php if (!isset($shortcut['disabled']) || !$shortcut['disabled']): ?>
                                                <tr onclick="executeShortcut('<?php echo htmlspecialchars($shortcut['url']); ?>')" 
                                                    class="shortcut-row <?php echo hasNavigationUrl($shortcut) ? 'clickable' : ''; ?>">
                                                    <td>
                                                        <strong><?php echo htmlspecialchars($shortcut['title']); ?></strong>
                                                    </td>
                                                    <td class="shortcut-keys">
                                                        <kbd><?php echo formatShortcutKeys($shortcut['keys'][$platform], $platform); ?></kbd>
                                                    </td>
                                                    <td><?php echo htmlspecialchars($shortcut['description']); ?></td>
                                                </tr>
                                            <?php endif; ?>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
</div>
                            </div>
                        <?php endif; ?>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
            <div class="shortcuts-modal-footer">
                <p>Press <kbd><?php echo $platform === 'mac' ? '⇧ ?' : 'Shift + ?'; ?></kbd> to open this dialog anytime</p>
            </div>
        </div>
    </div>

    <style>
    .shortcuts-modal {
        display: none;
        position: fixed;
        z-index: 9999;
        left: 0;
        top: 0;
        width: 100%;
        height: 100%;
        background-color: rgba(0,0,0,0.5);
        animation: fadeIn 0.3s;
    }

    @keyframes fadeIn {
        from { opacity: 0; }
        to { opacity: 1; }
    }

    .shortcuts-modal-content {
        background-color: var(--ps-page-panel, #fefefe);
        margin: 5% auto;
        padding: 20px;
        border: 1px solid var(--ps-page-border, #888);
        width: 80%;
        max-width: 900px;
        max-height: 80vh;
        overflow-y: auto;
        border-radius: 8px;
        box-shadow: 0 4px 6px rgba(0,0,0,0.1);
        animation: slideIn 0.3s;
    }

    @keyframes slideIn {
        from { transform: translateY(-50px); opacity: 0; }
        to { transform: translateY(0); opacity: 1; }
    }

    .shortcuts-modal-header {
        display: flex;
        justify-content: space-between;
        align-items: center;
        border-bottom: 2px solid #eee;
        padding-bottom: 10px;
        margin-bottom: 20px;
    }

    .shortcuts-modal-header h2 {
        margin: 0;
        color: var(--ps-page-text, #333);
        display: flex;
        align-items: center;
        gap: 10px;
    }

    .role-badge {
        font-size: 14px;
        padding: 4px 8px;
        background-color: #0078d4;
        color: white;
        border-radius: 4px;
        text-transform: capitalize;
    }

    .close-btn {
        background: none;
        border: none;
        font-size: 28px;
        cursor: pointer;
        color: var(--ps-page-text, #666);
    }

    .close-btn:hover {
        color: var(--ps-page-text, #000);
    }

    .platform-indicator {
        text-align: center;
        margin-bottom: 20px;
    }

    .platform-badge {
        display: inline-block;
        padding: 5px 15px;
        border-radius: 20px;
        font-weight: bold;
    }

    .platform-badge.mac {
        background-color: #f0f0f0;
        color: #333;
    }

    .platform-badge.windows {
        background-color: #0078d4;
        color: white;
    }

    .shortcut-category {
        margin-bottom: 30px;
    }

    .shortcut-category h3 {
        color: #0078d4;
        border-bottom: 1px solid #0078d4;
        padding-bottom: 5px;
        margin-bottom: 15px;
    }

    .shortcuts-table {
        width: 100%;
        border-collapse: collapse;
    }

    .shortcuts-table th {
        text-align: left;
        padding: 10px;
        background-color: var(--ps-page-panel, #f5f5f5);
        font-weight: bold;
        color: var(--ps-page-text, #111);
    }

    .shortcuts-table td {
        padding: 8px 10px;
        border-bottom: 1px solid var(--ps-page-border, #eee);
        color: var(--ps-page-text, #111);
    }

    .shortcut-row.clickable {
        cursor: pointer;
        transition: background-color 0.2s;
    }

    .shortcut-row.clickable:hover {
        background-color: rgba(255,255,255,0.08);
    }

    .shortcut-keys kbd {
        background-color: rgba(255,255,255,0.08);
        border: 1px solid var(--ps-page-border, #ccc);
        border-radius: 3px;
        box-shadow: 0 1px 0 rgba(0,0,0,0.2);
        color: var(--ps-page-text, #333);
        display: inline-block;
        font-size: 12px;
        font-weight: bold;
        line-height: 1;
        padding: 4px 7px;
        white-space: nowrap;
        margin: 2px;
    }

    .shortcuts-modal-footer {
        border-top: 2px solid var(--ps-page-border, #eee);
        padding-top: 15px;
        margin-top: 20px;
        text-align: center;
        color: var(--ps-page-text, #666);
    }

    .shortcuts-modal-footer kbd {
        background-color: var(--ps-page-text, #333);
        border: 1px solid var(--ps-page-border, #666);
        color: #f8fafc;
        padding: 2px 5px;
        border-radius: 3px;
    }

    .no-shortcuts {
        text-align: center;
        padding: 40px;
        color: var(--ps-page-text, #666);
        font-style: italic;
    }

    /* Search highlight */
    .shortcut-highlight {
        background-color: #fff3cd;
        transition: background-color 0.3s;
    }
    </style>

    <script>
    // Shortcuts modal functionality
    function openShortcutsModal() {
        document.getElementById('shortcutsModal').style.display = 'block';
        document.body.style.overflow = 'hidden';
    }

    function closeShortcutsModal() {
        document.getElementById('shortcutsModal').style.display = 'none';
        document.body.style.overflow = 'auto';
    }

    function navigateShortcut(url) {
        if (window.HRNavigation) window.HRNavigation.navigate(url);
        else window.location.href = url;
    }

    function executeShortcut(url) {
        if (url && url !== '#' && url !== 'javascript:void(0);') {
            if (url.startsWith('javascript:')) {
                eval(url.substring(11));
            } else {
                navigateShortcut(url);
            }
            closeShortcutsModal();
        }
    }

    // Keyboard shortcut handling
    document.addEventListener('keydown', function(e) {
        // Text-entry keys belong to the editor, including the chatbot composer.
        // Inspect the composed path as well as focus for nested/shadow editors.
        if (e.defaultPrevented || e.isComposing || e.keyCode === 229 || e.repeat) return;
        function isEditing(node) {
            return node && (node.isContentEditable || (node.closest &&
                node.closest('input, textarea, select, [role="textbox"], [role="combobox"]')));
        }
        var path = typeof e.composedPath === 'function' ? e.composedPath() : [e.target];
        if (path.some(isEditing) || isEditing(document.activeElement)) return;

        // Show shortcuts modal on Shift+? or F1
        if ((e.shiftKey && e.key === '?') || e.key === 'F1') {
            e.preventDefault();
            openShortcutsModal();
            return;
        }

        // Handle other shortcuts
        var platform = '<?php echo $platform; ?>';
        var key = e.key.toLowerCase();
        var ctrlPressed = platform === 'windows' ? e.ctrlKey : e.metaKey;
        var altPressed = e.altKey;
        var shiftPressed = e.shiftKey;

        <?php 
        // Only include shortcuts that are navigational and not disabled
        $navigationalShortcuts = array_filter($filteredShortcuts, function($shortcut) {
            return hasNavigationUrl($shortcut) && !isset($shortcut['disabled']);
        });
        
        foreach ($navigationalShortcuts as $shortcut): 
            $keys = $shortcut['keys'][$platform];
            
            // Handle modifier keys
            $hasCmd = in_array('⌘', $keys) || in_array('Ctrl', $keys);
            $hasShift = in_array('⇧', $keys) || in_array('Shift', $keys);
            $hasAlt = in_array('⌥', $keys) || in_array('Alt', $keys);
            
            // Get the actual key (non-modifier)
            $actualKey = '';
            foreach ($keys as $k) {
                if (!in_array($k, ['⌘', 'Ctrl', '⇧', 'Shift', '⌥', 'Alt', '+'])) {
                    $actualKey = strtolower($k);
                    break;
                }
            }
            
            // Skip if no actual key found
            if (empty($actualKey)) continue;
            ?>
            
            // Check for this shortcut
            if (<?php echo $hasCmd ? 'ctrlPressed' : '!ctrlPressed'; ?> &&
                <?php echo $hasAlt ? 'altPressed' : '!altPressed'; ?> &&
                <?php echo $hasShift ? 'shiftPressed' : '!shiftPressed'; ?> &&
                key === '<?php echo $actualKey; ?>') {
                e.preventDefault();
                navigateShortcut('<?php echo $shortcut['url']; ?>');
                return;
            }
        <?php endforeach; ?>
    });

    // Close modal when clicking outside
    window.onclick = function(event) {
        var modal = document.getElementById('shortcutsModal');
        if (event.target == modal) {
            closeShortcutsModal();
        }
    }
    </script>
    <?php
}

// Function to add shortcut button to your page
function renderShortcutButton() {
    ?>
    <button onclick="openShortcutsModal()" class="shortcut-btn" title="Keyboard Shortcuts (Shift+? or F1)">
        <span class="shortcut-icon">⌨️</span>
        <span class="shortcut-text">Shortcuts</span>
        <span class="shortcut-hint">Shift+?</span>
    </button>

    <style>
    .shortcut-btn {
        display: inline-flex;
        align-items: center;
        gap: 8px;
        padding: 8px 16px;
        background-color: #f8f9fa;
        border: 1px solid #ddd;
        border-radius: 4px;
        cursor: pointer;
        font-size: 14px;
        transition: all 0.2s;
    }

    .shortcut-btn:hover {
        background-color: #e9ecef;
        border-color: #0078d4;
    }

    .shortcut-icon {
        font-size: 16px;
    }

    .shortcut-hint {
        color: #666;
        font-size: 12px;
        margin-left: 4px;
    }
    </style>
    <?php
}

// Function to add quick search for shortcuts
function renderShortcutSearch() {
    ?>
    <div class="shortcut-search">
        <input type="text" id="shortcutSearch" placeholder="Search shortcuts..." onkeyup="searchShortcuts()">
        <span class="search-icon">🔍</span>
    </div>

    <style>
    .shortcut-search {
        position: relative;
        margin: 20px 0;
    }

    .shortcut-search input {
        width: 100%;
        padding: 10px 15px 10px 40px;
        border: 1px solid #ddd;
        border-radius: 4px;
        font-size: 16px;
    }

    .shortcut-search .search-icon {
        position: absolute;
        left: 12px;
        top: 50%;
        transform: translateY(-50%);
        color: #999;
    }
    </style>

    <script>
    function searchShortcuts() {
        var searchTerm = document.getElementById('shortcutSearch').value.toLowerCase();
        var categories = document.querySelectorAll('.shortcut-category');
        
        categories.forEach(function(category) {
            var rows = category.querySelectorAll('.shortcut-row');
            var hasVisibleRows = false;
            
            rows.forEach(function(row) {
                var text = row.textContent.toLowerCase();
                if (text.includes(searchTerm) || searchTerm === '') {
                    row.style.display = 'table-row';
                    hasVisibleRows = true;
                } else {
                    row.style.display = 'none';
                }
            });
            
            // Hide category if no visible rows
            if (hasVisibleRows || searchTerm === '') {
                category.style.display = 'block';
            } else {
                category.style.display = 'none';
            }
        });
    }
    </script>
    <?php
}

// Function to initialize shortcuts on a page
function initializeShortcuts() {
    ?>
    <script>
    // Make sure modal functions are available globally
    window.openShortcutsModal = openShortcutsModal;
    window.closeShortcutsModal = closeShortcutsModal;
    window.executeShortcut = executeShortcut;
    </script>
    <?php
}
?>
