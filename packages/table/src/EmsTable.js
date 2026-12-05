export const PAYLOAD_VERSION = 2
export const EVENT_DRAW = 'ems-table:draw'
export const EVENT_SELECTION = 'ems-table:selection'
export const EVENT_ERROR = 'ems-table:error'

const SEARCH_DEBOUNCE = 250

export class EmsTable {
    #element
    #url
    #token
    #state
    #selection = new Set()
    #listeners = new AbortController()
    #request = null
    #searchTimer = null
    #refs

    constructor(element) {
        const payload = JSON.parse(element.dataset.emsTable ?? 'null')
        if (payload?.v !== PAYLOAD_VERSION) {
            throw new Error(
                `Unsupported ems-table payload version "${payload?.v}" for #${element.id}`
            )
        }

        this.#element = element
        this.#url = payload.url
        this.#token = payload.token
        this.#state = { ...payload.state }
        this.#refs = {
            table: element.querySelector('table'),
            tbody: element.querySelector('tbody'),
            info: element.querySelector('[data-ems-table-info]'),
            toolbar: element.querySelector('[data-ems-table-toolbar]'),
            search: element.querySelector('[data-ems-table-search]'),
            pageSize: element.querySelector('[data-ems-table-page-size]'),
            pagination: element.querySelector('[data-ems-table-pagination]'),
            selectAll: element.querySelector('[data-ems-table-select-all]')
        }

        this.#bind()
        if (this.#refs.toolbar) {
            this.#refs.toolbar.hidden = false
        }
        this.#syncPagination()
        this.#syncCheckboxes()
        element.emsTable = this
    }

    get element() {
        return this.#element
    }

    get state() {
        return { ...this.#state }
    }

    get selection() {
        return [...this.#selection]
    }

    get rows() {
        return [...this.#refs.tbody.querySelectorAll('[data-ems-table-row]')].map(
            (tr) => tr.dataset.emsTableRow
        )
    }

    goTo(page) {
        return this.#update({ page: Number(page) })
    }

    setPageSize(size) {
        return this.#update({ size: Number(size), page: 1 })
    }

    search(query) {
        clearTimeout(this.#searchTimer)
        if (this.#refs.search && this.#refs.search.value !== query) {
            this.#refs.search.value = query
        }

        return this.#update({ search: query, page: 1 })
    }

    sort(key, direction = null) {
        const buttons = [...this.#element.querySelectorAll('[data-ems-table-sort]')]
        if (!buttons.some((button) => button.dataset.emsTableSort === key)) {
            return Promise.resolve()
        }
        if (direction === null) {
            direction = this.#state.sort === key && this.#state.direction === 'asc' ? 'desc' : 'asc'
        }

        return this.#update({ sort: key, direction, page: 1 })
    }

    refresh() {
        return this.#load()
    }

    select(ids, selected = true) {
        ids.forEach((id) => (selected ? this.#selection.add(id) : this.#selection.delete(id)))
        this.#syncCheckboxes()
        this.#dispatch(EVENT_SELECTION, { selection: this.selection })
    }

    clearSelection() {
        this.select(this.selection, false)
    }

    destroy() {
        this.#listeners.abort()
        this.#request?.abort()
        clearTimeout(this.#searchTimer)
        delete this.#element.emsTable
    }

    #update(changes) {
        Object.assign(this.#state, changes)

        return this.#load()
    }

    async #load() {
        this.#request?.abort()
        const request = new AbortController()
        this.#request = request

        const url = new URL(this.#url, window.location.href)
        Object.entries({ token: this.#token, ...this.#state }).forEach(([key, value]) => {
            if (value !== null && value !== '') {
                url.searchParams.set(key, String(value))
            }
        })

        this.#refs.table.setAttribute('aria-busy', 'true')
        try {
            const response = await fetch(url, {
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                credentials: 'same-origin',
                signal: request.signal
            })
            if (!response.ok) {
                throw new Error(`ems-table #${this.#element.id}: HTTP ${response.status}`)
            }
            const data = await response.json()
            if (!request.signal.aborted) {
                this.#render(data)
            }
        } catch (error) {
            if (!request.signal.aborted) {
                console.error(error)
                this.#dispatch(EVENT_ERROR, { error })
            }
        } finally {
            if (this.#request === request) {
                this.#request = null
                this.#refs.table.removeAttribute('aria-busy')
            }
        }
    }

    #render(data) {
        this.#state = { ...data.state }
        this.#refs.tbody.innerHTML = data.body
        if (this.#refs.info) {
            this.#refs.info.textContent = data.info
        }
        const pages = this.#refs.pagination?.querySelector('ul')
        if (pages) {
            pages.innerHTML = data.pagination
        }
        if (this.#refs.pageSize) {
            this.#refs.pageSize.value = String(this.#state.size)
        }
        this.#element.querySelectorAll('[data-ems-table-sort]').forEach((button) => {
            const th = button.closest('th')
            if (button.dataset.emsTableSort === this.#state.sort) {
                th.setAttribute(
                    'aria-sort',
                    this.#state.direction === 'asc' ? 'ascending' : 'descending'
                )
            } else {
                th.removeAttribute('aria-sort')
            }
        })
        this.#syncPagination()
        this.#syncCheckboxes()
        this.#dispatch(EVENT_DRAW, {
            ...this.state,
            total: data.total,
            filtered: data.filtered,
            pageCount: data.pageCount
        })
    }

    #bind() {
        const signal = this.#listeners.signal

        this.#element.addEventListener(
            'click',
            (event) => {
                const sortButton = event.target.closest('[data-ems-table-sort]')
                if (sortButton && this.#element.contains(sortButton)) {
                    this.sort(sortButton.dataset.emsTableSort)
                    return
                }
                const pageButton = event.target.closest('[data-ems-table-page]')
                if (pageButton && this.#element.contains(pageButton)) {
                    this.goTo(pageButton.dataset.emsTablePage)
                }
            },
            { signal }
        )

        this.#element.addEventListener(
            'change',
            (event) => {
                const target = event.target
                if (target.matches('[data-ems-table-select]')) {
                    this.select([target.value], target.checked)
                } else if (target.matches('[data-ems-table-select-all]')) {
                    this.select(this.rows, target.checked)
                } else if (target.matches('[data-ems-table-page-size]')) {
                    this.setPageSize(target.value)
                }
            },
            { signal }
        )

        this.#refs.search?.addEventListener(
            'input',
            (event) => {
                clearTimeout(this.#searchTimer)
                this.#searchTimer = setTimeout(
                    () => this.search(event.target.value),
                    SEARCH_DEBOUNCE
                )
            },
            { signal }
        )
    }

    #syncPagination() {
        const nav = this.#refs.pagination
        if (nav) {
            nav.hidden = !nav.querySelector('[data-ems-table-page]:not([aria-current])')
        }
    }

    #syncCheckboxes() {
        const checkboxes = [...this.#refs.tbody.querySelectorAll('[data-ems-table-select]')]
        checkboxes.forEach((checkbox) => (checkbox.checked = this.#selection.has(checkbox.value)))
        if (this.#refs.selectAll) {
            const checked = checkboxes.filter((checkbox) => checkbox.checked).length
            this.#refs.selectAll.checked = checked > 0 && checked === checkboxes.length
            this.#refs.selectAll.indeterminate = checked > 0 && checked < checkboxes.length
            this.#refs.selectAll.disabled = checkboxes.length === 0
        }
    }

    #dispatch(type, detail) {
        this.#element.dispatchEvent(
            new CustomEvent(type, { bubbles: true, detail: { table: this, ...detail } })
        )
    }
}
