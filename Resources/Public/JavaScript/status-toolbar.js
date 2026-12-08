/**
 * Status toolbar helpers for the core-rendered Topbar item.
 * Core wraps getItem() in the toolbar button and getDropDown() in .dropdown-menu.
 */
import AjaxRequest from '@typo3/core/ajax/ajax-request.js';

const POLL_MS = 300000;

function ourToolbarItems() {
  return [...document.querySelectorAll('li.t3js-ns-license-status-toolbar')];
}

/**
 * Core forces role="menu" on toolbar dropdowns. A notification list is a region;
 * correct only our own dropdown container (li is scoped by our additional class).
 */
function correctRoles() {
  ourToolbarItems().forEach((li) => {
    const menu = li.querySelector(':scope > .dropdown-menu');
    if (menu && menu.getAttribute('role') === 'menu') {
      menu.setAttribute('role', 'region');
      if (!menu.getAttribute('aria-label')) {
        menu.setAttribute('aria-label', 'T3Planet status');
      }
    }
  });
}

async function refreshBadge() {
  const url = TYPO3?.settings?.ajaxUrls?.status_dropdown;
  if (!url) {
    return;
  }
  try {
    const response = await new AjaxRequest(url).get({ cache: 'no-cache' });
    const data = await response.resolve();
    if (!data?.success) {
      return;
    }
    ourToolbarItems().forEach((li) => {
      const toggle = li.querySelector(':scope > .toolbar-item-link');
      let badge = li.querySelector('[data-ns-license-status-badge]');
      const labelEl = li.querySelector('[data-ns-license-status-label]');
      const count = Number(data.badge_count || 0);
      const label = data.badge_overflow ? '99+' : String(count);
      if (labelEl) {
        labelEl.textContent = count > 0
          ? `${label} unread T3Planet notifications`
          : 'T3Planet notifications, none unread';
      }
      if (count <= 0) {
        badge?.remove();
        return;
      }
      if (!badge && toggle) {
        badge = document.createElement('span');
        badge.className = 'toolbar-item-badge badge badge-pill badge-danger';
        badge.setAttribute('data-ns-license-status-badge', '');
        badge.setAttribute('aria-hidden', 'true');
        toggle.appendChild(badge);
      }
      if (badge) {
        badge.textContent = label;
      }
    });
  } catch (e) {
    // Fail open: keep last badge.
  }
}

function boot() {
  correctRoles();
  refreshBadge();
  window.setInterval(() => {
    correctRoles();
    refreshBadge();
  }, POLL_MS);

  if (TYPO3?.Backend?.Viewport?.Topbar?.Toolbar?.registerEvent) {
    TYPO3.Backend.Viewport.Topbar.Toolbar.registerEvent(() => {
      correctRoles();
    });
  }
}

if (document.readyState === 'loading') {
  document.addEventListener('DOMContentLoaded', boot);
} else {
  boot();
}
