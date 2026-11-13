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
                class="w-full pl-7 pr-4 py-2 rounded-lg
                       bg-white text-gray-900 placeholder-gray-400
                       border border-gray-300
                       focus:border-blue-500 focus:ring-2 focus:ring-blue-500/30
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
        class="absolute left-0 right-0 mt-2 bg-gray-900/95 backdrop-blur-md
               border border-gray-700/80 rounded-xl shadow-2xl z-50 overflow-hidden
               opacity-0 transform -translate-y-2 pointer-events-none transition-all duration-300"
        role="listbox"
        aria-labelledby="inputSearch"
    >
        <div class="max-h-96 overflow-y-auto custom-scrollbar">
            <!-- Results will be injected here -->
        </div>
        
<!-- SEARCH FOOTER -->
<div class="border-t border-gray-800 bg-gray-900/80 px-3 py-2 text-xs text-gray-400">
  <div class="flex flex-col gap-2 sm:flex-row sm:justify-between sm:items-center">

    <div class="flex items-center justify-between sm:space-x-3 sm:justify-start">
      <div class="flex items-center space-x-2">
        <kbd class="px-1.5 py-0.5 bg-gray-800 rounded">↑↓</kbd>
        <span class="hidden xs:inline">Navigate</span>
      </div>

      <div class="flex items-center space-x-2">
        <kbd class="px-1.5 py-0.5 bg-gray-800 rounded">Enter</kbd>
        <span class="hidden xs:inline">Select</span>
      </div>

      <div class="flex items-center space-x-2">
        <kbd class="px-1.5 py-0.5 bg-gray-800 rounded">Esc</kbd>
        <span class="hidden xs:inline">Close</span>
      </div>
    </div>

  </div>
</div>
</div>

</div>
<style>
/* Custom scrollbar for search results */
.custom-scrollbar::-webkit-scrollbar {
    width: 6px;
}

.custom-scrollbar::-webkit-scrollbar-track {
    background: transparent;
}

.custom-scrollbar::-webkit-scrollbar-thumb {
    background: rgba(255, 255, 255, 0.1);
    border-radius: 3px;
    transition: background 0.2s ease;
}

.custom-scrollbar::-webkit-scrollbar-thumb:hover {
    background: rgba(255, 255, 255, 0.2);
}

/* Smooth dropdown animations */
#searchResults {
    transition: opacity 0.3s ease, transform 0.3s ease, visibility 0.3s ease;
    visibility: hidden;
}

#searchResults.show {
    opacity: 1;
    transform: translateY(0);
    visibility: visible;
    pointer-events: auto;
}

/* Smooth result items animation */
.search-result-item {
    animation: slideIn 0.2s ease forwards;
    opacity: 0;
    transform: translateX(-10px);
}

@keyframes slideIn {
    to {
        opacity: 1;
        transform: translateX(0);
    }
}

/* Staggered animation for result items */
.search-result-item:nth-child(1) { animation-delay: 0.05s; }
.search-result-item:nth-child(2) { animation-delay: 0.1s; }
.search-result-item:nth-child(3) { animation-delay: 0.15s; }
.search-result-item:nth-child(4) { animation-delay: 0.2s; }
.search-result-item:nth-child(5) { animation-delay: 0.25s; }
.search-result-item:nth-child(n+6) { animation-delay: 0.3s; }

/* Glass morphism effect */
.glass-effect {
    background: rgba(17, 24, 39, 0.95);
    backdrop-filter: blur(12px) saturate(180%);
    -webkit-backdrop-filter: blur(12px) saturate(180%);
    border: 1px solid rgba(255, 255, 255, 0.08);
}

/* Loading animation */
@keyframes pulse {
    0%, 100% { opacity: 1; }
    50% { opacity: 0.5; }
}

.loading-pulse {
    animation: pulse 1.5s ease-in-out infinite;
}
</style>

