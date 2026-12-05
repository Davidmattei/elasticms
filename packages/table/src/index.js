import { EmsTable } from './EmsTable.js'

export { EmsTable, EVENT_DRAW, EVENT_ERROR, EVENT_SELECTION, PAYLOAD_VERSION } from './EmsTable.js'

const SELECTOR = '[data-ems-table]'

export function initTables(root = document) {
    const elements = [...root.querySelectorAll(SELECTOR)]
    if (root instanceof Element && root.matches(SELECTOR)) {
        elements.unshift(root)
    }

    const tables = []
    elements.forEach((element) => {
        if (element.emsTable) {
            return
        }
        try {
            tables.push(new EmsTable(element))
        } catch (error) {
            console.error(error)
        }
    })

    return tables
}
