/**
 * Status tab + toolbar dropdown role correction / poll.
 */
import AjaxRequest from '@typo3/core/ajax/ajax-request.js';
import Notification from '@typo3/backend/notification.js';
import Modal from '@typo3/backend/modal.js';
import Severity from '@typo3/backend/severity.js';
import DeferredAction from '@typo3/backend/action-button/deferred-action.js';

function qs(root, sel) {
  return root.querySelector(sel);
}

function qsa(root, sel) {
  return [...root.querySelectorAll(sel)];
}

function filterItems(items, filter, query, product) {
  const q = (query || '').toLowerCase().trim();
  return items.filter((item) => {
    // Dismissed/cleared items are omitted server-side; keep a client guard.
    if (item.dismissed) return false;
    // Match bell / unread_count: any unread item (incl. tier-3 info e.g. new_version).
    if (filter === 'unread' && item.is_read) return false;
    if (product && item.product !== product) return false;
    if (!q) return true;
    const hay = `${item.title || ''} ${item.message || ''} ${item.product_title || ''} ${item.product || ''}`.toLowerCase();
    return hay.includes(q);
  });
}

function groupItems(items) {
  const byProduct = {};
  items.forEach((item) => {
    const key = item.product || '_';
    byProduct[key] = byProduct[key] || [];
    byProduct[key].push(item);
  });
  const out = [];
  Object.keys(byProduct).forEach((key) => {
    const group = byProduct[key];
    if (group.length >= 4) {
      out.push({
        isGroup: true,
        product: key,
        product_title: group[0].product_title || key,
        summary: group.map((g) => g.title).filter(Boolean).slice(0, 4).join(' · '),
        count: group.length,
        items: group,
      });
    } else {
      group.forEach((g) => out.push(g));
    }
  });
  return out;
}

const TIER_STATES = { 1: 'danger', 2: 'warning', 3: 'info' };

function statusSelectCheckbox(root, ids, inputId) {
  const selectLabel = escapeHtml(root.dataset.labelSelect || 'Select notification');
  return `<div class="form-check mb-0 flex-shrink-0">
      <input class="form-check-input" type="checkbox" id="${escapeAttr(inputId)}" data-status-select data-status-ids="${escapeAttr(JSON.stringify(ids))}" />
      <label class="form-check-label visually-hidden" for="${escapeAttr(inputId)}">${selectLabel}</label>
    </div>`;
}

