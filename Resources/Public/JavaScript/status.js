/**
 * Status tab + toolbar dropdown role correction / poll.
 */
import AjaxRequest from '@typo3/core/ajax/ajax-request.js';
import Notification from '@typo3/backend/notification.js';

function qs(root, sel) {
  return root.querySelector(sel);
}

function qsa(root, sel) {
  return [...root.querySelectorAll(sel)];
}

function tierClass(tier) {
  if (tier === 1) return 'danger';
  if (tier === 2) return 'warning';
  return 'secondary';
}

function tierLabel(tier) {
  if (tier === 1) return 'Action needed';
  if (tier === 2) return 'Heads-up';
  return 'Info';
}

function filterItems(items, filter, query, product) {
  const q = (query || '').toLowerCase().trim();
  return items.filter((item) => {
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
  const empty = qs(root, '[data-status-empty]');
  const emptyText = qs(root, '[data-status-empty-text]');
  const loading = qs(root, '[data-status-loading]');
  const filter = root.dataset.activeFilter || 'needs';
  const query = qs(root, '[data-status-search]')?.value || '';
  const product = qs(root, '[data-status-product]')?.value || '';
  const items = presentation.items || [];

  qs(root, '[data-status-count-needs]').textContent = String(presentation.needs_action_count || 0);
  qs(root, '[data-status-count-unread]').textContent = String(presentation.unread_count || 0);
  qs(root, '[data-status-count-all]').textContent = String(items.length);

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
    empty?.classList.remove('d-none');
    if (emptyText) {
      emptyText.textContent = root.dataset.labelEmpty || 'Nothing needs your attention';
    }
    return;
  }
  empty?.classList.add('d-none');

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
    if (row.is_snoozed) el.classList.add('is-snoozed', 'opacity-75');
    const actions = [];
    if (row.primary_action?.label) {
      actions.push(`<button type="button" class="btn btn-primary btn-sm" data-status-primary data-target="${escapeAttr(row.primary_action.target || '')}" data-params='${escapeAttr(JSON.stringify(row.primary_action.params || {}))}'>${escapeHtml(row.primary_action.label)}</button>`);
    }
    actions.push(`<button type="button" class="btn btn-default btn-sm" data-status-mark-one data-id="${escapeAttr(row.id)}">${escapeHtml(root.dataset.labelDetails || 'Details')}</button>`);
    if (row.dismissible) {
      actions.push(`<button type="button" class="btn btn-default btn-sm" data-status-dismiss data-id="${escapeAttr(row.id)}">${escapeHtml(root.dataset.labelDismiss || 'Dismiss')}</button>`);
    }
    el.innerHTML = `
      <div class="d-flex justify-content-between gap-2">
        <span class="badge badge-${tierClass(Number(row.tier))}">${escapeHtml(tierLabel(Number(row.tier)))}</span>
        <span class="small text-muted">${escapeHtml(row.product_title || row.product || '')}</span>
      </div>
      <h3 class="h6 mt-2 mb-1">${escapeHtml(row.title || '')}</h3>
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
      document.dispatchEvent(new CustomEvent('ns-license-status-action', {
        detail: { target, params },
      }));
    }
    return true;
  }
  return false;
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

  root.addEventListener('click', async (event) => {
    const mark = event.target.closest('[data-status-mark-one]');
    if (mark) {
      event.preventDefault();
      const card = mark.closest('.ns-license-status-card');
      const primary = card?.querySelector('[data-status-primary]');
      try {
        await postAction(statusAjaxUrl('status_mark_read'), { id: mark.getAttribute('data-id') });
        await loadStatus(root);
        // Details = mark read, then follow the primary deep-link when present.
        runPrimaryAction(primary);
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
    const snooze = event.target.closest('[data-status-snooze]');
    if (snooze) {
      event.preventDefault();
      try {
        await postAction(statusAjaxUrl('status_snooze'), { id: snooze.getAttribute('data-id') });
        await loadStatus(root);
      } catch (e) {
        Notification.error('Status', e.message || 'Could not snooze.');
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
