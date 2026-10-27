/* Shared native navigation and theme-aware chart labels. */
(function () {
  'use strict';
  if (window.HRModuleUI) { window.HRModuleUI.refresh(); return; }
  var menuStates = new WeakMap();

  function initializeModuleNavigation() {
    document.querySelectorAll('.module-nav').forEach(function (nav) {
      if (nav.dataset.navigationReady) return;
      nav.dataset.navigationReady = 'true';

      nav.querySelectorAll('a[href]').forEach(function (link) {
        var active = false;
        try {
          var target = new URL(link.getAttribute('href'), window.location.href);
          active = target.origin === window.location.origin
            && target.pathname === window.location.pathname;
        } catch (error) {
          // Leave malformed or non-page destinations as ordinary links.
        }
        link.classList.toggle('is-active', active);
        if (active) link.setAttribute('aria-current', 'page');
        else link.removeAttribute('aria-current');
      });

      nav.querySelectorAll('[data-module-nav-toggle]').forEach(function (button) {
        var wrapper = button.closest('.module-nav-dropdown');
        if (!wrapper) return;
        var menu = wrapper.querySelector('.module-nav-menu');
        if (!menu || menu.id !== button.getAttribute('aria-controls')) return;
        var arrow = button.querySelector('#configArrow');

        button.classList.toggle('is-active', !!menu.querySelector('[aria-current="page"]'));

        function setOpen(open, restoreFocus) {
          button.setAttribute('aria-expanded', String(open));
          menu.hidden = !open;
          menu.classList.toggle('hidden', !open);
          if (arrow) arrow.classList.toggle('rotate-180', open);
          if (restoreFocus) button.focus();
        }

        setOpen(false);
        button.addEventListener('click', function () {
          setOpen(button.getAttribute('aria-expanded') !== 'true');
        });
        button.addEventListener('keydown', function (event) {
          if (event.key !== 'ArrowDown') return;
          event.preventDefault();
          setOpen(true);
          var firstLink = menu.querySelector('a[href]');
          if (firstLink) firstLink.focus();
        });
        menuStates.set(button, { wrapper: wrapper, setOpen: setOpen });
        wrapper.addEventListener('focusout', function (event) {
          if (event.relatedTarget && !wrapper.contains(event.relatedTarget)) setOpen(false);
        });
      });
    });
  }

  // Delegation keeps outside-click and Escape handlers alive across content swaps
  // without retaining dropdowns from pages that have already been removed.
  function closeOutsideMenus(event) {
    document.querySelectorAll('.module-nav [data-module-nav-toggle]').forEach(function (button) {
      var state = menuStates.get(button);
      if (state && !state.wrapper.contains(event.target)) state.setOpen(false);
    });
  }

  function closeMenusOnEscape(event) {
    if (event.key !== 'Escape') return;
    document.querySelectorAll('.module-nav [data-module-nav-toggle]').forEach(function (button) {
      var state = menuStates.get(button);
      if (state && button.getAttribute('aria-expanded') === 'true') state.setOpen(false, true);
    });
  }

  function updateCharts() {
    if (!window.Chart || !window.Chart.instances) return;
    var palette = getComputedStyle(document.documentElement);
    var text = palette.getPropertyValue('--muted').trim();
    var border = palette.getPropertyValue('--border').trim();

    Object.values(window.Chart.instances).forEach(function (chart) {
      var options = chart.options;
      options.color = text;
      if (options.plugins && options.plugins.legend && options.plugins.legend.labels) {
        options.plugins.legend.labels.color = text;
      }
      if (options.plugins && options.plugins.title) options.plugins.title.color = text;
      Object.values(options.scales || {}).forEach(function (scale) {
        if (scale.ticks) scale.ticks.color = text;
        if (scale.title) scale.title.color = text;
        if (scale.grid) scale.grid.color = border;
        if (scale.border) scale.border.color = border;
      });
      chart.update('none');
    });
  }

  function initialize() {
    initializeModuleNavigation();
    updateCharts();
  }

  window.HRModuleUI = Object.freeze({ refresh: initialize });
  document.addEventListener('hr:navigation:complete', initialize);
  document.addEventListener('click', closeOutsideMenus);
  document.addEventListener('keydown', closeMenusOnEscape);

  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', initialize);
  else initialize();
  window.addEventListener('load', updateCharts);
  window.addEventListener('themeChanged', updateCharts);
})();
