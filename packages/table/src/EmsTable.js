import { filterRows, pageNumbers, sortRows } from './compare.js'

export const PAYLOAD_VERSION = 1
export const EVENT_DRAW = 'ems-table:draw'
export const EVENT_SELECTION = 'ems-table:selection'

const SEARCH_DEBOUNCE = 200

export class EmsTable {
    #element
    #payload
    #rows
    #state
    #selection = new Set()
    #abort = new AbortController()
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
        this.#payload = payload
        this.#rows = payload.rows.map((row, index) => ({
            ...row,
            index,
            searchText: row.search.toLowerCase()
        }))
        this.#state = {
            page: 1,
            size: payload.pageSize,
            sort: payload.sort.key,
            direction: payload.sort.direction,
            search: ''
        }
        this.#refs = {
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
        element.emsTable = this
        this.#draw(!this.#refs.tbody.querySelector('[data-ems-table-row]'))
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
        return this.#filtered().map((row) => row.id)
    }

    goTo(page) {
        this.#state.page = page
        this.draw()
    }

    setPageSize(size) {
        this.#state.size = Math.max(1, Number(size))
        this.#state.page = 1
        if (this.#refs.pageSize) {
            this.#refs.pageSize.value = String(this.#state.size)
        }
        this.draw()
    }

    search(query) {
        this.#state.search = query
        this.#state.page = 1
        if (this.#refs.search && this.#refs.search.value !== query) {
            this.#refs.search.value = query
        }
        this.draw()
    }

    sort(key, direction = null) {
        const column = this.#payload.columns.find((c) => c.key === key && c.sortable)
        if (!column) {
            return
        }
        if (direction === null) {
            direction = this.#state.sort === key && this.#state.direction === 'asc' ? 'desc' : 'asc'
        }
        this.#state.sort = key
        this.#state.direction = direction
        this.#state.page = 1
        this.draw()
    }

    select(ids, selected = true) {
        ids.forEach((id) => (selected ? this.#selection.add(id) : this.#selection.delete(id)))
        this.#syncCheckboxes()
        this.#dispatchSelection()
    }

    clearSelection() {
        this.#selection.clear()
        this.#syncCheckboxes()
        this.#dispatchSelection()
    }

    destroy() {
        this.#abort.abort()
        clearTimeout(this.#searchTimer)
        delete this.#element.emsTable
    }

    draw() {
        this.#draw(true)
    }

    #draw(renderBody) {
        const filtered = this.#filtered()
        const pageCount = Math.max(1, Math.ceil(filtered.length / this.#state.size))
        this.#state.page = Math.min(Math.max(1, this.#state.page), pageCount)
        const offset = (this.#state.page - 1) * this.#state.size
        const pageRows = filtered.slice(offset, offset + this.#state.size)

        if (renderBody) {
            this.#renderBody(pageRows)
        }
        this.#renderSortState()
        this.#renderInfo(offset, pageRows.length, filtered.length)
        this.#renderPagination(pageCount)
        this.#syncCheckboxes()

        this.#element.dispatchEvent(
            new CustomEvent(EVENT_DRAW, {
                bubbles: true,
                detail: { table: this, ...this.state, total: filtered.length, pageCount }
            })
        )
    }

    #filtered() {
        const filtered = filterRows(this.#rows, this.#state.search)
        const columnIndex = this.#payload.columns.findIndex((c) => c.key === this.#state.sort)

        return columnIndex < 0 ? filtered : sortRows(filtered, columnIndex, this.#state.direction)
    }

    #bind() {
        const signal = this.#abort.signal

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
                    this.goTo(Number(pageButton.dataset.emsTablePage))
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
                    this.select(this.#visibleIds(), target.checked)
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

    #renderBody(pageRows) {
        const tbody = this.#refs.tbody
        const columns = this.#payload.columns
        const fragment = document.createDocumentFragment()

        pageRows.forEach((row) => {
            const tr = document.createElement('tr')
            tr.dataset.emsTableRow = row.id
            if (this.#payload.selectable) {
                const td = document.createElement('td')
                td.className = 'ems-table-select'
                const checkbox = document.createElement('input')
                checkbox.type = 'checkbox'
                checkbox.className = 'form-check-input'
                checkbox.value = row.id
                checkbox.setAttribute('aria-label', this.#payload.labels.select_row)
                checkbox.dataset.emsTableSelect = ''
                td.append(checkbox)
                tr.append(td)
            }
            row.cells.forEach((html, index) => {
                const td = document.createElement('td')
                if (columns[index].class) {
                    td.className = columns[index].class
                }
                td.innerHTML = html
                tr.append(td)
            })
            fragment.append(tr)
        })

        if (pageRows.length === 0) {
            const tr = document.createElement('tr')
            tr.className = 'ems-table-empty'
            const td = document.createElement('td')
            td.colSpan = columns.length + (this.#payload.selectable ? 1 : 0)
            td.className = 'text-center text-body-secondary'
            td.textContent =
                this.#state.search.trim() === ''
                    ? this.#payload.labels.info_empty
                    : this.#payload.labels.no_results
            tr.append(td)
            fragment.append(tr)
        }

        tbody.replaceChildren(fragment)
    }

    #renderSortState() {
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
    }

    #renderInfo(offset, count, total) {
        if (!this.#refs.info) {
            return
        }
        const labels = this.#payload.labels
        if (total === 0) {
            this.#refs.info.textContent = labels.info_empty
            return
        }
        let info = format(labels.info, { from: offset + 1, to: offset + count, total })
        if (total !== this.#rows.length) {
            info += ' ' + format(labels.info_filtered, { max: this.#rows.length })
        }
        this.#refs.info.textContent = info
    }

    #renderPagination(pageCount) {
        const nav = this.#refs.pagination
        if (!nav) {
            return
        }
        nav.hidden = pageCount <= 1
        const list = nav.querySelector('ul') ?? nav
        const labels = this.#payload.labels
        const current = this.#state.page
        const items = [
            pageItem(labels.previous, current - 1, { disabled: current === 1 }),
            ...pageNumbers(current, pageCount).map((page) =>
                page === null
                    ? pageItem('…', null, { disabled: true })
                    : pageItem(String(page), page, { active: page === current })
            ),
            pageItem(labels.next, current + 1, { disabled: current === pageCount })
        ]
        list.replaceChildren(...items)
    }

    #visibleIds() {
        return [...this.#refs.tbody.querySelectorAll('[data-ems-table-select]')].map((c) => c.value)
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

    #dispatchSelection() {
        this.#element.dispatchEvent(
            new CustomEvent(EVENT_SELECTION, {
                bubbles: true,
                detail: { table: this, selection: this.selection }
            })
        )
    }
}

function format(template, values) {
    return template.replace(/\{(\w+)\}/g, (match, key) =>
        key in values ? String(values[key]) : match
    )
}

function pageItem(label, page, { active = false, disabled = false } = {}) {
    const li = document.createElement('li')
    li.className = 'page-item' + (active ? ' active' : '') + (disabled ? ' disabled' : '')
    const button = document.createElement('button')
    button.type = 'button'
    button.className = 'page-link'
    button.textContent = label
    if (active) {
        button.setAttribute('aria-current', 'page')
    }
    if (disabled) {
        button.disabled = true
    } else if (page !== null) {
        button.dataset.emsTablePage = String(page)
    }
    li.append(button)

    return li
}
