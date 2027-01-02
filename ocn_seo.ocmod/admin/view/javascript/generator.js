(() => {
  const root = document.getElementById('ocn-seo-generator')
  if (!root) return

  const text = root.dataset
  const ui = Object.fromEntries([...root.querySelectorAll('[data-gen]')].map(el => [el.dataset.gen, el]))
  const filters = Object.fromEntries([...root.querySelectorAll('[data-filter]')].map(el => [el.dataset.filter, el]))
  const form = document.getElementById('form-seo')
  const dialog = root.closest('dialog')
  const scheme = document.getElementById('input-translit')
  const enabled = document.getElementById('input-status')
  const history = document.getElementById('input-url-history')
  const legacy = document.getElementById('button-generate')
  const selected = new Set()
  const maxIds = 500
  let page = 1
  let pages = 1
  let previousPage = 1
  let changed = 0
  let review = null
  let request
  let applying = false

  const announce = (message = '', level = 'info') => {
    ui.status.hidden = !message
    ui.status.textContent = message
    ui.status.className = 'alert alert-' + level
  }

  function settings() {
    const option = [...scheme.options].find(item => item.value === text.scheme)
    ui.scheme.textContent = option?.textContent || text.scheme
    ui.unsaved.hidden = scheme.value === text.scheme && (enabled.checked && history.checked) === (text.history === '1')
    const newOnly = filters.missing.checked && filters.code.value !== 'category'
    ui.historyOn.hidden = newOnly || text.history !== '1'
    ui.historyOff.hidden = newOnly || text.history === '1'
    ui.dependency.hidden = filters.code.value !== 'category'
    filters.search.placeholder = filters.code.value === 'category' ? text.categoryHint : text.productHint
  }

  function invalidate() {
    request?.abort()
    request = null
    selected.clear()
    review = null
    ui.results.hidden = true
    ui.confirm.checked = false
    ui.apply.disabled = true
    ui.filters.disabled = false
    root.removeAttribute('aria-busy')
    announce()
    settings()
  }

  function query() {
    const params = new URLSearchParams()
    for (const [name, el] of Object.entries(filters)) {
      params.set(name, name === 'missing' ? (el.checked ? '1' : '0') : el.value.trim())
    }
    return params
  }

  function syncSelection() {
    const checks = [...ui.rows.querySelectorAll('input[type=checkbox]')]
    for (const input of checks) input.checked = selected.has(input.value)
    const count = checks.filter(input => input.checked).length
    ui.all.disabled = !checks.length
    ui.all.checked = !!count && count === checks.length
    ui.all.indeterminate = count > 0 && count < checks.length
    ui.count.textContent = selected.size
    ui.clear.hidden = !!review || !selected.size
    ui.review.textContent = selected.size ? text.reviewSelected + ' (' + selected.size + ')' : text.reviewAll + ' (' + changed + ')'
    ui.review.disabled = !changed
  }

  function choose(inputs, checked) {
    const ids = inputs.map(el => el.value)
    if (checked && new Set([...selected, ...ids]).size > maxIds) {
      announce(text.limit, 'warning')
    } else {
      for (const id of ids) checked ? selected.add(id) : selected.delete(id)
      announce()
    }
    syncSelection()
  }

  function addRow(item) {
    const row = ui.rows.insertRow()
    if (!review) {
      const cell = row.insertCell()
      if (item.changed && !item.dependent) {
        const check = document.createElement('input')
        check.type = 'checkbox'
        check.className = 'form-check-input'
        check.value = String(item.id)
        check.setAttribute('aria-label', item.name + ' #' + item.id)
        check.addEventListener('change', () => choose([check], check.checked))
        cell.append(check)
      }
    }
    const name = row.insertCell()
    const label = document.createElement('strong')
    label.textContent = item.name
    const note = document.createElement('small')
    note.className = 'd-block text-body-secondary'
    note.textContent = '#' + item.id + (item.dependent ? ' · ' + text.dependent : !item.changed ? ' · ' + text.same : '')
    name.append(label, note)
    const old = row.insertCell()
    old.dataset.label = text.old
    old.className = 'gen-keyword'
    old.textContent = item.old || text.empty
    const next = row.insertCell()
    next.dataset.label = text.new
    next.className = 'gen-keyword' + (item.changed ? ' gen-different' : '')
    next.textContent = item.keyword || text.empty
  }

  function display(result, final, params) {
    page = result.page
    pages = Math.max(1, Math.ceil(result.total / result.limit))
    changed = result.changed
    review = final ? {params, ticket: result.ticket} : null
    ui.rows.replaceChildren()
    result.items.forEach(addRow)
    ui.page.textContent = page + ' / ' + pages
    ui.total.textContent = result.total
    ui.changed.textContent = changed
    ui.amount.textContent = '(' + changed + ')'
    ui.selectHead.hidden = ui.selection.hidden = ui.review.hidden = final
    ui.scope.hidden = ui.back.hidden = !final
    ui.scope.textContent = selected.size ? text.scopeSelected : text.scopeAll
    ui.consent.hidden = ui.apply.hidden = !final || !changed
    ui.results.hidden = !result.total && !final
    syncSelection()
    if (!result.total) announce(text.none)
    else if (!changed) announce(text.unchanged)
    else announce()
    if (result.total) {
      ui.summary.focus({preventScroll: true})
      ui.summary.scrollIntoView({block: 'nearest'})
    }
  }

  async function run(action, targetPage = 1, final = false) {
    if (request || (action === 'apply' && (!review?.ticket || !ui.confirm.checked))) return
    if (action === 'apply' && !confirmSeoRisk(form.dataset.riskReplace)) return
    applying = action === 'apply'
    const params = applying ? new URLSearchParams(review.params) : query()
    if (!applying && final) {
      for (const id of selected) params.append('ids[]', id)
    }
    params.set('action', action)
    params.set('page', String(targetPage))
    if (applying) {
      params.set('ocn_risk_ack', '1')
      params.set('ticket', review.ticket)
    }

    // No mutation can be retried with a stale ticket or triggered by form submission.
    const pending = new AbortController()
    request = pending
    ui.confirm.checked = false
    ui.apply.disabled = true
    ui.filters.disabled = true
    ui.results.inert = true
    root.setAttribute('aria-busy', 'true')
    announce(applying ? text.saving : text.loading)
    if (applying) legacy.disabled = true
    try {
      const response = await fetch(text.url, {method: 'POST', body: params, cache: 'no-store', signal: pending.signal})
      const result = await response.json()
      if (request !== pending) return
      if (result.error) {
        invalidate()
        announce(result.error, 'danger')
        return
      }
      if (!response.ok) throw new Error()
      if (applying) {
        if (!result.success) throw new Error()
        invalidate()
        announce(result.success + ' ' + text.applied + ' ' + result.changed, 'success')
        ui.status.scrollIntoView({block: 'nearest'})
        const missing = document.getElementById('missing-list')
        if (missing?.dataset.url) {
          fetch(missing.dataset.url, {cache: 'no-store'}).then(response => response.ok ? response.text() : '')
            .then(html => {
              if (html.includes('id="generate-progress"')) missing.innerHTML = html
            }).catch(() => {})
        }
      } else {
        if (!Array.isArray(result.items) || (final && result.changed && !result.ticket)) throw new Error()
        ui.results.inert = false
        display(result, final, params)
      }
    } catch {
      if (request === pending) {
        invalidate()
        announce(applying ? text.unknown : text.error, 'danger')
      }
    } finally {
      if (!request || request === pending) {
        request = null
        if (applying) legacy.disabled = false
        applying = false
        ui.filters.disabled = !!review
        ui.results.inert = false
        ui.prev.disabled = page <= 1
        ui.next.disabled = page >= pages
        root.removeAttribute('aria-busy')
      }
    }
  }

  const title = dialog.querySelector('h2')
  const close = dialog.querySelector('header [data-ocn-dismiss]')
  const footerClose = dialog.querySelector('footer [data-ocn-dismiss]')
  dialog.addEventListener('keydown', event => {
    if (event.key !== 'Tab' || event.altKey || event.ctrlKey || event.metaKey) return
    if (event.shiftKey && (event.target === close || event.target === title)) {
      event.preventDefault()
      footerClose.focus()
    } else if (!event.shiftKey && event.target === footerClose) {
      event.preventDefault()
      close.focus()
    }
  })

  dialog.addEventListener('ocn:dismiss', event => {
    if (applying) {
      event.preventDefault()
      return
    }
    ui.confirm.checked = false
    ui.apply.disabled = true
  })

  ui.selectHead.dataset.label = ui.all.title
  ui.filters.addEventListener('input', invalidate)
  ui.filters.addEventListener('change', invalidate)
  ui.filters.addEventListener('keydown', event => {
    if (event.key === 'Enter' && !event.isComposing && event.target === filters.search) {
      event.preventDefault()
      run('preview')
    }
  })
  ui.compare.addEventListener('click', () => run('preview'))
  ui.all.addEventListener('change', () => choose([...ui.rows.querySelectorAll('input[type=checkbox]')], ui.all.checked))
  ui.clear.addEventListener('click', () => {
    selected.clear()
    announce()
    syncSelection()
  })
  ui.prev.addEventListener('click', () => run('preview', page - 1, !!review))
  ui.next.addEventListener('click', () => run('preview', page + 1, !!review))
  ui.review.addEventListener('click', () => {
    previousPage = page
    run('preview', 1, true)
  })
  ui.back.addEventListener('click', () => run('preview', previousPage))
  ui.confirm.addEventListener('change', () => {
    ui.apply.disabled = !review?.ticket || !changed || !ui.confirm.checked
  })
  ui.apply.addEventListener('click', () => run('apply', page))
  legacy.addEventListener('click', invalidate)
  scheme.addEventListener('change', settings)
  enabled.addEventListener('change', settings)
  history.addEventListener('change', settings)
  form.addEventListener('ocn:seo-saved', event => {
    const saved = new URLSearchParams(event.detail)
    text.scheme = saved.get('other_seo_translit') || text.scheme
    text.history = saved.getAll('other_seo_status').at(-1) === '1' && saved.getAll('other_seo_url_history').at(-1) === '1' ? '1' : '0'
    if (!applying) invalidate()
  })
  settings()
})()
