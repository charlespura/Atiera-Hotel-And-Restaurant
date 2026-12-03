<?php
require_once __DIR__ . '/../../../app/Support/navigation.php';

// This file only renders UI + JS
// search logic handled by search.php
?><!-- GLOBAL SEARCH -->
<div class="relative w-full px-2 mb-4 sidebar-search">
    <div class="relative flex items-center">

        <!-- SEARCH ICON BUTTON (collapsed view) -->
        <button
            class="search-icon hidden w-10 h-10 rounded-lg
                   bg-gray-700 hover:bg-gray-600
                   flex items-center justify-center transition"
            aria-label="Open search"
        >
            <svg class="h-5 w-5 text-gray-300" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                      d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
            </svg>
        </button>

        <!-- FULL SEARCH (expanded view) -->
        <div class="ui-field search-input relative w-full">
            <div class="ui-field-icon absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none" aria-hidden="true">
                <svg class="h-5 w-5 text-gray-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                          d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
                </svg>
            </div>

            <input
                type="text"
                id="inputSearch"
                placeholder=" Global Search..."
                autocomplete="off"
                aria-controls="searchResults"
                aria-haspopup="listbox"
                aria-expanded="false"
                class="w-full pl-7 pr-4 py-2 rounded-lg
                       bg-white text-gray-900 placeholder-gray-400
                       border border-gray-300
                       focus:outline-none transition-all duration-200"
            >
        </div>




        <!-- LOADING -->
        <div id="searchLoading"
             class="hidden absolute inset-y-0 right-0 pr-3 flex items-center">
            <div class="animate-spin rounded-full h-5 w-5 border-b-2 border-blue-500"></div>
        </div>

        <!-- CLEAR BUTTON -->
        <button
            id="clearSearch"
            class="hidden absolute inset-y-0 right-0 pr-3 flex items-center
                   text-gray-400 hover:text-gray-600 transition-colors"
            aria-label="Clear search"
        >
            <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                      d="M6 18L18 6M6 6l12 12" />
            </svg>
        </button>
    </div>



    <!-- RESULTS DROPDOWN -->
    <div
        id="searchResults"
        class="search-results-dropdown absolute left-0 right-0 mt-2 rounded-xl z-50 overflow-hidden
               opacity-0 transform -translate-y-2 pointer-events-none"
        role="listbox"
        aria-labelledby="inputSearch"
    >
        <div class="search-results-list custom-scrollbar">
            <!-- Results will be injected here -->
        </div>
        
<!-- SEARCH FOOTER -->
<div class="search-results-footer" aria-hidden="true">
  <span><kbd>↑↓</kbd><span>Navigate</span></span>
  <span><kbd>Enter</kbd><span>Open</span></span>
  <span><kbd>Esc</kbd><span>Close</span></span>
</div>
</div>

