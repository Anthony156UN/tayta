/* Presentation panes augment server-rendered routes; no JS form submissions or data persistence. */
(() => {
  const dialog = document.querySelector('[data-access-dialog]');
  if (!dialog || typeof dialog.showModal !== 'function') return;
  const panes = new Map([...dialog.querySelectorAll('[data-access-pane]')].map(p => [p.dataset.accessPane,p]));
  const title = dialog.querySelector('#tayta-access-title');
  let launcher = null;
  const routeFor = (anchor) => {
    const raw = anchor.getAttribute('href');
    if (!raw || !raw.startsWith('?') || anchor.hasAttribute('download') ||
        (anchor.target && anchor.target !== '_self')) return null;
    try {
      const target = new URL(raw, window.location.href);
      const pairs = [...target.searchParams.entries()];
      const route = target.searchParams.get('r');
      if (target.origin === window.location.origin && target.pathname === window.location.pathname &&
          !target.hash && panes.has(route) && (pairs.length === 1 ||
          (route === 'login' && pairs.length === 2 && target.searchParams.get('acceso') === 'docente'))) return route;
    } catch { /* Invalid links keep normal browser behavior. */ }
    return null;
  };
  const switchPane = (route) => {
    const pane = panes.get(route);
    for (const candidate of panes.values()) {
      if (candidate !== pane && !candidate.hidden) candidate.querySelector('form')?.reset();
      candidate.hidden = candidate !== pane;
    }
    title.textContent = pane.dataset.accessTitle;
    pane.querySelector('input:not([type="hidden"])')?.focus({preventScroll:true});
  };
  document.querySelectorAll('a[href]').forEach((anchor) => {
    if (routeFor(anchor) === 'login' && !dialog.contains(anchor)) {
      anchor.setAttribute('aria-haspopup', 'dialog');
      anchor.setAttribute('aria-controls', dialog.id);
    }
  });
  document.addEventListener('click', (event) => {
    if (event.defaultPrevented || event.button !== 0 || event.ctrlKey || event.metaKey ||
        event.shiftKey || event.altKey || !(event.target instanceof Element)) return;
    const anchor = event.target.closest('a[href]');
    if (!anchor) return;
    const route = routeFor(anchor);
    if (!route) return;
    if (dialog.open && dialog.contains(anchor)) {
      event.preventDefault();
      switchPane(route);
      return;
    }
    if (route !== 'login' || dialog.open || document.querySelector('dialog[open]')) return;
    try { dialog.showModal(); } catch { return; }
    event.preventDefault();
    launcher = anchor;
    switchPane('login');
  });
  dialog.querySelector('[data-access-close]')?.addEventListener('click', () => dialog.close());
  dialog.addEventListener('click', event => { if (event.target === dialog) dialog.close(); });
  dialog.addEventListener('close', () => {
    dialog.querySelectorAll('form').forEach(form => form.reset());
    if (launcher?.isConnected) launcher.focus({preventScroll:true});
    launcher = null;
  });
})();
