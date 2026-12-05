import { readFileSync } from 'node:fs'
import { dirname, resolve } from 'node:path'
import { fileURLToPath } from 'node:url'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { EVENT_DRAW, EVENT_SELECTION, initTables } from '../src/index.js'

const SNAPSHOT = resolve(
    dirname(fileURLToPath(import.meta.url)),
    '../../../EMS/table-bundle/tests/Resources/snapshots/table.html'
)

let element

const rowIds = () => [...element.querySelectorAll('tbody tr')].map((tr) => tr.dataset.emsTableRow)
const info = () => element.querySelector('[data-ems-table-info]').textContent
const pagination = () => element.querySelector('[data-ems-table-pagination]')
const th = (key) => element.querySelector(`[data-ems-table-sort="${key}"]`).closest('th')
const change = (input, value) => {
    if (typeof value === 'boolean') {
        input.checked = value
    } else {
        input.value = value
    }
    input.dispatchEvent(new Event('change', { bubbles: true }))
}

beforeEach(() => {
    document.body.innerHTML = readFileSync(SNAPSHOT, 'utf8')
    element = document.getElementById('users')
})

afterEach(() => {
    vi.useRealTimers()
})

describe('initTables', () => {
    it('enhances the server rendered table', () => {
        const [table] = initTables()

        expect(element.emsTable).toBe(table)
        expect(element.querySelector('[data-ems-table-toolbar]').hidden).toBe(false)
        expect(rowIds()).toEqual(['u3', 'u2'])
        expect(info()).toBe('Showing 1 to 2 of 3 rows')
        expect(pagination().hidden).toBe(false)
        expect(th('created').getAttribute('aria-sort')).toBe('descending')
    })

    it('keeps the server rendered cells', () => {
        const serverHtml = element.querySelector('tbody').innerHTML.replace(/\s+/g, '')
        initTables()

        expect(element.querySelector('tbody').innerHTML.replace(/\s+/g, '')).toBe(serverHtml)
    })

    it('reuses the server rendered rows on init', () => {
        const row = element.querySelector('tbody tr')
        initTables()

        expect(element.querySelector('tbody tr')).toBe(row)
    })

    it('renders the rows when the body is empty', () => {
        element.querySelector('tbody').replaceChildren()
        initTables()

        expect(rowIds()).toEqual(['u3', 'u2'])
        expect(element.querySelector('tbody td:nth-child(2)').innerHTML).toBe(
            '<strong>Carol</strong> (u3, users)'
        )
    })

    it('is idempotent', () => {
        expect(initTables()).toHaveLength(1)
        expect(initTables()).toHaveLength(0)
        expect(initTables(element)).toHaveLength(0)
    })

    it('accepts the table element itself as root', () => {
        expect(initTables(element)).toHaveLength(1)
    })

    it('skips an unsupported payload version and continues', () => {
        const error = vi.spyOn(console, 'error').mockImplementation(() => {})
        const other = document.createElement('div')
        other.dataset.emsTable = JSON.stringify({ v: 2 })
        document.body.prepend(other)

        expect(initTables()).toHaveLength(1)
        expect(error).toHaveBeenCalledOnce()
        expect(other.emsTable).toBeUndefined()
        error.mockRestore()
    })
})

describe('sorting', () => {
    it('toggles direction on the same column', () => {
        initTables()
        th('name').querySelector('button').click()

        expect(rowIds()).toEqual(['u1', 'u2'])
        expect(th('name').getAttribute('aria-sort')).toBe('ascending')
        expect(th('created').hasAttribute('aria-sort')).toBe(false)

        th('name').querySelector('button').click()
        expect(rowIds()).toEqual(['u3', 'u2'])
        expect(th('name').getAttribute('aria-sort')).toBe('descending')
    })

    it('sorts null values last', () => {
        initTables()
        element.emsTable.setPageSize(10)
        element.emsTable.sort('size', 'asc')

        expect(rowIds()).toEqual(['u2', 'u1', 'u3'])
    })

    it('ignores non sortable columns', () => {
        initTables()
        element.emsTable.sort('active')

        expect(element.emsTable.state.sort).toBe('created')
    })
})