function renderStatusCard(root, row) {
  const el = document.createElement('div');
  el.className = 'card mb-0';
  el.setAttribute('role', 'listitem');
  el.setAttribute('data-status-card', '');
  const state = TIER_STATES[row.tier] || 'info';
  const iconMarkup = qs(root, '[data-status-icon-notification]')?.innerHTML?.trim() || '';
  const notificationIcon = `<span class="d-flex align-items-center justify-content-center flex-shrink-0 text-${state}" data-status-icon-tile aria-hidden="true">${iconMarkup}</span>`;

  if (row.isGroup) {
    const groupIds = (row.items || []).map((item) => String(item.id || '')).filter(Boolean);
    el.setAttribute('data-status-ids', JSON.stringify(groupIds));
    el.innerHTML = `
      <div class="card-body d-flex align-items-center gap-3">
        ${statusSelectCheckbox(root, groupIds, `ns-license-status-select-group-${row.product || 'group'}`)}
        ${notificationIcon}
        <div class="flex-grow-1">
          <h2 class="card-title mb-0">${escapeHtml(row.product_title)} (${row.count})</h2>
          <p class="card-text mb-0 text-body-secondary text-variant">${escapeHtml(row.summary)}</p>
        </div>
      </div>`;
    return el;
  }

  el.setAttribute('data-status-id', row.id || '');
  el.setAttribute('data-status-type', row.type || '');
  el.setAttribute('data-status-product', row.product || '');
  if (!row.is_read) {
    el.classList.add('is-unread');
  }
  if (row.is_snoozed) {
    el.classList.add('opacity-75');
    el.setAttribute('data-status-snoozed', '');
  }

  const productTitle = row.product_title || row.product || '';
  const productKey = row.product || '';
  const metaParts = [productKey, row.title].filter(Boolean);
  const actions = [];
  if (row.primary_action?.label) {
    actions.push(`<button type="button" class="btn btn-primary btn-sm" data-status-primary data-target="${escapeAttr(row.primary_action.target || '')}" data-params='${escapeAttr(JSON.stringify(row.primary_action.params || {}))}'>${escapeHtml(row.primary_action.label)}</button>`);
  }
  actions.push(`<button type="button" class="btn btn-default btn-sm" data-status-mark-one data-id="${escapeAttr(row.id)}" data-type="${escapeAttr(row.type || '')}" data-product="${escapeAttr(row.product || '')}">${escapeHtml(root.dataset.labelDetails || 'Details')}</button>`);

  const unreadLabel = escapeHtml(root.dataset.labelUnread || 'Unread');
  const unreadBadge = row.is_read
    ? ''
    : `<span class="badge badge-pill rounded-pill badge-warning flex-shrink-0">${unreadLabel}</span>`;
  const titleClass = row.is_read ? 'card-title mb-0' : 'card-title mb-0 fw-bold';

  el.innerHTML = `
    <div class="card-body d-flex flex-column flex-md-row align-items-md-center gap-3">
      <div class="d-flex align-items-center gap-3 flex-grow-1">
        ${statusSelectCheckbox(root, [String(row.id || '')], `ns-license-status-select-${row.id || 'item'}`)}
        ${notificationIcon}
        <div class="flex-grow-1">
          <div class="d-flex align-items-center gap-2 flex-wrap">
            <h2 class="${titleClass}">${escapeHtml(productTitle || row.title || '')}</h2>
            ${unreadBadge}
          </div>
          <div class="text-body-secondary text-variant">${escapeHtml(metaParts.join(' · '))}</div>
          <p class="card-text mb-0 text-body-secondary text-variant">${escapeHtml(row.message || '')}</p>
        </div>
      </div>
      <div class="d-flex flex-wrap align-items-center gap-2 flex-shrink-0">
        ${actions.join('')}
      </div>
    </div>`;
  return el;
}
function renderList(root, presentation) {
  const list = qs(root, '[data-status-list]');
  const loading = qs(root, '[data-status-loading]');
  const filter = root.dataset.activeFilter || 'unread';
  const query = qs(root, '[data-status-search]')?.value || '';
  const product = qs(root, '[data-status-product]')?.value || '';
  const items = presentation.items || [];

  const unreadCountEl = qs(root, '[data-status-count-unread]');
  if (unreadCountEl) {
    unreadCountEl.textContent = String(presentation.unread_count || 0);
  }
  const allCountEl = qs(root, '[data-status-count-all]');
  if (allCountEl) {
    allCountEl.textContent = String(items.length);
  }

  // Keep search always visible. Product filter + bulk actions only when products exist.
  const productSelect = qs(root, '[data-status-product]');
  const productCol = qs(root, '[data-status-product-col]');
  const searchCol = qs(root, '[data-status-search-col]');
  if (productSelect && productSelect.options.length <= 1) {
    const keys = [...new Set(items.map((i) => i.product).filter(Boolean))];
    keys.sort().forEach((key) => {
      const opt = document.createElement('option');
      opt.value = key;
      opt.textContent = items.find((i) => i.product === key)?.product_title || key;
      productSelect.appendChild(opt);
    });
  }
  const hasProductOptions = productSelect && productSelect.options.length > 1;
  if (productCol) {
    productCol.classList.toggle('d-none', !hasProductOptions);
  }
  if (searchCol) {
    searchCol.classList.toggle('col-9', hasProductOptions);
    searchCol.classList.toggle('col-xl-10', hasProductOptions);
    searchCol.classList.toggle('col-12', !hasProductOptions);
  }
  const bulkActions = qs(root, '[data-status-bulk-actions]');
  if (bulkActions) {
    bulkActions.classList.remove('d-none');
  }
  const markAll = qs(root, '[data-status-mark-all]');
  if (markAll) {
    markAll.classList.toggle('d-none', !hasProductOptions);
  }

  const staleBanner = qs(root, '[data-status-stale-banner]');
  if (staleBanner) {
    if (presentation.stale) {
      staleBanner.textContent = root.dataset.labelStale || '';
      staleBanner.classList.remove('d-none');
    } else {
      staleBanner.classList.add('d-none');
    }
  }
  const composerBanner = qs(root, '[data-status-composer-banner]');
  if (composerBanner) {
    if (presentation.composer_update_suppressed) {
      composerBanner.textContent = root.dataset.labelComposer || '';
      composerBanner.classList.remove('d-none');
    } else {
      composerBanner.classList.add('d-none');
    }
  }

  loading?.classList.add('d-none');
  const filtered = filterItems(items, filter, query, product);
  const rows = groupItems(filtered);
  list.innerHTML = '';

  if (!rows.length) {
    const empty = document.createElement('div');
    empty.className = 'card mb-0';
    empty.setAttribute('role', 'status');
    empty.innerHTML = `
      <div class="card-body text-center py-4">
        <div class="fw-bold mb-1">${escapeHtml(root.dataset.labelEmptyTitle || 'Nothing needs your attention')}</div>
        <div class="text-body-secondary text-variant">${escapeHtml(root.dataset.labelEmptyBody || 'No status items match this filter.')}</div>
      </div>`;
    list.appendChild(empty);
    syncStatusSelection(root);
    return;
  }

  rows.forEach((row) => {
    list.appendChild(renderStatusCard(root, row));
  });
  syncStatusSelection(root);
}

