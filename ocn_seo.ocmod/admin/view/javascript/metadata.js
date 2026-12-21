// Populate before OpenCart serializes the form and OCN Admin snapshots it.
(() => {
  const {type, rules} = document.currentScript.dataset;
  const templates = JSON.parse(rules);
  const form = document.getElementById('form-' + type);
  if (!form) return;
  const clean = value => (value || '').trim().replace(/\s+/g, ' ');
  const pending = new Map();
  const set = (input, value) => {
    input.value = value;
    input.dispatchEvent(new Event('input', {bubbles: true}));
  };
  const restore = () => {
    for (const [input, value] of pending) {
      if (input.value === value) set(input, '');
    }
    pending.clear();
  };
  form.addEventListener('submit', () => {
    if (pending.size) return;
    const stores = [...form.querySelectorAll('input[name="' + type + '_store[]"]:checked')];
    const active = templates[Math.min(...stores.map(input => Number(input.value)))];
    for (const [language, rule] of Object.entries(active || {})) {
      const prefix = (type === 'manufacturer' ? 'ocn_seo' : type) + '_description[' + language + ']';
      const source = type === 'manufacturer' ? 'name' : prefix + (type === 'information' ? '[title]' : '[name]');
      const name = clean(form.elements.namedItem(source)?.value);
      if (!name) continue;
      const vars = {name, store: rule.store_name, model: clean(form.elements.namedItem('model')?.value)};
      for (const field of ['title', 'description', 'h1']) {
        const base = field === 'h1' ? 'ocn_seo_description[' + language + ']' : prefix;
        const input = form.elements.namedItem(base + '[meta_' + field + ']');
        const template = rule[field + '_template'];
        if (!template || !input || input.disabled || clean(input.value)) continue;
        const value = template.replace(/\{(name|model|store)\}/g, (_, key) => vars[key]).trim();
        const escaped = value.replace(/[&<>"']/g, c => ({'&':'&amp;', '<':'&lt;', '>':'&gt;', '"':'&quot;', "'":'&#039;'}[c]));
        if (!value || [...escaped].length > 255) continue; // Server reports the validation error.
        pending.set(input, value);
        set(input, value);
      }
    }
  }, true);
  if (window.jQuery) {
    window.jQuery(document).on('ajaxComplete.ocnMetadata', (_, xhr, options) => {
      if (!pending.size || options.type !== 'POST' || new URL(options.url, document.baseURI).href !== form.action.replaceAll('&amp;', '&')) return;
      if (xhr.responseJSON?.success) pending.clear();
      else restore();
    });
  }
})();
