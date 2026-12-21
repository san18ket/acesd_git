/**
 * ACESD Admin Panel Vite Entry Script
 * - Bootstrap alert dismissal
 * - Universal Responsive Table-to-Cards Engine (< 992px, Tours & Travels reference pattern)
 * - Form double-submit loading guard & mobile UX enhancements
 * - Global Toast Notifications
 * - Notification Center Dropdown
 */

import './listing-engine.js';
import './shared-forms.js';
import './toast.js';
import '../css/toast.css';
import './notification-center.js';
import '../css/notification-center.css';

const BREAKPOINT_LG = 992;
const tableKeys = new WeakMap();
let nextTableKey = 1;

function getTableKey(table) {
  let key = tableKeys.get(table);
  if (!key) {
    key = table.id || `acesd-table-${nextTableKey++}`;
    tableKeys.set(table, key);
  }
  return key;
}

function getHeaderLabel(th, index) {
  if (!th) return `Column ${index + 1}`;
  const explicit = th.getAttribute('data-label') || th.getAttribute('data-column');
  if (explicit) return explicit.trim();
  const clone = th.cloneNode(true);
  clone.querySelectorAll('.sr-only, .hidden, .d-none, script, style').forEach((el) => el.remove());
  const text = (clone.textContent || '').replace(/\s+/g, ' ').trim();
  return text || `Field ${index + 1}`;
}

function inferIconClass(th, label) {
  const iconEl = th?.querySelector('i');
  if (iconEl && iconEl.className) return iconEl.className;
  const l = (label || '').toLowerCase();
  if (l.includes('course') || l.includes('lesson') || l.includes('module') || l.includes('syllabus')) return 'fas fa-book-open';
  if (l.includes('student') || l.includes('account') || l.includes('admin') || l.includes('contact')) return 'fas fa-user-graduate';
  if (l.includes('email')) return 'fas fa-envelope';
  if (l.includes('phone') || l.includes('mobile')) return 'fas fa-phone';
  if (l.includes('code') || l.includes('ref') || l.includes('id') || l.includes('slug')) return 'fas fa-hashtag';
  if (l.includes('amount') || l.includes('total') || l.includes('price') || l.includes('fee') || l.includes('mode')) return 'fas fa-indian-rupee-sign';
  if (l.includes('date') || l.includes('time') || l.includes('login') || l.includes('created') || l.includes('fulfilled') || l.includes('verified')) return 'fas fa-calendar-alt';
  if (l.includes('status') || l.includes('state') || l.includes('consent')) return 'fas fa-circle-check';
  if (l.includes('city') || l.includes('location') || l.includes('centre') || l.includes('address')) return 'fas fa-location-dot';
  if (l.includes('order')) return 'fas fa-sort-numeric-down';
  if (l.includes('progress')) return 'fas fa-tasks';
  if (l.includes('cert')) return 'fas fa-certificate';
  return 'fas fa-circle-info';
}

function analyzeColumns(table) {
  const thead = table.querySelector('thead');
  const headerRow = thead ? thead.querySelector('tr') : table.querySelector('tr');
  if (!headerRow) return [];

  const ths = Array.from(headerRow.querySelectorAll('th, td'));
  const totalCols = ths.length;
  const firstDataRow = table.querySelector('tbody tr');

  return ths.map((th, index) => {
    const rawText = (th.textContent || '').trim().toLowerCase();
    const label = getHeaderLabel(th, index);
    const icon = inferIconClass(th, label);
    const firstCell = firstDataRow?.children[index];
    const hasControls = !!(firstCell && firstCell.querySelector('a, button, form, select, input'));

    const isIndex = index === 0 && (rawText === '#' || rawText === 'sr' || rawText === 'no.' || rawText === 'sr.');
    const isAction =
      rawText.includes('action') ||
      rawText.includes('control') ||
      rawText.includes('manage') ||
      rawText.includes('override') ||
      (index === totalCols - 1 && (rawText === 'details' || rawText === '' || hasControls));
    const isStatus = rawText === 'status' || rawText === 'access status' || rawText.includes('current state');
    const isPrimary =
      !isIndex &&
      !isAction &&
      !isStatus &&
      (rawText.includes('title') ||
        rawText.includes('name') ||
        rawText.includes('category') ||
        rawText.includes('email') ||
        rawText.includes('order ref') ||
        rawText.includes('transaction ref') ||
        rawText.includes('student') ||
        rawText.includes('account') ||
        rawText.includes('lesson') ||
        index === (isIndex ? 1 : 0));

    return { index, label, icon, isIndex, isAction, isStatus, isPrimary };
  });
}

