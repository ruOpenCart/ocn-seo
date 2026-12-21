(() => {
  const tab = document.getElementById('tab-audit');
  if (!tab) return;
  const results = tab.querySelector('#audit-results');
  const progress = tab.querySelector('#audit-progress');
  const store = tab.querySelector('#audit-store');
  const lang = tab.querySelector('#audit-language');
  tab.addEventListener('change', () => results.replaceChildren());
  tab.addEventListener('click', async event => {
    const button = event.target.closest('button[data-audit-filter]');
    if (!button || button.disabled || !progress.hidden) return;
    const body = new URLSearchParams({
      store_id: store.value, language_id: lang.value,
      filter: button.dataset.auditFilter, page: button.dataset.page || '1'
    });
    const controls = tab.querySelectorAll('button:enabled, select:enabled');
    controls.forEach(el => el.disabled = true);
    progress.hidden = false;
    try {
      const response = await fetch(tab.dataset.endpoint, {method: 'POST', body, redirect: 'error'});
      if (!response.ok) throw new Error();
      const json = await response.json();
      if (!json.html) throw new Error();
      results.innerHTML = json.html;
      if (button.dataset.page) results.scrollIntoView({block: 'start'});
    } catch {
      const error = document.createElement('div');
      error.className = 'alert alert-danger';
      error.textContent = tab.dataset.error;
      results.replaceChildren(error);
    } finally {
      controls.forEach(el => el.disabled = false);
      progress.hidden = true;
    }
  });
})();