</div>
<style>
/* Search follows the active workspace theme and stays compact in the mobile drawer. */
.app-sidebar .search-input {
    border: 1px solid var(--border, #dce3ed);
    border-radius: 9px;
    background: var(--surface-muted, #eef2f7);
    transition: border-color .15s ease, box-shadow .15s ease;
}
.app-sidebar .search-input:focus-within {
    border-color: var(--accent, #244b85);
    box-shadow: 0 0 0 3px var(--focus-ring, rgba(60, 110, 190, .2));
}
.app-sidebar .search-input input,
.app-sidebar .search-input input:focus {
    border: 0 !important;
    background: transparent !important;
    box-shadow: none !important;
}
.app-sidebar .search-input input:focus-visible { outline: none; }
.app-sidebar #searchResults {
    z-index: 70;
    max-width: 100%;
    border: 1px solid var(--border, #dce3ed);
    border-radius: 13px;
    background: var(--surface, #fff);
    color: var(--text, #17243b);
    box-shadow: 0 14px 36px rgba(18, 35, 60, .16);
    transition: opacity .16s ease, transform .16s ease, visibility .16s ease;
    visibility: hidden;
}
.app-sidebar #searchResults.show {
    opacity: 1;
    transform: translateY(0);
    visibility: visible;
    pointer-events: auto;
}
.search-results-list {
    max-height: min(22rem, 42dvh);
    overflow-y: auto;
    overscroll-behavior: contain;
    scrollbar-width: thin;
    scrollbar-color: var(--border, #dce3ed) transparent;
}
.search-results-list::-webkit-scrollbar { width: 5px; }
.search-results-list::-webkit-scrollbar-track { background: transparent; }
.search-results-list::-webkit-scrollbar-thumb { border-radius: 6px; background: var(--border, #dce3ed); }
.search-result-item {
    display: grid;
    grid-template-columns: minmax(0, 1fr) 15px;
    align-items: center;
    gap: 10px;
    min-height: 48px;
    padding: 8px 12px;
    border-bottom: 1px solid var(--border, #dce3ed);
    color: var(--text, #17243b);
    text-decoration: none;
    animation: none;
    opacity: 1;
    transform: none;
    transition: background-color .12s ease, color .12s ease;
}
.search-result-item:last-child { border-bottom: 0; }
.search-result-item:hover,
.search-result-item[aria-selected="true"] {
    background: var(--surface-hover, #e7edf6);
    color: var(--text, #17243b);
}
.search-result-copy { min-width: 0; }
.search-result-title {
    display: block;
    overflow: hidden;
    color: inherit;
    font-size: 13px;
    font-weight: 620;
    line-height: 1.35;
    text-overflow: ellipsis;
    white-space: nowrap;
}
.search-result-category {
    display: block;
    margin-top: 2px;
    color: var(--muted, #5c6c82);
    font-size: 10px;
    letter-spacing: .045em;
    line-height: 1.2;
    text-transform: uppercase;
}
.search-result-arrow { width: 14px; height: 14px; color: var(--muted, #5c6c82); }
.search-match {
    padding: 0 .12em;
    border-radius: 3px;
    background: var(--accent-soft, #eaf0fa);
    color: var(--accent-strong, #183867);
    font-weight: 700;
}
.search-results-message {
    padding: 20px 14px;
    color: var(--muted, #5c6c82);
    text-align: center;
}
.search-results-message strong { display: block; color: var(--text, #17243b); font-size: 13px; font-weight: 650; }
.search-results-message span { display: block; margin-top: 3px; font-size: 11px; }
.search-results-message svg { width: 24px; height: 24px; margin: 0 auto 7px; color: var(--muted, #5c6c82); }
.search-results-message.is-error svg { color: var(--danger-text, #ac363e); }
.search-loading-spinner {
    width: 20px;
    height: 20px;
    margin: 0 auto 8px;
    border: 2px solid var(--border, #dce3ed);
    border-top-color: var(--accent, #244b85);
    border-radius: 50%;
    animation: search-spin .7s linear infinite;
}
@keyframes search-spin { to { transform: rotate(360deg); } }
.search-results-footer {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 8px;
    min-height: 36px;
    padding: 6px 10px;
    border-top: 1px solid var(--border, #dce3ed);
    background: var(--surface-muted, #eef2f7);
    color: var(--muted, #5c6c82);
    font-size: 10px;
}
.search-results-footer > span { display: inline-flex; align-items: center; gap: 5px; white-space: nowrap; }
.search-results-footer kbd {
    min-width: 20px;
    padding: 2px 4px;
    border: 1px solid var(--border, #dce3ed);
    border-radius: 4px;
    background: var(--surface, #fff);
    color: var(--text, #17243b);
    font: inherit;
    line-height: 1.2;
    text-align: center;
}
@media (max-width: 767px) {
    .search-results-list { max-height: min(20rem, 42dvh); }
    .search-result-item { min-height: 46px; padding: 7px 11px; }
}
@media (prefers-reduced-motion: reduce) {
    .app-sidebar #searchResults, .search-result-item, .app-sidebar .search-input { transition: none; }
    .search-loading-spinner { animation: none; }
}
</style>

<script>
document.addEventListener("DOMContentLoaded", () => {
    const inputSearch = document.getElementById("inputSearch");
    const resultsBox = document.getElementById("searchResults");
    const searchLoading = document.getElementById("searchLoading");
    const clearSearch = document.getElementById("clearSearch");
    
    // If component is not present on this page, exit safely
    if (!inputSearch || !resultsBox || !searchLoading || !clearSearch) return;
    const resultsContainer = resultsBox.querySelector('.search-results-list');
    if (!resultsContainer) return;

    let controller = null; // for aborting previous fetch
    let selectedIndex = -1; // for keyboard navigation
    let searchResults = []; // store results for keyboard nav
    let isDropdownVisible = false; // track dropdown state

    // Debounce function to prevent too many API calls
    const debounce = (func, wait) => {
        let timeout;
        return function executedFunction(...args) {
            const later = () => {
                clearTimeout(timeout);
                func(...args);
            };
            clearTimeout(timeout);
            timeout = setTimeout(later, wait);
        };
    };

    // Show dropdown with smooth animation
    const showDropdown = () => {
        if (!isDropdownVisible) {
            resultsBox.classList.add('show');
            isDropdownVisible = true;
        }
        inputSearch.setAttribute('aria-expanded', 'true');
    };

    // Hide dropdown with smooth animation
    const hideDropdown = () => {
        if (isDropdownVisible) {
            resultsBox.classList.remove('show');
            inputSearch.setAttribute('aria-expanded', 'false');
            setTimeout(() => {
                isDropdownVisible = false;
                // Only clear if still hidden
                if (!resultsBox.classList.contains('show')) {
                    resultsContainer.innerHTML = '';
                }
            }, 300); // Match CSS transition duration
        }
    };

    // Show loading indicator
    const showLoading = () => {
        searchLoading.classList.remove("hidden");
        resultsContainer.innerHTML = `
            <div class="search-results-message" role="status">
                <span class="search-loading-spinner" aria-hidden="true"></span>
                <strong>Searching</strong>
            </div>
        `;
        showDropdown();
    };

    // Hide loading indicator
    const hideLoading = () => {
        searchLoading.classList.add("hidden");
    };

    // Show clear button when there's text
    const updateClearButton = () => {
        if (inputSearch.value.trim().length > 0) {
            clearSearch.classList.remove('hidden');
        } else {
            clearSearch.classList.add('hidden');
        }
    };

    // Highlight matching text in search results
    const highlightText = (text, query) => {
        if (!query || !text) return text;
        const regex = new RegExp(`(${query.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')})`, 'gi');
        return text.replace(regex, '<mark class="search-match">$1</mark>');
    };

    const getResultCategory = (url) => {
        try {
            const segments = new URL(url, window.location.href).pathname.split('/').filter(Boolean);
            const publicIndex = segments.lastIndexOf('public');
            const module = publicIndex >= 0 ? segments[publicIndex + 1] : segments[segments.length - 2];
            const labels = {
                applicants: 'Applicants', timeAndattendance: 'Attendance', timeCheck: 'Clock in',
                ess: 'Self-Service', rbac: 'Roles & Permissions', restaurant: 'Restaurant',
                administrative: 'Administrative', financials: 'Financials', logistics: 'Logistics',
                payroll: 'Payroll', benefits: 'Benefits', compensation: 'Compensation',
                succession: 'Succession', recognition: 'Recognition', onboarding: 'Onboarding'
            };
            if (!module) return 'Workspace';
            return labels[module] || module.replace(/([a-z])([A-Z])/g, '$1 $2').replace(/^./, letter => letter.toUpperCase());
        } catch (_) {
            return 'Workspace';
        }
    };

    // Clear results and reset state
    const clearResults = () => {
        hideDropdown();
        selectedIndex = -1;
        searchResults = [];
        hideLoading();
    };

    // Clear search input and results
    const clearSearchInput = () => {
        inputSearch.value = '';
        inputSearch.focus();
        updateClearButton();
        clearResults();
    };

    // Perform the search
    const performSearch = async (query) => {
        if (query.length < 2) {
            clearResults();
            return;
        }

        // Show loading indicator
        showLoading();

        // Abort previous request if still running
        if (controller) controller.abort();
        controller = new AbortController();

        try {
            const res = await fetch(
                `<?= app_url() ?>/include/search.php?q=${encodeURIComponent(query)}`,
                { signal: controller.signal }
            );

            const data = await res.json();
            searchResults = data;
            
            if (!data.length) {
                resultsContainer.innerHTML = `
                    <div class="search-results-message">
                        <svg fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                            <circle cx="11" cy="11" r="7"/><path d="m16 16 4 4M8.5 11h5"/>
                        </svg>
                        <strong>No results found</strong>
                        <span>Try another keyword</span>
                    </div>
                `;
            } else {
                resultsContainer.innerHTML = data.map((item, index) => `
                    <a href="${item.url}"
                       class="search-result-item"
                       data-index="${index}"
                       role="option"
                       aria-selected="${index === 0 ? 'true' : 'false'}">
                        <span class="search-result-copy">
                            <span class="search-result-title">${highlightText(item.title, query)}</span>
                            <span class="search-result-category">${getResultCategory(item.url)}</span>
                        </span>
                        <svg class="search-result-arrow" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="m9 18 6-6-6-6" />
                        </svg>
                    </a>
                `).join("");
                
                // Set first result as selected by default
                selectedIndex = 0;
                updateSelectedItem();
            }

            showDropdown();
            hideLoading();
        } catch (err) {
            if (err.name !== "AbortError") {
                console.error("Search error:", err);
                resultsContainer.innerHTML = `
                    <div class="search-results-message is-error" role="alert">
                        <svg fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                            <circle cx="12" cy="12" r="9"/><path d="M12 8v5m0 3h.01"/>
                        </svg>
                        <strong>Search unavailable</strong>
                        <span>Please try again</span>
                    </div>
                `;
                showDropdown();
                hideLoading();
            }
        }
    };

    // Debounced search function (300ms delay)
    const debouncedSearch = debounce(performSearch, 300);

    // Update selected item styling
    const updateSelectedItem = () => {
        document.querySelectorAll('.search-result-item').forEach((item, index) => {
            item.setAttribute('aria-selected', index === selectedIndex ? 'true' : 'false');
        });
    };

    // Handle keyboard navigation
    const handleKeyDown = (e) => {
        const results = document.querySelectorAll('.search-result-item');
        
        if (e.key === 'Escape') {
            if (isDropdownVisible) {
                clearResults();
                inputSearch.blur();
                e.preventDefault();
            }
            return;
        }
        
        if (!results.length) {
            if (e.key === 'Enter' && inputSearch.value.trim().length >= 2) {
                performSearch(inputSearch.value.trim());
                e.preventDefault();
            }
            return;
        }

        switch (e.key) {
            case 'ArrowDown':
                e.preventDefault();
                selectedIndex = (selectedIndex + 1) % results.length;
                updateSelectedItem();
                // Scroll into view if needed
                results[selectedIndex].scrollIntoView({ block: 'nearest', behavior: 'smooth' });
                break;
                
            case 'ArrowUp':
                e.preventDefault();
                selectedIndex = selectedIndex <= 0 ? results.length - 1 : selectedIndex - 1;
                updateSelectedItem();
                // Scroll into view if needed
                results[selectedIndex].scrollIntoView({ block: 'nearest', behavior: 'smooth' });
                break;
                
            case 'Enter':
                if (selectedIndex >= 0 && searchResults[selectedIndex]) {
                    e.preventDefault();
                    const url = searchResults[selectedIndex].url;
                    if (window.HRNavigation) window.HRNavigation.navigate(url);
                    else window.location.href = url;
                }
                break;
        }
    };

    // Event listeners
    inputSearch.addEventListener("input", () => {
        const q = inputSearch.value.trim();
        updateClearButton();
        debouncedSearch(q);
    });

    inputSearch.addEventListener("keydown", handleKeyDown);

    // Focus handling
    inputSearch.addEventListener("focus", () => {
        const q = inputSearch.value.trim();
        if (q.length >= 2 && searchResults.length) {
            showDropdown();
        }
    });

    // Clear search button
    clearSearch.addEventListener("click", (e) => {
        e.preventDefault();
        e.stopPropagation();
        clearSearchInput();
    });

    // Hide dropdown on outside click
    document.addEventListener("click", (e) => {
        if (
            !inputSearch.contains(e.target) &&
            !resultsBox.contains(e.target) &&
            !clearSearch.contains(e.target)
        ) {
            hideDropdown();
        }
    });

    // Mouse enter/leave for result items
    resultsContainer.addEventListener("mouseover", (e) => {
        const item = e.target.closest('.search-result-item');
        if (item) {
            selectedIndex = parseInt(item.getAttribute('data-index'));
            updateSelectedItem();
        }
    });

    // Click on result item
    resultsContainer.addEventListener("click", (e) => {
        const item = e.target.closest('.search-result-item');
        if (item) {
            hideDropdown();
        }
    });

    // Initialize clear button visibility
    updateClearButton();

    // Clear search on page refresh (optional)
    window.addEventListener('beforeunload', () => {
        clearResults();
    });
});
</script>
