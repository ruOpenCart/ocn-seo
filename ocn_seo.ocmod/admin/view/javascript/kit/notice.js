(() => {
  const script = document.currentScript;
  window.ocnRiskText = script.dataset.confirm;
  const banner = script.previousElementSibling;
  if (!banner?.matches('[data-ocn-notice="ocn_seo"]')) return;
  const close = banner.querySelector('[data-notice-close]');
  const choice = banner.querySelector('[data-notice-choice]');
  const box = choice?.querySelector('input');
  let muted = banner.dataset.muted === '1';
  let pending = false;
  let restore;
  const sync = () => {
    if (restore) restore.hidden = !banner.hidden;
  };
  const focus = node => {
    if (!node) return;
    if (!node.hasAttribute('tabindex')) node.tabIndex = -1;
    node.focus({preventScroll: true});
  };
  const change = async hide => {
    if (pending) return;
    const source = hide ? banner : restore.closest('aside');
    const error = source.querySelector('[data-notice-error]');
    error.hidden = true;
    if (hide ? box?.checked : muted) {
      pending = true;
      source.setAttribute('aria-busy', 'true');
      if (box) box.disabled = true;
      try {
        const res = await fetch(banner.dataset.url, {
          method: 'POST', mode: 'same-origin', redirect: 'error',
          body: new URLSearchParams({hidden: hide ? '1' : '0', revision: banner.dataset.revision})
        });
        if (!res.ok || (await res.json()).ok !== true) throw Error();
        muted = hide;
      } catch {
        error.hidden = false;
        focus(error);
        return;
      } finally {
        pending = false;
        source.removeAttribute('aria-busy');
        if (box) box.disabled = false;
      }
    }
    if (box) box.checked = false;
    banner.hidden = hide;
    sync();
    focus(hide ? document.querySelector('#content h1, main h1, h1') : source);
  };
  banner.hidden = muted;
  close.hidden = false;
  close.addEventListener('click', () => change(true));
  if (choice) {
    choice.hidden = false;
    box.checked = false;
    for (const type of ['input', 'change']) box.addEventListener(type, event => event.stopPropagation());
  }
  const bind = () => {
    restore = document.querySelector('[data-ocn-notice-version="ocn_seo"] [data-notice-restore]');
    if (restore) {
      restore.addEventListener('click', () => change(false));
      sync();
    }
  };
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', bind, {once: true});
  else bind();
})();