function selectedStatusIds(root) {
  const ids = [];
  qsa(root, '[data-status-select]:checked').forEach((input) => {
    let parsed = [];
    try {
      parsed = JSON.parse(input.getAttribute('data-status-ids') || '[]');
    } catch (e) {
      parsed = [];
    }
    parsed.forEach((id) => {
      const value = String(id || '').trim();
      if (value && !ids.includes(value)) {
        ids.push(value);
      }
    });
  });
  return ids;
}

function syncStatusSelection(root) {
  const bar = qs(root, '[data-status-selection]');
  const boxes = qsa(root, '[data-status-select]');
  const selectAll = qs(root, '[data-status-select-all]');
  const deleteBtn = qs(root, '[data-status-delete-selected]');
  const checkedCount = boxes.filter((box) => box.checked).length;
  if (bar) {
    bar.classList.toggle('d-none', checkedCount === 0);
  }
  if (selectAll) {
    selectAll.checked = boxes.length > 0 && checkedCount === boxes.length;
    selectAll.indeterminate = checkedCount > 0 && checkedCount < boxes.length;
  }
  if (deleteBtn) {
    deleteBtn.disabled = checkedCount === 0;
  }
}
function escapeHtml(value) {
  return String(value ?? '')
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;');
}

function escapeAttr(value) {
  return escapeHtml(value).replace(/'/g, '&#39;');
}

function statusAjaxUrl(name) {
  return TYPO3?.settings?.ajaxUrls?.[name] || '';
}

async function loadStatus(root) {
  const url = statusAjaxUrl('status_list');
  if (!url) {
    // Backend settings can lag module boot on v14 — retry once shortly.
    if (!root._statusListUrlRetried) {
      root._statusListUrlRetried = true;
      window.setTimeout(() => {
        loadStatus(root);
      }, 150);
    }
    return;
  }
  qs(root, '[data-status-loading]')?.classList.remove('d-none');
  try {
    const response = await new AjaxRequest(url).get({ cache: 'no-cache' });
    const data = await response.resolve();
    if (!data?.success) {
      qs(root, '[data-status-loading]')?.classList.add('d-none');
      Notification.error('Status', data?.message || 'Could not load status notifications.');
      return;
    }
    root._statusPresentation = data;
    renderList(root, data);
  } catch (e) {
    qs(root, '[data-status-loading]')?.classList.add('d-none');
    Notification.error('Status', e.message || 'Could not load status notifications.');
  }
}

async function postAction(url, body) {
  if (!url) {
    throw new Error('Status ajax URL missing');
  }
  const response = await new AjaxRequest(url).post(body, {
    headers: { 'Content-Type': 'application/json' },
  });
  const data = await response.resolve();
  if (data && data.success === false) {
    throw new Error(data.message || 'Request failed');
  }
  return data;
}

const DETAILS_ALL_LICENSES_TYPES = new Set([
  'licence_lapsed',
  'licence_expiring',
  'domain_limit',
]);

function runPrimaryAction(primaryBtn) {
  if (!primaryBtn) {
    return false;
  }
  const target = primaryBtn.getAttribute('data-target');
  let params = {};
  try {
    params = JSON.parse(primaryBtn.getAttribute('data-params') || '{}');
  } catch (e) {
    params = {};
  }
  if (target === 'external' && params.url) {
    window.open(params.url, '_blank', 'noopener');
    return true;
  }
  const myTab = document.getElementById('my-extensions-tab');
  if (target === 'update' || target === 'domains' || target === 'get_license' || target === 'checkout') {
    myTab?.click();
    if (params.extension_key) {
      // Defer so My Extensions pane is active before deep-link handlers run.
      queueMicrotask(() => {
        document.dispatchEvent(new CustomEvent('ns-license-status-action', {
          detail: { target, params },
        }));
      });
    }
    return true;
  }
  return false;
}

/**
 * Details navigation differs from primary CTAs for selected signal types.
 * @param {string} type
 * @param {string} productKey
 * @param {HTMLElement|null} primaryBtn
 * @returns {boolean}
 */
function runDetailsAction(type, productKey, primaryBtn) {
  if (DETAILS_ALL_LICENSES_TYPES.has(type)) {
    const allLicensesTab = document.getElementById('all-licenses-tab');
    if (allLicensesTab) {
      allLicensesTab.click();
      return true;
    }
    Notification.warning('Status', 'Open the All Licenses tab to review this licence.');
    return false;
  }

  if (type === 'new_version') {
    const key = String(productKey || '').trim();
    if (!key) {
      return runPrimaryAction(primaryBtn);
    }
    document.dispatchEvent(new CustomEvent('ns-license-status-action', {
      detail: {
        target: 'product_detail',
        params: { extension_key: key },
      },
    }));
    return true;
  }

  return runPrimaryAction(primaryBtn);
}

function escapeCssIdent(value) {
  if (window.CSS?.escape) {
    return CSS.escape(value);
  }
  return String(value).replace(/[^a-zA-Z0-9_-]/g, '\\$&');
}

/**
 * Deep-link Status primary actions into existing Shop UI (domains modal, update, Get License).
 */
function handleStatusDeepLink(event) {
  const detail = event.detail || {};
  const target = detail.target;
  const key = String(detail.params?.extension_key || '').trim();
  if (!key) {
    return;
  }
  const keySel = escapeCssIdent(key);

  if (target === 'domains') {
    const btn = document.querySelector(`.t3js-domains-modal-trigger[data-ext-key="${keySel}"]`);
    if (btn) {
      btn.click();
    } else {
      Notification.warning('Status', 'Open My Extensions and use Manage domains for this product.');
    }
    return;
  }

  if (target === 'update') {
    const domainsBtn = document.querySelector(`.t3js-domains-modal-trigger[data-ext-key="${keySel}"]`);
    const scope = domainsBtn?.closest('.card, .custom-card, [data-extension-key]') || document;
    const updateLink = scope.querySelector?.('a.license-activation-latest, .license-activation-latest');
    if (updateLink) {
      updateLink.click();
    } else {
      Notification.info('Status', 'Use Composer or My Extensions to update this product.');
    }
    return;
  }

  // get_license / checkout are handled in get-license.js (openGetLicenseModal).
}

function bindStatusTab(root) {
  if (!root || root.dataset.bound === '1') {
    return;
  }
  root.dataset.bound = '1';
  root.dataset.activeFilter = 'unread';

  qsa(root, '[data-status-filter]').forEach((btn) => {
    btn.addEventListener('click', () => {
      qsa(root, '[data-status-filter]').forEach((b) => {
        b.classList.remove('is-active');
        b.setAttribute('aria-pressed', 'false');
      });
      btn.classList.add('is-active');
      btn.setAttribute('aria-pressed', 'true');
      root.dataset.activeFilter = btn.getAttribute('data-status-filter') || 'all';
      if (root._statusPresentation) renderList(root, root._statusPresentation);
    });
  });

  qs(root, '[data-status-search]')?.addEventListener('input', () => {
    if (root._statusPresentation) renderList(root, root._statusPresentation);
  });
  qs(root, '[data-status-product]')?.addEventListener('change', () => {
    if (root._statusPresentation) renderList(root, root._statusPresentation);
  });

  qs(root, '[data-status-select-all]')?.addEventListener('change', (event) => {
    const checked = event.target.checked;
    qsa(root, '[data-status-select]').forEach((box) => {
      box.checked = checked;
    });
    syncStatusSelection(root);
  });

  qs(root, '[data-status-list]')?.addEventListener('change', (event) => {
    if (event.target.matches('[data-status-select]')) {
      syncStatusSelection(root);
    }
  });

  qs(root, '[data-status-delete-selected]')?.addEventListener('click', () => {
    const ids = selectedStatusIds(root);
    if (!ids.length) {
      return;
    }
    const title = root.dataset.labelDeleteSelected || 'Delete';
    const content = root.dataset.labelDeleteSelectedConfirm
      || 'Delete the selected notifications?';
    Modal.confirm(title, content, Severity.warning, [
      {
        text: TYPO3.lang?.['button.cancel'] || TYPO3.lang?.cancel || 'Cancel',
        trigger() {
          Modal.dismiss();
        },
      },
      {
        text: root.dataset.labelDelete || 'Delete',
        btnClass: 'btn-warning',
        active: true,
        action: new DeferredAction(async () => {
          try {
            await postAction(statusAjaxUrl('status_dismiss_many'), { ids });
            await loadStatus(root);
          } catch (e) {
            Notification.error(title, e.message || 'Could not delete.');
          }
        }),
      },
    ]);
  });

  qs(root, '[data-status-mark-all]')?.addEventListener('click', async () => {
    try {
      await postAction(statusAjaxUrl('status_mark_all_read'), {});
      await loadStatus(root);
    } catch (e) {
      Notification.error('Status', e.message || 'Could not mark all as read.');
    }
  });

  root.addEventListener('click', async (event) => {
    const mark = event.target.closest('[data-status-mark-one]');
    if (mark) {
      event.preventDefault();
      const card = mark.closest('[data-status-card]');
      const primary = card?.querySelector('[data-status-primary]');
      const type = mark.getAttribute('data-type') || '';
      const product = mark.getAttribute('data-product') || '';
      try {
        await postAction(statusAjaxUrl('status_mark_read'), { id: mark.getAttribute('data-id') });
        await loadStatus(root);
        // Details = mark read, then type-specific navigation (or primary fallback).
        runDetailsAction(type, product, primary);
      } catch (e) {
        Notification.error('Status', e.message || 'Could not open details.');
      }
      return;
    }
    const primary = event.target.closest('[data-status-primary]');
    if (primary) {
      event.preventDefault();
      runPrimaryAction(primary);
      return;
    }
    // The whole card acts like Details, except its own buttons.
    const card = event.target.closest('[data-status-card][data-status-id]');
    if (card && !event.target.closest('button, a, input, label')) {
      card.querySelector('[data-status-mark-one]')?.click();
    }
  });
}

/**
 * Bind once, always reload when the Status tab is shown (v14 Open Status / manual tab).
 */
function showStatusTab(root) {
  if (!root) {
    return;
  }
  bindStatusTab(root);
  loadStatus(root);
}

function boot() {
  document.addEventListener('ns-license-status-action', handleStatusDeepLink);

  const statusPane = document.getElementById('status-pane');
  const root = statusPane?.querySelector('[data-status-root]');
  const statusTab = document.getElementById('status-tab');
  if (statusTab && root) {
    // filter.js activates the pane manually (preventDefault); listen for that + Bootstrap.
    const show = () => showStatusTab(root);
    statusTab.addEventListener('shown.bs.tab', show);
    document.addEventListener('ns-license-status-tab-shown', show);
    if (statusTab.classList.contains('active') || statusTab.classList.contains('is-active')) {
      show();
    }
    // Deep-link fallback: prefer server data-status-open (v14-safe); location.search as backup.
    const openFromServer = document.querySelector('.ns-license-module-shell[data-status-open="1"]');
    const openFromQuery = new URLSearchParams(window.location.search).get('statusTab') === '1';
    if (openFromServer || openFromQuery) {
      // filter.js owns activation when it runs; if pane already active, just bind+load.
      if (document.getElementById('status-pane')?.classList.contains('show')) {
        show();
      } else {
        statusTab.click();
      }
    }
  }
}

if (document.readyState === 'loading') {
  document.addEventListener('DOMContentLoaded', boot);
} else {
  boot();
}
