const collator = new Intl.Collator(undefined, { numeric: true, sensitivity: 'base' })

export function compareValues(a, b) {
    const aNull = a === null || a === undefined
    const bNull = b === null || b === undefined
    if (aNull || bNull) {
        return Number(aNull) - Number(bNull)
    }
    if (typeof a === 'string' || typeof b === 'string') {
        return collator.compare(String(a), String(b))
    }

    return Math.sign(a - b)
}

export function sortRows(rows, columnIndex, direction) {
    const factor = direction === 'desc' ? -1 : 1

    return [...rows].sort(
        (a, b) =>
            factor * compareValues(a.sort[columnIndex], b.sort[columnIndex]) || a.index - b.index
    )
}

export function filterRows(rows, search) {
    const needle = search.trim().toLowerCase()
    if (needle === '') {
        return rows
    }

    return rows.filter((row) => row.searchText.includes(needle))
}

export function pageNumbers(current, count) {
    const pages = new Set([1, count, current - 1, current, current + 1])
    const sorted = [...pages].filter((page) => page >= 1 && page <= count).sort((a, b) => a - b)
    const result = []
    sorted.forEach((page, index) => {
        if (index > 0 && page - sorted[index - 1] > 1) {
            result.push(null)
        }
        result.push(page)
    })

    return result
}
