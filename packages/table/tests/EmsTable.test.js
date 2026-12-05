import { readFileSync } from 'node:fs'
import { dirname, resolve } from 'node:path'
import { fileURLToPath } from 'node:url'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { EVENT_DRAW, EVENT_ERROR, EVENT_SELECTION, initTables } from '../src/index.js'

const SNAPSHOT = resolve(
    dirname(fileURLToPath(import.meta.url)),
    '../../../EMS/table-bundle/tests/Resources/snapshots/table.html'
)

let element
let fetchMock

const rowIds = () => [...element.querySelectorAll('tbody tr')].map((tr) => tr.dataset.emsTableRow)
const info = () => element.querySelector('[data-ems-table-info]').textContent
const pagination = () => element.querySelector('[data-ems-table-pagination]')
const th = (key) => element.querySelector(`[data-ems-table-sort="${key}"]`).closest('th')
const params = (call = -1) =>
    Object.fromEntries(new URL(fetchMock.mock.calls.at(call)[0]).searchParams)
const change = (input, value) => {
    if (typeof value === 'boolean') {
        input.checked = value
    } else {
        input.value = value
    }
    input.dispatchEvent(new Event('change', { bubbles: true }))
}

const row = (id) =>
    `<tr data-ems-table-row="${id}"><td class="ems-table-select"><input type="checkbox" value="${id}" data-ems-table-select></td><td>${id}</td></tr>`
const pages = (current, count) =>
    Array.from({ length: count }, (_, i) => i + 1)
        .map((page) =>
            page === current
                ? `<li><button aria-current="page" data-ems-table-page="${page}">${page}</button></li>`
                : `<li><button data-ems-table-page="${page}">${page}</button></li>`
        )
        .join('')

function respond({
    ids = ['u1'],
    page = 1,
    size = 2,
    sort = 'created',
    direction = 'desc',
    search = '',
    pageCount = 1
} = {}) {
    return {
        ok: true,
        status: 200,
        json: async () => ({
            v: 2,
            state: { page, size, sort, direction, search },
            total: 3,
            filtered: ids.length,
            pageCount,
            body: ids.map(row).join(''),
            info: `server info ${page}`,
            pagination: pages(page, pageCount)
        })
    }
}

beforeEach(() => {
    document.body.innerHTML = readFileSync(SNAPSHOT, 'utf8')
    element = document.getElementById('users')
    fetchMock = vi.fn(async () => respond())
    vi.stubGlobal('fetch', fetchMock)
})

afterEach(() => {
    vi.useRealTimers()
    vi.unstubAllGlobals()
})

describe('initTables', () => {
    it('enhances the server rendered table without fetching', () => {
        const row = element.querySelector('tbody tr')
        const [table] = initTables()

        expect(element.emsTable).toBe(table)
        expect(fetchMock).not.toHaveBeenCalled()
        expect(element.querySelector('tbody tr')).toBe(row)
        expect(element.querySelector('[data-ems-table-toolbar]').hidden).toBe(false)
        expect(pagination().hidden).toBe(false)
        expect(rowIds()).toEqual(['u3', 'u2'])
        expect(table.state).toEqual({
            page: 1,
            size: 2,
            sort: 'created',
            direction: 'desc',
            search: ''
        })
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
        const legacy = document.createElement('div')
        legacy.dataset.emsTable = JSON.stringify({ v: 1 })
        document.body.prepend(legacy)

        expect(initTables()).toHaveLength(1)
        expect(error).toHaveBeenCalledOnce()
        error.mockRestore()
    })
})

