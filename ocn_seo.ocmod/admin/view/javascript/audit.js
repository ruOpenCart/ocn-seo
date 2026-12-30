(() => {
  const tab = document.getElementById('tab-audit');
  if (!tab) return;
  const results = tab.querySelector('#audit-results');
  const progress = tab.querySelector('#audit-progress');
  const store = tab.querySelector('#audit-store');
  const lang = tab.querySelector('#audit-language');
  store.addEventListener('change', () => results.replaceChildren());
  lang.addEventListener('change', () => results.replaceChildren());
  const consent = tab.querySelector('#audit-consent-language');
  consent?.addEventListener('change', () => results.replaceChildren());
  const batch = tab.querySelector('#meta-batch');
  if (batch) {
    const output = batch.querySelector('#meta-results');
    const busy = batch.querySelector('#meta-progress');
    const type = batch.querySelector('#meta-type');
    const field = batch.querySelector('#meta-field');
    const title = batch.querySelector('#meta-title');
    const description = batch.querySelector('#meta-description');
    const h1 = batch.querySelector('#meta-h1');
    const auto = batch.querySelector('#meta-auto');
    const state = batch.querySelector('#meta-state');
    const drafts = new Map();
    const key = () => [store.value, lang.value, type.value].join(':');
    let loaded = '';
    const render = () => {
      const canAuto = type.value !== 'all';
      batch.querySelector('#meta-brand-help').hidden = type.value !== 'manufacturer';
      batch.querySelector('#meta-auto-panel').hidden = !canAuto;
      batch.querySelector('#meta-auto-types').hidden = canAuto;
      if (!canAuto) auto.checked = false;
      field.disabled = auto.disabled = loaded !== key();
      const selected = field.value.split('_');
      for (const [key, input] of Object.entries({title, description, h1})) {
        const show = field.value === 'all' || (field.value === 'both' && key !== 'h1') || selected.includes(key);
        input.disabled = field.disabled || !show;
        input.parentElement.hidden = !show;
        input.parentElement.classList.toggle('col-md-6', show && key !== 'h1' && ['all', 'both'].includes(field.value));
        input.parentElement.classList.add('col-12');
      }
      batch.querySelector('[data-meta="saveTemplate"]').disabled = field.disabled;
      batch.querySelector('[data-meta="preview"]').disabled = field.disabled;
    };
    const populate = (template, status) => {
      loaded = key();
      field.value = template.field;
      title.value = template.title_template;
      description.value = template.description_template;
      h1.value = template.h1_template || h1.defaultValue;
      auto.checked = !!template.auto;
      state.textContent = state.dataset[status];
      render();
    };
    const load = () => {
      if (!batch.open || loaded === key()) return;
      output.replaceChildren();
      if (drafts.has(key())) return populate(drafts.get(key()), 'draft');
      batch.querySelector('[data-meta="loadTemplate"]').click();
    };
    batch.addEventListener('toggle', load);
    for (const select of [store, lang, type]) select.addEventListener('change', load);
    batch.addEventListener('input', event => {
      if (event.target === type || loaded !== key()) return;
      output.replaceChildren();
      drafts.set(key(), {field: field.value, title_template: title.value, description_template: description.value, h1_template: h1.value, auto: auto.checked});
      state.textContent = state.dataset.draft;
      render();
    });
    batch.addEventListener('keydown', event => {
      if (event.key === 'Enter' && event.target.matches('input')) {
        event.preventDefault();
        batch.querySelector('[data-meta="preview"]').click();
      }
    });
    batch.addEventListener('click', async event => {
      const button = event.target.closest('[data-meta]');
      if (!button || button.disabled || !busy.hidden) return;
      const mode = button.dataset.meta;
      if (mode === 'loadTemplate') {
        loaded = '';
        state.textContent = '';
        output.replaceChildren();
      }
      const body = new URLSearchParams({
        mode, store_id: store.value, language_id: lang.value, auto: auto.checked ? '1' : '0',
        type: type.value, field: field.value, title_template: title.value,
        description_template: description.value, h1_template: h1.value, page: button.dataset.page || '1',
        batch_id: button.dataset.id || '0', ticket: button.dataset.ticket || ''
      });
      if (mode === 'rollback' || mode === 'apply') {
        if (!confirmSeoRisk(mode === 'rollback' ? batch.dataset.confirm : batch.dataset.riskMeta)) return;
        body.set('ocn_risk_ack', '1');
      }
      const controls = batch.querySelectorAll('button:enabled, select:enabled, input:enabled');
      store.disabled = lang.disabled = true;
      controls.forEach(el => el.disabled = true);
      busy.hidden = false;
      let refresh = false;
      try {
        const response = await fetch(batch.dataset.endpoint, {method: 'POST', body, redirect: 'error'});
        if (!response.ok) throw new Error();
        const json = await response.json();
        if (json.template) {
          const t = json.template;
          drafts.delete(key());
          if (!t.saved) {
            t.title_template = title.defaultValue;
            t.description_template = description.defaultValue;
          }
          populate(t, mode === 'saveTemplate' ? 'saved' : (t.saved ? 'loaded' : 'default'));
          output.replaceChildren();
          return;
        }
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
        store.disabled = lang.disabled = !progress.hidden;
        render();
        busy.hidden = true;
      }
      if (button.dataset.page || refresh) output.scrollIntoView({block: 'center'});
      if (refresh) tab.querySelector('[data-audit-filter=""]').click();
    });
  }
  tab.addEventListener('click', async event => {
    const button = event.target.closest('button[data-audit-filter]');
    if (!button || button.disabled || !progress.hidden || (batch && !batch.querySelector('#meta-progress').hidden)) return;
    const body = new URLSearchParams({
      store_id: store.value, language_id: lang.value,
      filter: button.dataset.auditFilter, page: button.dataset.page || '1'
    });
    const mode = button.dataset.auditFilter;
    if (mode === 'consent') body.set('language_id', consent.value);
    if (mode.startsWith('map_')) {
      if (button.dataset.risk) {
        if (!confirmSeoRisk(button.dataset.risk)) return;
        body.set('ocn_risk_ack', '1');
      }
      body.set('category', tab.querySelector('#audit-map-category').value);
      body.set('ticket', button.dataset.ticket || '');
    }
    if (mode === 'page_markup' || mode === 'redirect_trace') {
      body.set('url', tab.querySelector('#audit-page-url').value.trim());
      if (mode === 'page_markup') body.set('markup', tab.querySelector('#audit-page-markup').value);
    }
    const controls = tab.querySelectorAll('button:enabled:not(#meta-batch *), select:enabled:not(#meta-batch *), #audit-page-url, #audit-page-markup');
    controls.forEach(el => el.disabled = true);
    progress.hidden = false;
    try {
      const response = await fetch(tab.dataset.endpoint, {method: 'POST', body, redirect: 'error'});
      if (!response.ok) throw new Error();
      const json = await response.json();
      if (!json.html) {
        const message = document.createElement('div');
        message.className = 'alert alert-danger';
        message.textContent = json.error || tab.dataset.error;
        results.replaceChildren(message);
        return;
      }
      results.innerHTML = json.html;
      if (button.dataset.page || mode.startsWith('map_') || mode === 'consent') results.scrollIntoView({block: 'start'});
    } catch {
      const error = document.createElement('div');
      error.className = 'alert alert-danger';
      error.textContent = tab.dataset.error;
      results.replaceChildren(error);
    } finally {
      controls.forEach(el => el.disabled = false);
      if (batch && !batch.querySelector('#meta-progress').hidden) store.disabled = lang.disabled = true;
      progress.hidden = true;
    }
  });
})();