describe('searching', () => {
    it('filters after a debounce', () => {
        vi.useFakeTimers()
        initTables()
        const input = element.querySelector('[data-ems-table-search]')
        input.value = 'BOB'
        input.dispatchEvent(new Event('input', { bubbles: true }))

        expect(rowIds()).toEqual(['u3', 'u2'])
        vi.advanceTimersByTime(200)

        expect(rowIds()).toEqual(['u2'])
        expect(info()).toBe('Showing 1 to 1 of 1 rows (filtered from 3 rows)')
        expect(pagination().hidden).toBe(true)
    })

    it('shows the no results label', () => {
        initTables()
        element.emsTable.search('nobody')

        expect(element.querySelector('tbody td').textContent).toBe('No matching rows found')
        expect(element.querySelector('tbody td').colSpan).toBe(5)
        expect(info()).toBe('No rows')
    })

    it('searches formatted values', () => {
        initTables()
        element.emsTable.search('1.5 kb')

        expect(rowIds()).toEqual(['u1'])
    })
})

describe('paging', () => {
    it('navigates with the pagination buttons', () => {
        initTables()
        const buttons = [...pagination().querySelectorAll('button')]

        expect(buttons.map((b) => b.textContent)).toEqual(['Previous', '1', '2', 'Next'])
        expect(buttons[0].disabled).toBe(true)

        pagination().querySelector('[data-ems-table-page="2"]').click()
        expect(rowIds()).toEqual(['u1'])
        expect(info()).toBe('Showing 3 to 3 of 3 rows')
        expect(pagination().querySelector('[aria-current="page"]').textContent).toBe('2')
    })

    it('resets to the first page on a page size change', () => {
        initTables()
        element.emsTable.goTo(2)
        change(element.querySelector('[data-ems-table-page-size]'), '10')

        expect(element.emsTable.state).toMatchObject({ page: 1, size: 10 })
        expect(rowIds()).toEqual(['u3', 'u2', 'u1'])
        expect(pagination().hidden).toBe(true)
    })

    it('clamps out of range pages', () => {
        initTables()
        element.emsTable.goTo(99)

        expect(element.emsTable.state.page).toBe(2)
    })
})

describe('selection', () => {
    it('emits the selection and keeps it across pages', () => {
        initTables()
        const listener = vi.fn()
        element.addEventListener(EVENT_SELECTION, listener)

        change(element.querySelector('[data-ems-table-select][value="u3"]'), true)
        expect(listener.mock.lastCall[0].detail.selection).toEqual(['u3'])

        const selectAll = element.querySelector('[data-ems-table-select-all]')
        expect(selectAll.indeterminate).toBe(true)

        element.emsTable.goTo(2)
        expect(selectAll.checked).toBe(false)
        expect(selectAll.indeterminate).toBe(false)

        element.emsTable.goTo(1)
        expect(element.querySelector('[data-ems-table-select][value="u3"]').checked).toBe(true)
    })

    it('selects all visible rows', () => {
        initTables()
        change(element.querySelector('[data-ems-table-select-all]'), true)

        expect(element.emsTable.selection).toEqual(['u3', 'u2'])

        element.emsTable.clearSelection()
        expect(element.emsTable.selection).toEqual([])
        expect(element.querySelector('[data-ems-table-select-all]').checked).toBe(false)
    })
})

describe('events and lifecycle', () => {
    it('dispatches a draw event', () => {
        const listener = vi.fn()
        document.addEventListener(EVENT_DRAW, listener)
        initTables()
        element.emsTable.goTo(2)
        document.removeEventListener(EVENT_DRAW, listener)

        expect(listener).toHaveBeenCalledTimes(2)
        expect(listener.mock.lastCall[0].detail).toMatchObject({ page: 2, total: 3, pageCount: 2 })
    })

    it('stops listening after destroy', () => {
        initTables()
        const table = element.emsTable
        table.destroy()
        th('name').querySelector('button').click()

        expect(element.emsTable).toBeUndefined()
        expect(table.state.sort).toBe('created')
        expect(initTables()).toHaveLength(1)
    })
})
