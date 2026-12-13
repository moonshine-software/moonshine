import {expect, jest} from '@jest/globals'

import {Iterable} from '../../Support/Iterable.js'
import {getShowWhenInputs, showWhenUpdateVisibility} from '../../Support/ShowWhen.js'

jest.useFakeTimers()

describe('Iterable', () => {
  let iterable

  beforeEach(() => {
    iterable = new Iterable()
  })

  test('reindex should set attributes correctly', async () => {
    document.body.innerHTML =
      '<table data-top-level="true" id="table" data-name="table">' +
      '<tr>' +
      '<td><input data-name="table[${index0}][input1]" id="input-1-1" data-level="0" /></td>' +
      '<td><input data-name="table[${index0}][input2]" id="input-1-2" data-level="0" /></td>' +
      '</tr>' +
      '<tr>' +
      '<td><input data-name="table[${index0}][input1]" id="input-2-1" data-level="0" /></td>' +
      '<td><input data-name="table[${index0}][input2]" id="input-2-2" data-level="0" /></td>' +
      '</tr>' +
      '</table>'

    const table = document.getElementById('table')
    await iterable.reindex(table, 'tr', 'tr')

    jest.runAllTicks()

    expect(table.getAttribute('data-r-block')).toBe('true')
    expect(table.getAttribute('data-r-item-selector')).toBe('tr')

    expect(table.querySelector('#input-1-1').getAttribute('name')).toBe('table[0][input1]')
    expect(table.querySelector('#input-1-2').getAttribute('name')).toBe('table[0][input2]')

    expect(table.querySelector('#input-2-1').getAttribute('name')).toBe('table[1][input1]')
    expect(table.querySelector('#input-2-2').getAttribute('name')).toBe('table[1][input2]')
  })

  test.each(['visible', 'hidden'])(
    'reindexes a %s conditional input after removing the preceding row',
    async state => {
      document.body.innerHTML = `
        <form id="conditional-json">
          <table data-inside="field">
            <thead><tr><th></th><th></th></tr></thead>
            <tbody>
              <tr><td></td><td></td></tr>
              <tr>
                <td><input data-column="title" value="hidden"></td>
                <td>
                  <input data-name="data[\${index0}][value]" data-level="0"
                    data-show-when-field="value" value="Second row">
                </td>
              </tr>
            </tbody>
          </table>
        </form>
      `

      const form = document.getElementById('conditional-json')
      const table = form.querySelector('table')
      const title = form.querySelector('[data-column="title"]')
      const value = form.querySelector('[data-show-when-field="value"]')
      const condition = {is_row_mode: true, changeField: 'title', operator: '=', value: 'test'}
      const refreshVisibility = () =>
        showWhenUpdateVisibility([condition], 'value', getShowWhenInputs(form.id), form.id)

      await iterable.reindex(table, 'tbody > tr', 'tr')
      refreshVisibility()
      expect(value.dataset.showWhenColumn).toBe('data[2][value]')

      if (state === 'visible') {
        title.value = 'test'
        refreshVisibility()
      }

      table.tBodies[0].rows[0].remove()
      await iterable.reindex(table, 'tbody > tr', 'tr')

      if (state === 'hidden') {
        expect(value.hasAttribute('name')).toBe(false)
        expect(new FormData(form).has('data[1][value]')).toBe(false)
      }

      title.value = 'test'
      refreshVisibility()

      expect(value.name).toBe('data[1][value]')
      expect(new FormData(form).get('data[1][value]')).toBe('Second row')
    },
  )
})
