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
    if (filter === 'needs' && !item.needs_action) return false;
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

function renderList(root, presentation) {
  const list = qs(root, '[data-status-list]');
  const loading = qs(root, '[data-status-loading]');
  const filter = root.dataset.activeFilter || 'needs';
  const query = qs(root, '[data-status-search]')?.value || '';
  const product = qs(root, '[data-status-product]')?.value || '';
  const items = presentation.items || [];

  qs(root, '[data-status-count-needs]').textContent = String(presentation.needs_action_count || 0);
  qs(root, '[data-status-count-unread]').textContent = String(presentation.unread_count || 0);
  qs(root, '[data-status-count-all]').textContent = String(items.length);

  // Search row: hide when feed empty. Bulk buttons: only when product filter has options.
  const toolbarActions = qs(root, '[data-status-toolbar-actions]');
  if (toolbarActions) {
    toolbarActions.classList.toggle('d-none', items.length === 0);
  }

  const productSelect = qs(root, '[data-status-product]');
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
  if (productSelect) {
    productSelect.classList.toggle('d-none', !hasProductOptions);
  }
  const bulkActions = qs(root, '[data-status-bulk-actions]');
  if (bulkActions) {
    // No product choices in the All-products dropdown → hide Mark all / Delete older.
    bulkActions.classList.toggle('d-none', !hasProductOptions);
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
    return;
  }

  rows.forEach((row) => {
    const el = document.createElement('article');
    el.className = 'ns-license-status-card border rounded mb-2 p-3';
    el.setAttribute('role', 'listitem');
    if (row.isGroup) {
      el.innerHTML = `<div class="fw-semibold">${escapeHtml(row.product_title)} (${row.count})</div>
        <div class="small text-body-secondary">${escapeHtml(row.summary)}</div>`;
      list.appendChild(el);
      return;
    }
    if (!row.is_read) el.classList.add('is-unread');
    const actions = [];
    if (row.primary_action?.label) {
      actions.push(`<button type="button" class="btn btn-primary btn-sm" data-status-primary data-target="${escapeAttr(row.primary_action.target || '')}" data-params='${escapeAttr(JSON.stringify(row.primary_action.params || {}))}'>${escapeHtml(row.primary_action.label)}</button>`);
    }
    actions.push(`<button type="button" class="btn btn-default btn-sm" data-status-mark-one data-id="${escapeAttr(row.id)}" data-type="${escapeAttr(row.type || '')}" data-product="${escapeAttr(row.product || '')}">${escapeHtml(root.dataset.labelDetails || 'Details')}</button>`);
    if (row.dismissible) {
      actions.push(`<button type="button" class="btn btn-default btn-sm" data-status-dismiss data-id="${escapeAttr(row.id)}">${escapeHtml(root.dataset.labelDismiss || 'Dismiss')}</button>`);
    }
    const productLabel = escapeHtml(row.product_title || row.product || '');
    el.innerHTML = `
      ${productLabel ? `<div class="small text-muted mb-1">${productLabel}</div>` : ''}
      <h3 class="h6 mt-0 mb-1">${escapeHtml(row.title || '')}</h3>
      <p class="mb-2 small">${escapeHtml(row.message || '')}</p>
      <div class="d-flex flex-wrap gap-2">${actions.join('')}</div>`;
    list.appendChild(el);
  });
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
  if (!url) return;
  qs(root, '[data-status-loading]')?.classList.remove('d-none');
  try {
    const response = await new AjaxRequest(url).get({ cache: 'no-cache' });
    const data = await response.resolve();
    if (!data?.success) return;
    root._statusPresentation = data;
    renderList(root, data);
  } catch (e) {
    qs(root, '[data-status-loading]')?.classList.add('d-none');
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
  if (!root || root.dataset.bound === '1') return;
  root.dataset.bound = '1';
  root.dataset.activeFilter = 'needs';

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

  qs(root, '[data-status-mark-all]')?.addEventListener('click', async () => {
    try {
      await postAction(statusAjaxUrl('status_mark_all_read'), {});
      await loadStatus(root);
    } catch (e) {
      Notification.error('Status', e.message || 'Could not mark all as read.');
    }
  });

  qs(root, '[data-status-clear-older]')?.addEventListener('click', () => {
    const title = root.dataset.labelClearOlder || 'Delete older';
    const content = root.dataset.labelClearOlderConfirm
      || 'Delete all notifications from before today? Items first seen today are kept.';
    const confirmText = root.dataset.labelClearOlderConfirmBtn || 'Delete';

    Modal.confirm(title, content, Severity.warning, [
      {
        text: TYPO3.lang?.['button.cancel'] || TYPO3.lang?.cancel || 'Cancel',
        trigger() {
          Modal.dismiss();
        },
      },
      {
        text: confirmText,
        btnClass: 'btn-warning',
        active: true,
        action: new DeferredAction(async () => {
          try {
            const data = await postAction(statusAjaxUrl('status_clear_older'), {});
            await loadStatus(root);
            const template = root.dataset.labelClearOlderDone
              || 'Deleted %d older notification(s). Kept %d from today.';
            const message = template
              .replace('%d', String(data?.cleared ?? 0))
              .replace('%d', String(data?.kept_today ?? 0));
            Notification.success(title, message);
          } catch (e) {
            Notification.error(title, e.message || 'Could not delete older notifications.');
          }
        }),
      },
    ]);
  });

  root.addEventListener('click', async (event) => {
    const mark = event.target.closest('[data-status-mark-one]');
    if (mark) {
      event.preventDefault();
      const card = mark.closest('.ns-license-status-card');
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
    const dismiss = event.target.closest('[data-status-dismiss]');
    if (dismiss) {
      event.preventDefault();
      try {
        await postAction(statusAjaxUrl('status_dismiss'), { id: dismiss.getAttribute('data-id') });
        await loadStatus(root);
      } catch (e) {
        Notification.error('Status', e.message || 'Could not dismiss.');
      }
      return;
    }
    const primary = event.target.closest('[data-status-primary]');
    if (primary) {
      event.preventDefault();
      runPrimaryAction(primary);
    }
  });

  loadStatus(root);
}

function boot() {
  document.addEventListener('ns-license-status-action', handleStatusDeepLink);

  const statusPane = document.getElementById('status-pane');
  const root = statusPane?.querySelector('[data-status-root]');
  const statusTab = document.getElementById('status-tab');
  if (statusTab && root) {
    // filter.js activates the pane manually (preventDefault); listen for that + Bootstrap.
    const show = () => bindStatusTab(root);
    statusTab.addEventListener('shown.bs.tab', show);
    document.addEventListener('ns-license-status-tab-shown', show);
    if (statusTab.classList.contains('active') || statusTab.classList.contains('is-active')) {
      show();
    }
    // Deep-link fallback: prefer server data-status-open (v14-safe); location.search as backup.
    const openFromServer = document.querySelector('.ns-license-module-shell[data-status-open="1"]');
    const openFromQuery = new URLSearchParams(window.location.search).get('statusTab') === '1';
    if (openFromServer || openFromQuery) {
      // filter.js owns activation when it runs; if pane already active, just bind.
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