function shouldSkipTable(table) {
  if (!table || !table.querySelector('tbody')) return true;
  if (table.parentElement && table.parentElement.closest('table')) return true;
  if (
    table.closest('.no-card-convert, .print-view, #printContainer, .modal, .bookings-page-view') ||
    table.classList.contains('no-card-convert') ||
    table.classList.contains('modern-table') ||
    table.classList.contains('stu-table') ||
    table.classList.contains('inq-table') ||
    table.classList.contains('cert-table') ||
    table.classList.contains('gallery-table') ||
    table.getAttribute('data-responsive') === 'none'
  ) {
    return true;
  }
  return false;
}

function removeCardsForTable(table) {
  const key = tableKeys.get(table);
  const container = table.closest('.table-responsive, .overflow-x-auto') || table.parentElement;
  if (container) {
    container.classList.remove('has-mobile-cards');
    const parent = container.parentElement;
    if (parent && key) {
      Array.from(parent.querySelectorAll('.acesd-cards-grid')).forEach((grid) => {
        if (grid.getAttribute('data-for-table') === key) grid.remove();
      });
    }
  }
  table.removeAttribute('data-cards-generated');
}

function cloneCellSafe(cell, origContainer) {
  const cloneWrap = document.createElement('div');
  cloneWrap.innerHTML = cell.innerHTML;
  // Strip IDs from cloned nodes so duplicate IDs never pollute the DOM
  cloneWrap.querySelectorAll('[id]').forEach((el) => el.removeAttribute('id'));

  // Wire checkboxes inside cloned toggle-switch directly to original checkbox
  const origCheckboxes = Array.from(cell.querySelectorAll('input[type="checkbox"]'));
  const cloneCheckboxes = Array.from(cloneWrap.querySelectorAll('input[type="checkbox"]'));
  cloneCheckboxes.forEach((cb, i) => {
    const origCb = origCheckboxes[i];
    if (!origCb) return;
    cb.checked = origCb.checked;
    cb.removeAttribute('onchange');
    cb.addEventListener('change', () => {
      origCb.checked = cb.checked;
      origCb.dispatchEvent(new Event('change', { bubbles: true }));
    });
  });

  // Wire forms & submits back to original hidden table forms so confirm() dialogs, selects, and CSRF tokens execute identically
  const origForms = Array.from(cell.querySelectorAll('form'));
  const cloneForms = Array.from(cloneWrap.querySelectorAll('form'));
  cloneForms.forEach((cForm, i) => {
    const oForm = origForms[i];
    if (!oForm) return;
    cForm.removeAttribute('onsubmit');
    cForm.addEventListener('submit', (e) => {
      e.preventDefault();
      // Sync matching selects/inputs (e.g., progress override state)
      cForm.querySelectorAll('select, input, textarea').forEach((cInput) => {
        if (!cInput.name || cInput.type === 'hidden') return;
        const oInput = oForm.querySelector(`[name="${CSS.escape(cInput.name)}"]`);
        if (oInput) oInput.value = cInput.value;
      });
      if (typeof oForm.requestSubmit === 'function') {
        oForm.requestSubmit();
      } else {
        const submitBtn = oForm.querySelector('button[type="submit"], input[type="submit"]');
        if (submitBtn) submitBtn.click();
        else oForm.submit();
      }
    });
  });

  return cloneWrap;
}

function buildDetailItem(label, iconClass, cell) {
  const item = document.createElement('div');
  item.className = 'detail-item';

  const keySpan = document.createElement('span');
  keySpan.className = 'detail-item-key';
  const ico = document.createElement('i');
  ico.className = iconClass;
  ico.setAttribute('aria-hidden', 'true');
  const textSpan = document.createElement('span');
  textSpan.textContent = label;
  keySpan.appendChild(ico);
  keySpan.appendChild(textSpan);

  const valSpan = document.createElement('div');
  valSpan.className = 'detail-item-val';
  const safeContent = cloneCellSafe(cell, cell);
  while (safeContent.firstChild) {
    valSpan.appendChild(safeContent.firstChild);
  }

  item.appendChild(keySpan);
  item.appendChild(valSpan);
  return item;
}

