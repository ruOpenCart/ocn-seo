(() => {
  'use strict';

  const key = Symbol.for('ocn.kit.pagination.1');
  if (document[key]) return;

  function element(tag, className, text) {
    const node = document.createElement(tag);
    if (className) node.className = className;
    if (text != null) node.textContent = text;
    return node;
  }

  function format(template, values) {
    return template.replace(/\{(\w+)\}/g, (match, name) => values[name] ?? match);
  }

  function mount(container, labels, onPage) {
    const summary = element('div', 'ocn-ui-pagination-summary');
    summary.setAttribute('role', 'status');
    summary.tabIndex = -1;
    const navigation = element('nav', 'ocn-ui-pagination');
    navigation.setAttribute('aria-label', labels.navigation);
    navigation.hidden = true;
    const items = element('ul', 'pagination ocn-ui-pagination-items');
    const form = element('form', 'ocn-ui-pagination-jump');
    form.noValidate = true;
    const label = element('label', null, labels.jump);
    const input = element('input', 'form-control');
    input.type = 'number';
    input.inputMode = 'numeric';
    input.min = '1';
    input.step = '1';
    input.required = true;
    label.append(input);
    const submit = element('button', 'btn btn-outline-primary', labels.go);
    submit.type = 'submit';
    form.append(label, submit);
    navigation.append(items, form);
    container.replaceChildren(summary, navigation);

    let current = 1;
    let pages = 1;
    form.addEventListener('submit', event => {
      event.preventDefault();
      const target = input.valueAsNumber;
      if (/^[0-9]+$/.test(input.value) && Number.isSafeInteger(target) && target >= 1 && target <= pages) {
        if (target !== current) onPage(target);
      } else {
        input.setCustomValidity(format(labels.invalid, {pages}));
        input.reportValidity();
      }
    });
    input.addEventListener('input', () => input.setCustomValidity(''));

    function add(target, text, name, disabled = false, active = false) {
      const item = element('li', 'page-item' + (disabled ? ' disabled' : '') + (active ? ' active' : ''));
      const control = element(active ? 'span' : 'button', 'page-link', text);
      control.setAttribute('aria-label', name);
      if (active) {
        control.setAttribute('aria-current', 'page');
        control.tabIndex = -1;
      } else {
        control.type = 'button';
        control.disabled = disabled;
        control.addEventListener('click', () => onPage(target));
      }
      item.append(control);
      items.append(item);
    }

    function gap() {
      const item = element('li', 'ocn-ui-pagination-gap', '…');
      item.setAttribute('aria-hidden', 'true');
      items.append(item);
    }

    function update({page, limit, total}) {
      current = page;
      pages = Math.max(1, Math.ceil(total / limit));
      summary.textContent = total ? format(labels.summary, {
        from: (page - 1) * limit + 1, to: Math.min(page * limit, total), total, page, pages
      }) : labels.empty;
      const hadFocus = items.contains(document.activeElement);
      const focusInNavigation = navigation.contains(document.activeElement);
      navigation.hidden = pages <= 1;
      items.replaceChildren();
      input.max = String(pages);
      input.value = String(page);
      input.setCustomValidity('');
      if (navigation.hidden) {
        if (focusInNavigation) summary.focus();
        return;
      }
      add(1, labels.firstCaption ?? labels.first, labels.first, page === 1);
      add(page - 1, labels.previousCaption ?? labels.previous, labels.previous, page === 1);
      const start = Math.max(1, Math.min(page - 2, pages - 4));
      const end = Math.min(start + 4, pages);
      if (start > 1) gap();
      for (let number = start; number <= end; number++) {
        add(number, String(number), format(labels.page, {page: number}), false, number === page);
      }
      if (end < pages) gap();
      add(page + 1, labels.nextCaption ?? labels.next, labels.next, page === pages);
      add(pages, labels.lastCaption ?? labels.last, labels.last, page === pages);
      if (hadFocus) items.querySelector('[aria-current="page"]').focus();
    }

    return {update};
  }

  document[key] = mount;
})();
