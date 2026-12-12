import selectorsParams from '../Support/SelectorsParams.js'
import {ComponentRequestData} from '../DTOs/ComponentRequestData.js'
import {dispatchEvents as de} from '../Support/DispatchEvents.js'
import request from '../Request/Core.js'
import {mergeURLString, prepareQueryParams} from '../Support/URLs.js'
import {formToJSON} from 'axios'

export default () => ({
  url: '',
  method: 'GET',
  withParams: '',
  withQueryParams: false,
  withFormData: false,
  loading: false,
  inFlight: false,

  init() {
    this.url = this.$el.href
    this.method = this.$el?.dataset?.asyncMethod

    this.withParams = this.$el?.dataset?.asyncWithParams
    this.withQueryParams = this.$el?.dataset?.asyncWithQueryParams ?? false
    this.withFormData = this.$el?.dataset?.asyncWithFormData ?? false

    this.loading = false
    const el = this.$el
    const ariaDisabled = el.getAttribute('aria-disabled')

    this.$watch('inFlight', function (value) {
      if (value || ariaDisabled !== null) {
        el.setAttribute('aria-disabled', value ? 'true' : ariaDisabled)
      } else {
        el.removeAttribute('aria-disabled')
      }
    })

    let spinner
    this.$watch('loading', function (value) {
      el.classList.toggle('btn-loading', value)

      if (value) {
        spinner = document.createElement('span')
        spinner.className = 'spinner spinner--primary spinner-sm'
        spinner.setAttribute('aria-hidden', 'true')
        el.prepend(spinner)
      } else {
        spinner?.remove()
      }
    })

    if (this.$el.dataset.hotKeys) {
      const hotkeys = this.$el.dataset.hotKeys.split(',').map(s => s.trim())
      let modal = this.$el.closest('.modal')
      if (modal) {
        this._modalHotkey(modal, hotkeys)
      } else {
        document.addEventListener('keydown', event => this._hotKey(event, hotkeys))
      }
    }
  },

  async dispatchEvents(componentEvent, exclude = null, extra = {}) {
    if (this.inFlight) {
      return
    }

    let url = new URL(this.$el.href)

    if (this.withQueryParams) {
      const queryParams = new URLSearchParams(window.location.search)

      url = new URL(mergeURLString(url.toString(), queryParams))
    }

    const preparedURLParams =
      exclude === '*'
        ? {}
        : Object.fromEntries(prepareQueryParams(new URLSearchParams(url.search), exclude))

    const data = Object.assign({}, preparedURLParams, selectorsParams(this.withParams))

    if (this.withFormData !== undefined && this.withFormData !== false) {
      Object.assign(
        data,
        formToJSON(
          this.withFormData ? document.querySelector(this.withFormData) : this.$el.closest('form'),
        ),
      )
    }

    extra['_data'] = data

    const updates = de(componentEvent, '', this, extra, true)

    if (updates) {
      this.inFlight = true
      this.loading = this.$el.dataset.withoutLoading === undefined

      try {
        await updates
      } finally {
        this.inFlight = false
        this.loading = false
      }
    }
  },

  request() {
    this.url = this.$el.href

    if (this.inFlight || this.$el.dataset?.stopAsync) {
      return
    }

    if (this.withParams !== undefined && this.withParams) {
      this.method = this.method.toLowerCase() === 'get' ? 'post' : this.method
    }

    let body = selectorsParams(this.withParams)

    if (this.withFormData !== undefined && this.withFormData !== false) {
      this.method = this.method.toLowerCase() === 'get' ? 'post' : this.method

      Object.assign(
        body,
        formToJSON(
          this.withFormData ? document.querySelector(this.withFormData) : this.$el.closest('form'),
        ),
      )
    }

    if (this.withQueryParams) {
      const queryParams = new URLSearchParams(window.location.search)

      this.url = mergeURLString(this.url, queryParams)
    }

    let componentRequestData = new ComponentRequestData()
    componentRequestData
      .fromDataset(this.$el?.dataset ?? {})
      .withWaitForFragmentUpdates()
      .withAfterResponse(() => this.$el?.dataset.asyncAfterResponse)

    this.inFlight = true
    this.loading = this.$el.dataset.withoutLoading === undefined

    return request(this, this.url, this.method, body, {}, componentRequestData).finally(() => {
      this.inFlight = false
      this.loading = false
    })
  },
  _hotKey(event, hotKeys) {
    const normalizedHotkey = hotKeys.map(k => k.toLowerCase())

    const pressed = []

    if (event.shiftKey) pressed.push('shift')
    if (event.ctrlKey) pressed.push('ctrl')
    if (event.altKey) pressed.push('alt')
    if (event.metaKey) pressed.push('meta') // mac cmd

    if (!['shift', 'ctrl', 'alt', 'meta'].includes(event.key.toLowerCase())) {
      pressed.push(event.key.toLowerCase())
    }

    const match =
      normalizedHotkey.every(k => pressed.includes(k)) && pressed.length === normalizedHotkey.length

    if (match && this.$el.isConnected && !this.inFlight && !this.$el.closest('[inert]')) {
      event.preventDefault()
      this.$el.click()
    }
  },
  _modalHotkey(modal, hotKeys) {
    const handler = event => this._hotKey(event, hotKeys)

    const observer = new MutationObserver(() => {
      if (getComputedStyle(modal).display === 'none') {
        document.removeEventListener('keydown', handler)
      } else {
        document.addEventListener('keydown', handler)
      }
    })

    observer.observe(modal, {
      attributes: true,
      attributeFilter: ['style'],
    })
  },
})