function convertTableToCards(table) {
  if (shouldSkipTable(table)) return;
  if (window.innerWidth >= BREAKPOINT_LG) {
    removeCardsForTable(table);
    return;
  }

  const tbody = table.querySelector('tbody');
  const container = table.closest('.table-responsive, .overflow-x-auto') || table.parentElement;
  if (!tbody || !container || !container.parentElement) return;

  const key = getTableKey(table);
  let cardsGrid = Array.from(container.parentElement.querySelectorAll('.acesd-cards-grid')).find(
    (g) => g.getAttribute('data-for-table') === key
  );
  if (!cardsGrid) {
    cardsGrid = document.createElement('div');
    cardsGrid.className = 'acesd-cards-grid cards-grid';
    cardsGrid.setAttribute('data-for-table', key);
    container.parentElement.insertBefore(cardsGrid, container.nextSibling);
  }

  container.classList.add('has-mobile-cards');

  const columns = analyzeColumns(table);
  const rows = Array.from(tbody.querySelectorAll('tr'));

  if (rows.length === 0 || (rows.length === 1 && rows[0].querySelector('td[colspan]'))) {
    const emptyTd = rows[0]?.querySelector('td[colspan]');
    const emptyMsg = emptyTd ? emptyTd.textContent.replace(/\s+/g, ' ').trim() : 'No records found.';
    const emptyCard = document.createElement('div');
    emptyCard.className = 'modern-card no-data-message text-center py-8';
    const ico = document.createElement('i');
    ico.className = 'fas fa-folder-open text-2xl text-slate-400 mb-2 block';
    const p = document.createElement('p');
    p.className = 'text-sm font-semibold text-slate-600 mb-0';
    p.textContent = emptyMsg;
    emptyCard.appendChild(ico);
    emptyCard.appendChild(p);
    cardsGrid.replaceChildren(emptyCard);
    table.setAttribute('data-cards-generated', 'true');
    return;
  }

  const primaryCol = columns.find((c) => c.isPrimary) || columns.find((c) => !c.isIndex && !c.isAction) || columns[0];
  const statusCol = columns.find((c) => c.isStatus);
  const actionCol = columns.find((c) => c.isAction);

  const fragment = document.createDocumentFragment();

  rows.forEach((row, rowIndex) => {
    const cells = Array.from(row.querySelectorAll('td'));
    if (!cells.length || row.querySelector('td[colspan]')) return;

    const card = document.createElement('article');
    card.className = 'modern-card';
    card.setAttribute('data-row-index', String(rowIndex));

    // Card header: Primary Title (left) + Status (right)
    const header = document.createElement('div');
    header.className = 'card-header';

    const titleWrap = document.createElement('div');
    titleWrap.className = 'card-title-wrap min-w-0 flex-1';
    const titleEl = document.createElement('div');
    titleEl.className = 'card-title';
    const pCell = primaryCol ? cells[primaryCol.index] : cells[0];
    if (pCell) {
      const safePrimary = cloneCellSafe(pCell, pCell);
      while (safePrimary.firstChild) {
        titleEl.appendChild(safePrimary.firstChild);
      }
    }
    titleWrap.appendChild(titleEl);
    header.appendChild(titleWrap);

    if (statusCol && cells[statusCol.index]) {
      const statusWrap = document.createElement('div');
      statusWrap.className = 'card-header-status shrink-0';
      const safeStatus = cloneCellSafe(cells[statusCol.index], cells[statusCol.index]);
      while (safeStatus.firstChild) {
        statusWrap.appendChild(safeStatus.firstChild);
      }
      header.appendChild(statusWrap);
    }
    card.appendChild(header);

    // Card details
    const detailColumns = columns.filter((col) => {
      if (col.isIndex) return false;
      if (primaryCol && col.index === primaryCol.index) return false;
      if (statusCol && col.index === statusCol.index) return false;
      if (actionCol && col.index === actionCol.index) return false;
      const cell = cells[col.index];
      if (!cell) return false;
      return cell.textContent.trim() !== '' || Boolean(cell.querySelector('img, i, span, a, button, input, select'));
    });

    if (detailColumns.length > 0) {
      const details = document.createElement('div');
      details.className = 'card-details';

      const visibleCols = detailColumns.slice(0, 4);
      const hiddenCols = detailColumns.slice(4);

      visibleCols.forEach((col) => {
        details.appendChild(buildDetailItem(col.label, col.icon, cells[col.index]));
      });

      if (hiddenCols.length > 0) {
        const moreDetails = document.createElement('details');
        moreDetails.className = 'modern-card-more';
        const summary = document.createElement('summary');
        summary.innerHTML = `<span>More details (${hiddenCols.length})</span><i class="fas fa-chevron-down" aria-hidden="true"></i>`;
        moreDetails.appendChild(summary);
        const extraBody = document.createElement('div');
        extraBody.className = 'modern-card-more-body';
        hiddenCols.forEach((col) => {
          extraBody.appendChild(buildDetailItem(col.label, col.icon, cells[col.index]));
        });
        moreDetails.appendChild(extraBody);
        details.appendChild(moreDetails);
      }

      card.appendChild(details);
    }

    // Card Actions
    if (actionCol && cells[actionCol.index]) {
      const aCell = cells[actionCol.index];
      if (aCell.textContent.trim() !== '' || aCell.querySelector('a, button, form, select')) {
        const actionsBar = document.createElement('div');
        actionsBar.className = 'card-actions';
        const actionWrap = document.createElement('div');
        actionWrap.className = 'card-action-wrapper';
        const safeActions = cloneCellSafe(aCell, aCell);
        while (safeActions.firstChild) {
          actionWrap.appendChild(safeActions.firstChild);
        }
        actionsBar.appendChild(actionWrap);
        card.appendChild(actionsBar);
      }
    }

    fragment.appendChild(card);
  });

  cardsGrid.replaceChildren(fragment);
  table.setAttribute('data-cards-generated', 'true');
}

