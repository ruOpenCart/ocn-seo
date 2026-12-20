(() => {
  const labels = document.currentScript.dataset
  const code = labels.ocnKeyword
  const form = document.getElementById('form-' + code)
  if (!form) return

  for (const input of form.querySelectorAll('#tab-seo input[name^="' + code + '_seo_url["]')) {
    const match = input.name.match(/_seo_url\[(\d+)\]\[(\d+)\]$/)
    const group = input.closest('.input-group')
    if (!match || !group || group.querySelector('.ocn-keyword-button')) continue
    const [, store, language] = match
    const title = form.elements.namedItem(code + '_description[' + language + '][name]')
    const item = form.elements.namedItem(code + '_id')
    if (!title || !item) continue

    const button = document.createElement('button')
    button.type = 'button'
    button.className = 'btn btn-outline-primary ocn-keyword-button'
    button.textContent = labels.generate
    group.classList.add('ocn-keyword-group')
    group.append(button)

    const message = document.createElement('div')
    message.setAttribute('role', 'status')
    const feedback = document.getElementById('error-keyword-' + store + '-' + language)
    ;(feedback || group).after(message)

    function show(text, success = false) {
      message.className = 'ocn-keyword-message ' + (success ? 'text-success' : 'text-danger')
      message.textContent = text
    }

    for (const field of [input, title]) field.addEventListener('input', () => show(''))

    button.addEventListener('click', async () => {
      if (button.disabled || input.disabled || input.readOnly) return
      const name = title.value.trim()
      const id = item.value || '0'
      const previous = input.value
      if (!name) return show(labels.missing)

      show('')
      button.disabled = true
      button.setAttribute('aria-busy', 'true')
      try {
        const response = await fetch(labels.url, {
          method: 'POST',
          body: new URLSearchParams({ action: 'keyword', code, id, store_id: store, language_id: language, name })
        })
        const data = await response.json()
        if (name !== title.value.trim() || previous !== input.value || id !== (item.value || '0') ||
            input.disabled || input.readOnly) return show(labels.changed)
        if (!response.ok || data.error) return show(data.error || labels.failed)
        // OpenCart adds the category's parent path per store and language when saving.
        const keyword = data.keyword
        if (typeof keyword !== 'string' || !keyword.trim() || /[\/\\]/.test(keyword)) return show(labels.failed)
        if (keyword === previous) return
        if (previous && !window.confirm(labels.confirm + '\n' + previous + ' → ' + keyword)) return
        input.value = keyword
        input.dispatchEvent(new Event('input', { bubbles: true }))
        input.dispatchEvent(new Event('change', { bubbles: true }))
        show(labels.ready, true)
      } catch {
        show(labels.failed)
      } finally {
        button.disabled = false
        button.removeAttribute('aria-busy')
      }
    })
  }
})()
