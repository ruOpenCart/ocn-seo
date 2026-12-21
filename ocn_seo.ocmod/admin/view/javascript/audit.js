(() => {
  const tab = document.getElementById('tab-audit');
  if (!tab) return;
  const results = tab.querySelector('#audit-results');
  const progress = tab.querySelector('#audit-progress');
  const store = tab.querySelector('#audit-store');
  const lang = tab.querySelector('#audit-language');
  store.addEventListener('change', () => results.replaceChildren());
  lang.addEventListener('change', () => results.replaceChildren());
  const batch = tab.querySelector('#meta-batch');
  if (batch) {
    const output = batch.querySelector('#meta-results');
    const busy = batch.querySelector('#meta-progress');
    const type = batch.querySelector('#meta-type');
    const field = batch.querySelector('#meta-field');
    const title = batch.querySelector('#meta-title');
    const description = batch.querySelector('#meta-description');
    const reset = () => {
      output.replaceChildren();
      title.disabled = field.value === 'description';
      description.disabled = field.value === 'title';
    };
    store.addEventListener('change', reset);
    lang.addEventListener('change', reset);
    batch.addEventListener('input', reset);
    batch.addEventListener('change', reset);
    batch.addEventListener('keydown', event => {
      if (event.key === 'Enter' && event.target.matches('input')) {
        event.preventDefault();
        batch.querySelector('[data-meta="preview"]').click();
      }
    });
    batch.addEventListener('click', async event => {
      const button = event.target.closest('[data-meta]');
      if (!button || button.disabled || !busy.hidden || !progress.hidden) return;
      const mode = button.dataset.meta;
      if (mode === 'rollback' && !confirm(batch.dataset.confirm)) return;
      const body = new URLSearchParams({
        mode, store_id: store.value, language_id: lang.value,
        type: type.value, field: field.value, title_template: title.value,
        description_template: description.value, page: button.dataset.page || '1',
        batch_id: button.dataset.id || '0', ticket: button.dataset.ticket || ''
      });
      const controls = tab.querySelectorAll('button:enabled, select:enabled, input:enabled');
      controls.forEach(el => el.disabled = true);
      busy.hidden = false;
      let refresh = false;
      try {
        const response = await fetch(batch.dataset.endpoint, {method: 'POST', body, redirect: 'error'});
        if (!response.ok) throw new Error();
        const json = await response.json();
        if (!json.html) throw new Error(json.error || batch.dataset.error);
        output.innerHTML = json.html;
        refresh = mode === 'apply' || mode === 'rollback';
      } catch (error) {
        const alert = document.createElement('div');
        alert.className = 'alert alert-danger mt-3';
        alert.textContent = error.message.startsWith('Failed') || error instanceof SyntaxError
          ? batch.dataset.error : error.message || batch.dataset.error;
        output.replaceChildren(alert);
      } finally {
        controls.forEach(el => el.disabled = false);
        busy.hidden = true;
      }
      if (button.dataset.page || refresh) output.scrollIntoView({block: 'center'});
      if (refresh) tab.querySelector('[data-audit-filter=""]').click();
    });
  }
  tab.addEventListener('click', async event => {
    const button = event.target.closest('button[data-audit-filter]');
    if (!button || button.disabled || !progress.hidden) return;
    const body = new URLSearchParams({
      store_id: store.value, language_id: lang.value,
      filter: button.dataset.auditFilter, page: button.dataset.page || '1'
    });
    const controls = tab.querySelectorAll('button:enabled:not(#meta-batch *), select:enabled:not(#meta-batch *)');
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
