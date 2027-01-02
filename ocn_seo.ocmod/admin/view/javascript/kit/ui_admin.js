(() => {
  'use strict'
  const key = Symbol.for('ocn.kit.ui.1')
  if (document[key]) return
  const openers = new WeakMap()
  const selector = 'dialog.ocn-ui-dialog'
  function emit(dialog, name, opener) {
    return dialog.dispatchEvent(new CustomEvent('ocn:' + name, {bubbles: true, cancelable: true, detail: {opener}}))
  }
  function show(dialog, opener = document.activeElement) {
    if (!dialog?.matches(selector) || dialog.open || !dialog.showModal) return false
    const agree = dialog.querySelector('[data-ocn-agree]')
    const confirm = dialog.querySelector('[data-ocn-confirm]')
    if (agree) agree.checked = false
    if (confirm) confirm.disabled = true
    if (!emit(dialog, 'opening', opener)) return false
    openers.set(dialog, opener)
    dialog.returnValue = ''
    dialog.showModal()
    dialog.scrollTop = dialog.querySelector('.ocn-ui-body').scrollTop = 0
    const target = dialog.querySelector('[autofocus]') || dialog.querySelector('h2')
    target.focus()
    return true
  }
  function cancel(dialog) {
    if (emit(dialog, 'dismiss', openers.get(dialog))) dialog.close('cancel')
  }
  document[key] = {show}
  document.addEventListener('click', event => {
    const button = event.target.closest('[data-ocn-open],[data-ocn-dismiss],[data-ocn-confirm]')
    if (!button || event.defaultPrevented || button.disabled) return
    if (button.hasAttribute('data-ocn-open')) {
      show(document.getElementById(button.dataset.ocnOpen), button)
      return
    }
    const dialog = button.closest(selector)
    if (!dialog?.open) return
    if (button.hasAttribute('data-ocn-dismiss')) cancel(dialog)
    else if (dialog.querySelector('[data-ocn-agree]')?.checked) emit(dialog, 'confirm', openers.get(dialog))
  })
  document.addEventListener('change', event => {
    if (!event.target.matches('[data-ocn-agree]')) return
    const button = event.target.closest(selector)?.querySelector('[data-ocn-confirm]')
    if (button) button.disabled = !event.target.checked
  })
  document.addEventListener('cancel', event => {
    if (!event.target.matches?.(selector) || event.defaultPrevented) return
    event.preventDefault()
    cancel(event.target)
  }, true)
  document.addEventListener('close', event => {
    const dialog = event.target
    if (!openers.has(dialog) || dialog.open) return
    const opener = openers.get(dialog)
    openers.delete(dialog)
    if (opener?.isConnected && !opener.disabled) opener.focus()
    if (document.activeElement === document.body) dialog.closest('#content')?.querySelector('h1[tabindex]')?.focus()
  }, true)
})()