<script>
document.addEventListener("DOMContentLoaded", () => {
    const inputSearch = document.getElementById("inputSearch");
    const resultsBox = document.getElementById("searchResults");
    const searchLoading = document.getElementById("searchLoading");
    const clearSearch = document.getElementById("clearSearch");
    const resultsContainer = resultsBox.querySelector('.max-h-96');
    
    // If component is not present on this page, exit safely
    if (!inputSearch || !resultsBox) return;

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
    };

    // Hide dropdown with smooth animation
    const hideDropdown = () => {
        if (isDropdownVisible) {
            resultsBox.classList.remove('show');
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
            <div class="flex flex-col items-center justify-center px-4 py-12">
                <div class="animate-spin rounded-full h-8 w-8 border-b-2 border-blue-500 mb-3"></div>
                <p class="text-gray-400">Searching...</p>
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
        return text.replace(regex, '<mark class="bg-blue-500/30 text-blue-300 rounded px-0.5">$1</mark>');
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
                `<?= hr3_url() ?>/include/search.php?q=${encodeURIComponent(query)}`,
                { signal: controller.signal }
            );

            const data = await res.json();
            searchResults = data;
            
            if (!data.length) {
                resultsContainer.innerHTML = `
                    <div class="flex flex-col items-center justify-center px-4 py-12 text-gray-400">
                        <svg class="h-16 w-16 mb-4 opacity-50" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M9.172 16.172a4 4 0 015.656 0M9 10h.01M15 10h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                        </svg>
                        <p class="font-medium text-lg mb-1">No results found</p>
                        <p class="text-sm">Try different keywords or check your spelling</p>
                    </div>
                `;
            } else {
                resultsContainer.innerHTML = data.map((item, index) => `
                    <a href="${item.url}"
                       class="search-result-item block px-5 py-4 border-b border-gray-800/50 last:border-b-0
                              hover:bg-gray-800/70 transition-all duration-200
                              ${index === 0 ? 'bg-gray-800/50' : ''}"
                       data-index="${index}"
                       role="option"
                       aria-selected="${index === 0 ? 'true' : 'false'}">
                        <div class="flex items-start space-x-3">
                            ${item.icon ? `
                                <div class="flex-shrink-0 mt-1">
                                    <div class="h-8 w-8 rounded-lg bg-blue-500/10 flex items-center justify-center">
                                        <span class="text-blue-400">${item.icon}</span>
                                    </div>
                                </div>
                            ` : ''}
                            <div class="flex-1 min-w-0">
                                <div class="flex items-center justify-between mb-1">
                                    <div class="font-medium text-white truncate text-base">
                                        ${highlightText(item.title, query)}
                                    </div>
                                    ${item.badge ? `<span class="ml-2 px-2 py-1 text-xs bg-gray-800 rounded-full text-gray-300">${item.badge}</span>` : ''}
                                </div>
                                ${item.description ? `
                                    <div class="text-sm text-gray-400 mb-2 line-clamp-2">
                                        ${highlightText(item.description, query)}
                                    </div>
                                ` : ''}
                                <div class="flex items-center space-x-3">
                                    ${item.category ? `<span class="text-xs px-2.5 py-1 bg-gray-800/80 rounded-full text-gray-300">${item.category}</span>` : ''}
                                    ${item.date ? `<span class="text-xs text-gray-500">${item.date}</span>` : ''}
                                </div>
                            </div>
                            <div class="flex-shrink-0 opacity-0 group-hover:opacity-100 transition-opacity">
                                <svg class="h-5 w-5 text-gray-500" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7" />
                                </svg>
                            </div>
                        </div>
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
                    <div class="flex flex-col items-center justify-center px-4 py-12 text-red-400">
                        <svg class="h-16 w-16 mb-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-2.5L13.732 4c-.77-.833-1.998-.833-2.732 0L4.732 16.5c-.77.833.192 2.5 1.732 2.5z" />
                        </svg>
                        <p class="font-medium text-lg mb-1">Search failed</p>
                        <p class="text-sm">Please try again later</p>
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
            item.classList.toggle('bg-gray-800/50', index === selectedIndex);
            item.setAttribute('aria-selected', index === selectedIndex ? 'true' : 'false');
            
            // Add subtle scale effect to selected item
            if (index === selectedIndex) {
                item.style.transform = 'scale(1.01)';
            } else {
                item.style.transform = 'scale(1)';
            }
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

    // Add input focus effect
    inputSearch.addEventListener('focus', () => {
        inputSearch.parentElement.classList.add('ring-2', 'ring-blue-500/30');
    });

    inputSearch.addEventListener('blur', () => {
        inputSearch.parentElement.classList.remove('ring-2', 'ring-blue-500/30');
    });

    // Clear search on page refresh (optional)
    window.addEventListener('beforeunload', () => {
        clearResults();
    });
});
</script>
