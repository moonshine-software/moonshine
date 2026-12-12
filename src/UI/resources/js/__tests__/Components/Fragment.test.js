import {afterEach, expect, test} from '@jest/globals'
import axios from 'axios'
import MockAdapter from 'axios-mock-adapter'
import fragment from '../../Components/Fragment.js'

let mockAxios

afterEach(() => {
  mockAxios?.restore()
  document.body.innerHTML = ''
})

function namedFragment(name) {
  const component = fragment('/fragment')
  component.$el = document.createElement('div')
  component.$el.dataset.fragmentLoadingEvent = 'fragment_loading:' + name
  component.init()

  return component
}

test('a replacement waits for all requests for its name, including failed requests', async () => {
  const original = namedFragment('orders')
  const first = Promise.withResolvers()
  const second = Promise.withResolvers()
  const pending = original.fragmentLoading(first.promise)
  const replacement = namedFragment('orders')

  expect(replacement.busy).toBe(true)
  expect(namedFragment('users').busy).toBe(false)

  const next = replacement.fragmentLoading(second.promise)
  first.resolve()
  await pending
  expect(replacement.busy).toBe(true)

  second.reject(new Error('Request failed'))
  await next
  expect(replacement.busy).toBe(false)
  expect(namedFragment('orders').busy).toBe(false)
})

test.each([undefined, {detail: {page: 2}}])(
  'updates the fragment with or without an Alpine event (%j)',
  async event => {
    document.body.innerHTML = '<div id="fragment">Original content</div>'
    const component = fragment('/fragment')
    component.$el = document.querySelector('#fragment')
    component.$root = component.$el
    component.$event = event
    component.init()

    mockAxios = new MockAdapter(axios)
    const url = event ? '/fragment?page=2' : '/fragment'
    mockAxios.onGet(url).reply(200, '<div id="fragment">Updated content</div>')

    await component.fragmentUpdate()
    await new Promise(resolve => setTimeout(resolve, 0))

    expect(mockAxios.history.get).toHaveLength(1)
    expect(mockAxios.history.get[0].url).toBe(url)
    expect(document.querySelector('#fragment').textContent).toBe('Updated content')
    expect(component.loading).toBe(false)
  },
)

test('unlocks the fragment after a failed update so it can be retried', async () => {
  const component = namedFragment('orders')
  component.$el.id = 'fragment'
  component.$el.textContent = 'Original content'
  document.body.append(component.$el)
  component.$root = component.$el

  mockAxios = new MockAdapter(axios)
  mockAxios.onGet('/fragment').replyOnce(500, {message: 'Update failed'})
  mockAxios.onGet('/fragment').reply(200, '<div id="fragment">Updated content</div>')

  const update = component.fragmentUpdate()
  expect(component.busy).toBe(true)
  const replacement = namedFragment('orders')
  expect(replacement.busy).toBe(true)
  expect(component.fragmentUpdate()).toBe(update)
  await update

  expect(mockAxios.history.get).toHaveLength(1)
  expect(document.querySelector('#fragment').textContent).toBe('Original content')
  expect(component.busy).toBe(false)
  expect(replacement.busy).toBe(false)

  await component.fragmentUpdate()
  expect(document.querySelector('#fragment').textContent).toBe('Updated content')
  expect(component.busy).toBe(false)
})
