import selectorsParams from '../Support/SelectorsParams.js'
import {ComponentRequestData} from '../DTOs/ComponentRequestData.js'
import request, {initCallback} from '../Request/Core.js'
import {getQueryString} from '../Support/Forms.js'
import {mergeURLString} from '../Support/URLs.js'
import {fragmentUpdateWaitUntil} from '../Support/DispatchEvents.js'

// Share the reactive counts across Alpine instances when outerHTML replaces a fragment.
const pendingRequests = new Map()

export default (asyncUpdateRoute = '') => ({
  asyncUpdateRoute: asyncUpdateRoute,
  withParams: '',
  withQueryParams: false,
  loading: false,
  fragmentRequest: null,
  loadingEvent: null,
  pendingRequests,

  get busy() {
    return this.fragmentRequest !== null || this.pendingRequests.has(this.loadingEvent)
  },

  init() {
    this.loading = false
    this.loadingEvent = this.$el?.dataset?.fragmentLoadingEvent
    this.withParams = this.$el?.dataset?.asyncWithParams
    this.withQueryParams = this.$el?.dataset?.asyncWithQueryParams ?? false
  },
  async fragmentLoading(until) {
    const event = this.loadingEvent
    if (!event || typeof until?.then !== 'function') {
      return
    }

    const requests = this.pendingRequests
    requests.set(event, (requests.get(event) ?? 0) + 1)

    try {
      await until
    } catch {
      // The request's error handler reports the failure.
    } finally {
      const remaining = requests.get(event) - 1
      if (remaining) {
        requests.set(event, remaining)
      } else {
        requests.delete(event)
      }
    }
  },
  fragmentUpdate(events = '', callback = {}) {
    if (this.asyncUpdateRoute === '') {
      return
    }

    const detail = this.$event?.detail

    if (!this.fragmentRequest) {
      this.fragmentRequest = Promise.resolve()
        .then(() => this.updateFragment(events, callback, detail))
        .finally(() => {
          this.fragmentRequest = null
        })

      this.fragmentLoading(this.fragmentRequest)
    }

    detail?.[fragmentUpdateWaitUntil]?.(this.fragmentRequest)

    return this.fragmentRequest
  },
  updateFragment(events, callback, detail) {
    if (typeof events !== 'string') {
      events = ''
    }

    callback = initCallback(callback)

    this.loading = true

    let body = selectorsParams(this.withParams)

    const t = this

    const bodyParams = new URLSearchParams(body)

    if (this.withQueryParams) {
      const queryParams = new URLSearchParams(window.location.search)
      for (const [key, value] of queryParams) {
        bodyParams.append(key, value)
      }
    }

    t.asyncUpdateRoute = mergeURLString(t.asyncUpdateRoute, bodyParams.toString())

    const eventDetailQuery = detail ? getQueryString(detail) : null

    if (eventDetailQuery) {
      t.asyncUpdateRoute = mergeURLString(t.asyncUpdateRoute, eventDetailQuery)
    }

    let stopLoading = function (data, t) {
      t.loading = false
    }

    let componentRequestData = new ComponentRequestData()
    componentRequestData
      .withEvents(events)
      .withBeforeRequest(callback.beforeRequest)
      .withBeforeHandleResponse(stopLoading)
      .withResponseHandler(callback.responseHandler)
      .withAfterResponse(function (data) {
        t.$root.outerHTML = data

        return callback.afterResponse
      })
      .withErrorCallback(stopLoading)

    return request(t, t.asyncUpdateRoute, 'get', body, {}, componentRequestData)
  },
})