function initAllResponsiveTables() {
  document.querySelectorAll('.table-responsive > table, .overflow-x-auto > table').forEach((table) => {
    convertTableToCards(table);
  });
}

document.addEventListener('DOMContentLoaded', () => {
  // Replace Bootstrap data-bs-dismiss="alert" behavior cleanly
  document.querySelectorAll('[data-bs-dismiss="alert"], [data-alert-dismiss]').forEach((btn) => {
    btn.addEventListener('click', () => {
      const alertBox = btn.closest('.alert, [role="alert"]');
      if (alertBox) {
        alertBox.remove();
      }
    });
  });

  // Delegated modal controller compatible with Bootstrap data-bs-* attributes & show.bs.modal
  let lastModalTrigger = null;

  function openModal(modal, triggerEl) {
    if (!modal) return;
    const ev = new CustomEvent('show.bs.modal', {
      bubbles: true,
      cancelable: true,
      detail: { relatedTarget: triggerEl || null }
    });
    modal.dispatchEvent(ev);
    if (ev.defaultPrevented) return;
    lastModalTrigger = triggerEl || document.activeElement;
    modal.classList.add('show');
    modal.setAttribute('aria-hidden', 'false');
    modal.setAttribute('aria-modal', 'true');
    document.body.style.overflow = 'hidden';
    const focusTarget = modal.querySelector('[autofocus], button, [href], input:not([type="hidden"]), select, textarea');
    if (focusTarget && typeof focusTarget.focus === 'function') {
      setTimeout(() => focusTarget.focus({ preventScroll: true }), 40);
    }
  }

  function closeModal(modal) {
    if (!modal) return;
    modal.classList.remove('show');
    modal.setAttribute('aria-hidden', 'true');
    if (!document.querySelector('.modal.show')) {
      document.body.style.overflow = '';
    }
    if (lastModalTrigger && typeof lastModalTrigger.focus === 'function') {
      lastModalTrigger.focus({ preventScroll: true });
      lastModalTrigger = null;
    }
  }

  document.addEventListener('click', (e) => {
    const toggleBtn = e.target.closest('[data-bs-toggle="modal"]');
    if (toggleBtn) {
      const sel = toggleBtn.getAttribute('data-bs-target') || toggleBtn.getAttribute('href');
      if (sel && sel.startsWith('#')) {
        const modal = document.querySelector(sel);
        if (modal) {
          e.preventDefault();
          openModal(modal, toggleBtn);
          return;
        }
      }
    }

    const dismissBtn = e.target.closest('[data-bs-dismiss="modal"]');
    if (dismissBtn) {
      e.preventDefault();
      closeModal(dismissBtn.closest('.modal'));
      return;
    }

    if (e.target.classList && e.target.classList.contains('modal') && e.target.classList.contains('show')) {
      closeModal(e.target);
    }
  });

  document.addEventListener('keydown', (e) => {
    if (e.key === 'Escape') {
      const openModals = document.querySelectorAll('.modal.show');
      if (openModals.length) {
        closeModal(openModals[openModals.length - 1]);
      }
    }
  });

  initAllResponsiveTables();

  let resizeTimer = 0;
  window.addEventListener('resize', () => {
    clearTimeout(resizeTimer);
    resizeTimer = setTimeout(initAllResponsiveTables, 160);
  });

  // Guard POST forms against accidental double taps on mobile while keeping confirm() dialogs working
  document.querySelectorAll('form[method="POST"], form[method="post"]').forEach((form) => {
    if (form.dataset.noLoadingGuard === '1' || form.classList.contains('no-loading-guard')) return;
    form.addEventListener('submit', (e) => {
      if (e.defaultPrevented || form.dataset.submitting === '1') return;
      const btn = form.querySelector('button[type="submit"]:not(.btn-del)');
      if (btn && !btn.disabled) {
        form.dataset.submitting = '1';
        setTimeout(() => {
          btn.disabled = true;
          btn.classList.add('is-submitting');
        }, 10);
      }
    });
  });
});

window.refreshAcesdMobileCards = initAllResponsiveTables;
