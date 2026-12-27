import {afterEach, beforeAll, beforeEach, expect, test} from '@jest/globals'
import alpinejs from 'alpinejs'
import select from '../../Components/Select.ts'

// Jest loads the CommonJS build of Alpine
const Alpine = alpinejs.default ?? alpinejs

// The markup of components/form/wrapper, form/label and fields/select as Blade renders it
const field = `<div x-data>
  <div class="form-group" x-id="['input-wrapper', 'field-' + 'resource']" :id="$id('input-wrapper')">
    <label class="form-label" :for="$id('field-' + 'resource')">Role</label>
    <select x-data="select('')" :id="$id(\`field-resource\`)" name="role">
      <option value="">-</option>
      <option value="1">Administrator</option>
    </select>
  </div>
</div>`

const nativeSelect = () => document.querySelector('select')
const label = () => document.querySelector('label')
const settle = () => new Promise(resolve => setTimeout(resolve, 10))

beforeAll(() => {
  window.Alpine = Alpine
  Alpine.data('select', select)
  Alpine.start()
})

beforeEach(async () => {
  document.body.innerHTML = ''
  await settle()
})

afterEach(() => nativeSelect()?.tomselect?.destroy())

const render = async () => {
  document.body.innerHTML = field
  await settle()
}

test('the label belongs to the visible control, not to the hidden native select', async () => {
  await render()
  const {tomselect} = nativeSelect()

  expect(label().control).not.toBe(nativeSelect())
  expect(label().htmlFor).toBe(tomselect.focus_node.id)
  expect(tomselect.focus_node.getAttribute('aria-labelledby')).toBe(label().id)
})

test('a select with an id from the start is linked to its label', async () => {
  document.body.innerHTML = `<div x-data>
    <label for="role">Role</label>
    <select x-data="select('')" id="role"><option value="1">Administrator</option></select>
  </div>`
  await settle()

  expect(label().htmlFor).toBe(nativeSelect().tomselect.focus_node.id)
})

test('a click on the label opens the dropdown and never reaches the native select', async () => {
  await render()
  let nativeClicks = 0
  nativeSelect().addEventListener('click', () => nativeClicks++)

  label().click()
  await settle()

  expect(nativeClicks).toBe(0)
  expect(nativeSelect().tomselect.isOpen).toBe(true)
})

test('every field keeps its own id and label', async () => {
  document.body.innerHTML = field + field
  await settle()
  const selects = [...document.querySelectorAll('select')]
  const labels = [...document.querySelectorAll('label')]

  expect(new Set(selects.map(({id}) => id)).size).toBe(2)
  expect(labels.map(({htmlFor}) => htmlFor)).toEqual(
    selects.map(({tomselect}) => tomselect.focus_node.id),
  )
  selects.forEach(({tomselect}) => tomselect.destroy())
})