describe('EmsTable', () => {
    it('sends the token and state and swaps in the response', async () => {
        const [table] = initTables()
        await table.goTo(2)

        expect(fetchMock).toHaveBeenCalledOnce()
        expect(fetchMock.mock.calls[0][0].pathname).toBe('/table/data')
        expect(fetchMock.mock.calls[0][1].headers.Accept).toBe('application/json')
        expect(params()).toEqual({
            token: 'WyJ1c2VycyIsW11d.wWYDMx9oU0JIsvLqcORqXwIqWz2nTOo0YcY5KuAAi3c',
            page: '2',
            size: '2',
            sort: 'created',
            direction: 'desc'
        })
        expect(rowIds()).toEqual(['u1'])
        expect(info()).toBe('server info 1')
        expect(table.state.page).toBe(1)
        expect(pagination().hidden).toBe(true)
    })

    it('sorts ascending first and toggles on the same column', async () => {
        fetchMock.mockImplementation(async (url) => {
            const { sort, direction } = Object.fromEntries(url.searchParams)
            return respond({ sort, direction })
        })
        const [table] = initTables()

        await table.sort('name')
        expect(params()).toMatchObject({ sort: 'name', direction: 'asc', page: '1' })
        expect(th('name').getAttribute('aria-sort')).toBe('ascending')
        expect(th('created').hasAttribute('aria-sort')).toBe(false)

        th('name').querySelector('button').click()
        await vi.waitFor(() => expect(th('name').getAttribute('aria-sort')).toBe('descending'))
        expect(params()).toMatchObject({ sort: 'name', direction: 'desc' })
    })

    it('ignores non sortable columns', async () => {
        const [table] = initTables()
        await table.sort('active')

        expect(fetchMock).not.toHaveBeenCalled()
    })

    it('searches after a debounce and resets to the first page', async () => {
        vi.useFakeTimers()
        initTables()
        const input = element.querySelector('[data-ems-table-search]')

        input.value = 'a'
        input.dispatchEvent(new Event('input'))
        input.value = 'al'
        input.dispatchEvent(new Event('input'))
        expect(fetchMock).not.toHaveBeenCalled()

        await vi.advanceTimersByTimeAsync(250)
        expect(fetchMock).toHaveBeenCalledOnce()
        expect(params()).toMatchObject({ search: 'al', page: '1' })
    })

    it('navigates with the server rendered pagination buttons', async () => {
        fetchMock.mockImplementation(async () => respond({ page: 2, pageCount: 2, ids: ['u1'] }))
        initTables()

        pagination().querySelector('[data-ems-table-page="2"]').click()
        await vi.waitFor(() => expect(rowIds()).toEqual(['u1']))

        expect(params()).toMatchObject({ page: '2' })
        expect(pagination().hidden).toBe(false)
        expect(pagination().querySelector('[aria-current]').textContent).toBe('2')
    })

    it('changes the page size', async () => {
        fetchMock.mockImplementation(async () => respond({ size: 10 }))
        initTables()

        change(element.querySelector('[data-ems-table-page-size]'), '10')
        await vi.waitFor(() => expect(fetchMock).toHaveBeenCalledOnce())

        expect(params()).toMatchObject({ size: '10', page: '1' })
    })

    it('aborts the previous request and ignores its response', async () => {
        let resolveFirst
        fetchMock.mockImplementationOnce(
            (url, { signal }) =>
                new Promise((resolve, reject) => {
                    resolveFirst = () => resolve(respond({ ids: ['stale'] }))
                    signal.addEventListener('abort', () =>
                        reject(new DOMException('Aborted', 'AbortError'))
                    )
                })
        )
        fetchMock.mockImplementationOnce(async () => respond({ ids: ['fresh'] }))
        const [table] = initTables()
        const errors = vi.fn()
        element.addEventListener(EVENT_ERROR, errors)

        const first = table.goTo(2)
        expect(element.querySelector('table').getAttribute('aria-busy')).toBe('true')
        await table.goTo(3)
        resolveFirst()
        await first

        expect(fetchMock.mock.calls[0][1].signal.aborted).toBe(true)
        expect(rowIds()).toEqual(['fresh'])
        expect(errors).not.toHaveBeenCalled()
        expect(element.querySelector('table').hasAttribute('aria-busy')).toBe(false)
    })

    it('dispatches an error event and keeps the rows on failure', async () => {
        const error = vi.spyOn(console, 'error').mockImplementation(() => {})
        fetchMock.mockImplementation(async () => ({ ok: false, status: 403 }))
        const [table] = initTables()
        const listener = vi.fn()
        element.addEventListener(EVENT_ERROR, listener)

        await table.goTo(2)

        expect(listener).toHaveBeenCalledOnce()
        expect(listener.mock.calls[0][0].detail.error.message).toContain('HTTP 403')
        expect(rowIds()).toEqual(['u3', 'u2'])
        expect(element.querySelector('table').hasAttribute('aria-busy')).toBe(false)
        error.mockRestore()
    })

    it('dispatches a draw event with the server counts', async () => {
        const [table] = initTables()
        const listener = vi.fn()
        element.addEventListener(EVENT_DRAW, listener)

        await table.refresh()

        expect(listener).toHaveBeenCalledOnce()
        expect(listener.mock.calls[0][0].detail).toMatchObject({
            table,
            page: 1,
            total: 3,
            filtered: 1,
            pageCount: 1
        })
    })

    it('keeps the selection across requests', async () => {
        fetchMock.mockImplementation(async () => respond({ ids: ['u1', 'u3'] }))
        const [table] = initTables()
        const listener = vi.fn()
        element.addEventListener(EVENT_SELECTION, listener)

        change(element.querySelector('[data-ems-table-select][value="u3"]'), true)
        expect(listener.mock.calls[0][0].detail.selection).toEqual(['u3'])

        await table.goTo(2)
        expect(element.querySelector('[data-ems-table-select][value="u3"]').checked).toBe(true)
        expect(element.querySelector('[data-ems-table-select][value="u1"]').checked).toBe(false)
        expect(element.querySelector('[data-ems-table-select-all]').indeterminate).toBe(true)
    })

    it('selects all visible rows', () => {
        const [table] = initTables()

        change(element.querySelector('[data-ems-table-select-all]'), true)
        expect(table.selection).toEqual(['u3', 'u2'])

        table.clearSelection()
        expect(table.selection).toEqual([])
        expect(element.querySelector('[data-ems-table-select-all]').checked).toBe(false)
    })

    it('stops listening after destroy', () => {
        const [table] = initTables()
        table.destroy()

        th('name').querySelector('button').click()

        expect(fetchMock).not.toHaveBeenCalled()
        expect(element.emsTable).toBeUndefined()
    })
})
