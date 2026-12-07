/*
 * jQuery DataTables for every list table (public/assets/vendor/datatables, loaded once by config/assets.php).
 *
 * - A list table in the page becomes a DataTable automatically: search, sorting, 10/25/50/100 per
 *   page and page numbers. The server's row order is kept until someone sorts a column.
 * - A page's own $('#t').DataTable({...}) replaces the automatic one, so its options win.
 * - Opt a table out with data-no-datatable (on the table or a parent).
 * - Per-table settings use DataTables' own attributes: data-page-length="25",
 *   data-order='[[2,"desc"]]', and data-orderable="false" on a <th>.
 * - Server-side lists: data-dt-server="/path/to/endpoint.php" (JSON from app/Support/system/datatables.php)
 *   and optional data-dt-form="#filters" whose fields are sent with every request.
 * - A "No records" row (one cell spanning the table) becomes the table's empty message.
 * - When page JavaScript rewrites the rows of an automatic table, the DataTable follows.
 */
(function (window, document) {
  'use strict';
  var $ = window.jQuery;
  if (!$ || !$.fn || !$.fn.dataTable) return;
  if (window.HRDataTables) { window.HRDataTables.scan(); return; }

  var DataTable = $.fn.dataTable;
  var AUTO = 'data-hr-datatable';
  var SMALL = 10;
  var NOT_SORTABLE = /^(actions?|options?|manage|tools?|select|#)?$/i;
  var OUTSIDE = 'aside, nav, header, #headerContainer, [data-hr-sidebar], .chatbot-widget, [id*="chatbot" i], .shortcuts-modal, ' +
    '[data-ui-modal], .ui-modal, .modal, dialog, [role="dialog"], [data-no-datatable], .hr-export-bar';
  var watchers = new Map();

  // A broken table is reported in the console instead of an alert() in front of the page.
  DataTable.ext.errMode = function (settings, techNote, message) {
    if (window.console) window.console.warn('DataTables: ' + message);
  };

  $.extend(true, DataTable.defaults, {
    destroy: true,          // a page's own init replaces the automatic one
    autoWidth: false,
    pageLength: 10,
    lengthMenu: [10, 25, 50, 100],
    order: [],              // keep the server's order until a column is clicked
    language: {
      search: 'Search records',
      searchPlaceholder: 'Search records…',
      lengthMenu: '_MENU_ per page',
      info: 'Showing _START_ to _END_ of _TOTAL_ records',
      infoEmpty: 'No records to show',
      infoFiltered: '(filtered from _MAX_)',
      emptyTable: 'No records found.',
      zeroRecords: 'No matching records found.',
      loadingRecords: 'Loading…',
      processing: 'Loading…'
    }
  });
  // A deep $.extend merges arrays item by item, so an empty array would keep DataTables' [[0, 'asc']].
  DataTable.defaults.order = [];
  DataTable.defaults.aaSorting = [];

  /* A small table needs no page-size menu or pager (and a tiny one no search box). */
  $(document).on('draw.dt', function (event, settings) {
    if (!settings || !settings.nTableWrapper) return;
    var api = new DataTable.Api(settings);
    var info = api.page.info();
    var container = settings.nTableWrapper;
    container.classList.toggle('hr-dt-single-page', info.recordsTotal <= Math.min(SMALL, info.length < 0 ? SMALL : info.length));
    container.classList.toggle('hr-dt-tiny', info.recordsTotal <= 5 && !api.search());
  });

  function inside(node, selector) {
    for (var el = node.parentElement; el && el !== document.body; el = el.parentElement) {
      if (el.matches(selector)) return true;
    }
    return false;
  }

  function columnCount(table) {
    var row = table.tHead && table.tHead.rows[0];
    if (!row) return 0;
    return Array.from(row.cells).reduce(function (sum, cell) { return sum + (cell.colSpan || 1); }, 0);
  }

  function placeholder(row, columns) {
    return row.cells.length === 1 && (row.cells[0].colSpan > 1 || columns === 1);
  }

  function hasFormControl(cell) {
    return !!cell.querySelector('input:not([type="checkbox"]):not([type="hidden"]):not([type="radio"]), select, textarea');
  }

  /** null when DataTables cannot handle the table safely; otherwise its placeholder rows. */
  function analyse(table) {
    if (table.hasAttribute('data-no-datatable') || table.hasAttribute('data-ui-table-grid')) return null;
    if (inside(table, OUTSIDE) || table.querySelector('table') || inside(table, 'table')) return null;
    if (table.tBodies.length !== 1 || !table.tHead || !table.tHead.rows.length) return null;
    // Inside one big form (bulk checkboxes, batch entry), rows on other pages would be left out of the
    // submit, because DataTables takes them out of the document. Such tables stay plain.
    if (table.closest('form') && table.tBodies[0].querySelector('input, select, textarea')) return null;
    var columns = columnCount(table);
    if (columns < 2) return null;
    var rows = Array.from(table.tBodies[0].rows);
    var placeholders = [];
    var data = 0, cells = 0, controls = 0;
    for (var i = 0; i < rows.length; i++) {
      var row = rows[i];
      if (placeholder(row, columns)) { placeholders.push(row); continue; }
      if (row.cells.length !== columns) return null;
      for (var c = 0; c < row.cells.length; c++) {
        var cell = row.cells[c];
        if (cell.colSpan > 1 || cell.rowSpan > 1 || cell.tagName === 'TH' && c > 0) return null;
        if (data < 20) { cells++; if (hasFormControl(cell)) controls++; }
      }
      data++;
    }
    if (placeholders.length && data) return null; // group or subtotal rows
    if (cells && controls / cells > 0.5) return null; // a data-entry grid, not a list
    return { placeholders: placeholders };
  }

  function text(node) { return (node.textContent || '').replace(/\s+/g, ' ').trim(); }

  function columnDefs(table) {
    var row = table.tHead.rows[table.tHead.rows.length - 1];
    var fixed = [];
    Array.from(row.cells).forEach(function (cell, index) {
      if (cell.hasAttribute('data-orderable')) return;
      if (NOT_SORTABLE.test(text(cell)) || cell.querySelector('input, button, select')) fixed.push(index);
    });
    return fixed.length ? [{ targets: fixed, orderable: false, searchable: false }] : [];
  }

  function serverOptions(table) {
    var url = table.getAttribute('data-dt-server');
    var formSelector = table.getAttribute('data-dt-form');
    var headings = Array.from(table.tHead.rows[table.tHead.rows.length - 1].cells);
    var labels = headings.map(text);
    var aligns = headings.map(function (cell) {
      return ['hr-num', 'text-right', 'text-center'].filter(function (name) { return cell.classList.contains(name); });
    });
    return {
      serverSide: true,
      processing: true,
      searchDelay: 350,
      // Rows from the server get the same data-label (phone layout) and alignment as rows printed by PHP.
      createdRow: function (row) {
        Array.from(row.cells).forEach(function (cell, index) {
          if (labels[index] && !cell.hasAttribute('data-label')) cell.setAttribute('data-label', labels[index]);
          if (aligns[index] && aligns[index].length) cell.classList.add.apply(cell.classList, aligns[index]);
        });
      },
      ajax: {
        url: url,
        type: 'GET',
        data: function (request) {
          var form = formSelector && document.querySelector(formSelector);
          if (!form) return;
          new window.FormData(form).forEach(function (value, name) {
            if (typeof value === 'string' && value !== '' && !(name in request)) request[name] = value;
          });
        }
      }
    };
  }

  function setup(table) {
    if (DataTable.isDataTable(table) || table.hasAttribute(AUTO)) return;
    var plan = analyse(table);
    if (!plan) return;
    var empty = plan.placeholders.length ? text(plan.placeholders[0]) : '';
    plan.placeholders.forEach(function (row) { row.remove(); });
    var options = { columnDefs: columnDefs(table) };
    if (empty) options.language = { emptyTable: empty, zeroRecords: 'No matching records found.' };
    if (table.hasAttribute('data-dt-server')) $.extend(options, serverOptions(table));
    try {
      $(table).DataTable(options);
    } catch (error) {
      if (window.console) window.console.warn('DataTables could not set up a table', table, error);
      return;
    }
    if (!DataTable.isDataTable(table)) return;
    table.setAttribute(AUTO, '');
    if (!table.hasAttribute('data-dt-server')) watch(table);
    var settings = $(table).DataTable().settings()[0];
    unwrapScroller(settings.nTableWrapper);
  }

  /* components.js puts plain tables in a scroller; a DataTable scrolls its own table cell instead. */
  function unwrapScroller(container) {
    var scroller = container && container.parentElement;
    if (scroller && scroller.classList.contains('ui-table-scroll') && scroller.children.length === 1) scroller.replaceWith(container);
  }

  /* Rows added or removed by page JavaScript are copied into the DataTable. */
  function watch(table) {
    var body = table.tBodies[0];
    var observer = new MutationObserver(function (records) { follow(table, body, records); });
    observer.observe(body, { childList: true });
    watchers.set(table, observer);
    var $table = $(table);
    // DataTables' own redraws are not page changes.
    $table.on('draw.dt.hrauto', function () { observer.takeRecords(); });
    $table.on('destroy.dt.hrauto', function () { stopWatching(table); });
  }

  function stopWatching(table) {
    var observer = watchers.get(table);
    if (observer) { observer.takeRecords(); observer.disconnect(); watchers.delete(table); }
    $(table).off('.hrauto');
    table.removeAttribute(AUTO);
  }

  function follow(table, body, records) {
    if (!DataTable.isDataTable(table)) { stopWatching(table); return; }
    var api = $(table).DataTable();
    var known = new Set(api.rows().nodes().toArray());
    var columns = api.columns().count();
    var added = [], removed = [];
    records.forEach(function (record) {
      record.addedNodes.forEach(function (node) { if (node.nodeName === 'TR') added.push(node); });
      record.removedNodes.forEach(function (node) { if (node.nodeName === 'TR') removed.push(node); });
    });
    var fresh = added.filter(function (row) {
      return row.parentNode === body && !known.has(row) && !row.querySelector('td.dt-empty');
    });
    var gone = removed.filter(function (row) { return known.has(row) && !row.isConnected; });
    if (!fresh.length && !gone.length) return;
    var rows = fresh.filter(function (row) { return !placeholder(row, columns); });
    var notes = fresh.filter(function (row) { return placeholder(row, columns); });
    if (rows.some(function (row) {
      return row.cells.length !== columns || Array.from(row.cells).some(function (cell) { return cell.colSpan > 1 || cell.rowSpan > 1; });
    })) {
      // Rows DataTables cannot hold: give the table back to the page as plain HTML.
      stopWatching(table);
      api.destroy();
      table.setAttribute('data-no-datatable', '');
      return;
    }
    if (notes.length) api.settings()[0].oLanguage.sEmptyTable = text(notes[0]);
    notes.forEach(function (row) { row.remove(); });
    var keptAny = Array.from(body.rows).some(function (row) { return known.has(row); });
    if (fresh.length && !keptAny) api.clear(); // the page replaced every row
    else if (gone.length) api.rows(gone).remove();
    if (rows.length) api.rows.add(rows);
    api.draw(false);
  }

  function scan(root) {
    root = root || document;
    // Tables removed with their page leave settings behind; release them.
    DataTable.settings.slice().forEach(function (settings) {
      if (settings.nTable && !settings.nTable.isConnected) {
        try { new DataTable.Api(settings).destroy(); } catch (error) { /* already gone */ }
      }
    });
    root.querySelectorAll('table').forEach(setup);
  }

  function teardown() {
    document.querySelectorAll('table[' + AUTO + ']').forEach(function (table) {
      stopWatching(table);
      if (DataTable.isDataTable(table)) $(table).DataTable().destroy();
    });
  }

  var timer = null;   // after a page (first load or in-app navigation)
  var added = null;   // after page JavaScript inserts a table
  function later() {
    window.clearTimeout(timer);
    // After the page's own ready handlers, so explicit inits run first.
    timer = window.setTimeout(function () { $(function () { scan(); }); }, 0);
  }

  function start() {
    var navigation = window.HRNavigation;
    if (navigation && navigation.ready) navigation.ready.then(later, later);
    else later();
    new MutationObserver(function (records) {
      var tables = records.some(function (record) {
        return Array.from(record.addedNodes).some(function (node) {
          return node.nodeType === 1 && (node.tagName === 'TABLE' || (!node.closest('table') && node.querySelector('table')));
        });
      });
      if (tables) { window.clearTimeout(added); added = window.setTimeout(scan, 150); }
    }).observe(document.body, { childList: true, subtree: true });
  }

  document.addEventListener('hr:navigation:complete', later);
  window.addEventListener('hr:page-dispose', teardown);
  window.HRDataTables = Object.freeze({ scan: scan, setup: setup });
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start, { once: true });
  else start();
})(window, document);
