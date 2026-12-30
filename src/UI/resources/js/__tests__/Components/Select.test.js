import {afterEach, expect, test} from '@jest/globals'
import select from '../../Components/Select.ts'

let component

test.each([false, true])(
  'changing morph type clears native options and preserves validation (required: %s)',
  required => {
    document.body.innerHTML = `<form><select ${required ? 'required' : ''}>
    <option value="1" selected>Old target</option>
  </select></form>`

    component = select()
    component.$el = document.querySelector('select')
    component.$nextTick = callback => callback()
    component.init()
    component.asyncSearch = () => {}

    component.morphClear('OldType')
    component.morphClear('NewType')

    expect(component.selectInstance.getValue()).toBe('')
    expect(component.$el.checkValidity()).toBe(!required)
    expect([...component.$el.options].map(option => option.value)).toEqual([''])
  },
)

afterEach(() => {
  component?.destroy()
  document.body.innerHTML = ''
})

test.each([false, true])('form reset preserves option labels (multiple: %s)', async multiple => {
  document.body.innerHTML = `<form><select ${multiple ? 'multiple' : ''}>
    <option value="it" selected>Italy</option>
    <option value="fr">France</option>
  </select></form>`

  const ticks = []
  component = select()
  component.$el = document.querySelector('select')
  component.$nextTick = callback => ticks.push(callback)
  component.init()
  ticks.shift()()

  component.selectInstance.setValue('fr')
  expect(component.selectInstance.control.textContent).toContain('France')

  document.querySelector('form').reset()
  ticks.shift()()

  expect(component.selectInstance.items).toEqual(['it'])
  expect(component.selectInstance.control.textContent).toContain('Italy')
  expect(component.selectInstance.control.textContent).not.toContain('undefined')
})

test.each([
  ['a creatable select without search has an input to type into', {create: true}, true],
  ['a plain select without search has no input', {}, false],
])('%s', (_, settings, typed) => {
  document.body.innerHTML = `<select multiple><option value="it" selected>Italy</option></select>`

  component = select('', settings)
  component.$el = document.querySelector('select')
  component.$nextTick = callback => callback()
  component.init()

  expect(component.selectInstance.control.querySelector('input') !== null).toBe(typed)
})
