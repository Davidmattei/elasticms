import { describe, expect, it } from 'vitest'
import { compareValues, filterRows, pageNumbers, sortRows } from '../src/compare.js'

const rows = [
    { id: 'a', index: 0, sort: ['Charlie', 300], searchText: 'charlie\n300 b' },
    { id: 'b', index: 1, sort: ['alice', 10], searchText: 'alice\n10 b' },
    { id: 'c', index: 2, sort: ['Bob', null], searchText: 'bob' },
    { id: 'd', index: 3, sort: ['file10', 2], searchText: 'file10\n2 b' },
    { id: 'e', index: 4, sort: ['file9', 2], searchText: 'file9\n2 b' }
]

const ids = (list) => list.map((row) => row.id)

describe('compareValues', () => {
    it('puts null last', () => {
        expect(compareValues(null, 1)).toBe(1)
        expect(compareValues(1, null)).toBe(-1)
        expect(compareValues(null, null)).toBe(0)
    })

    it('compares strings naturally and case-insensitively', () => {
        expect(compareValues('file9', 'file10')).toBeLessThan(0)
        expect(compareValues('alice', 'Bob')).toBeLessThan(0)
        expect(compareValues('ABC', 'abc')).toBe(0)
    })

    it('compares numbers', () => {
        expect(compareValues(2, 10)).toBe(-1)
        expect(compareValues(10, 2)).toBe(1)
    })
})

describe('sortRows', () => {
    it('sorts strings like the PHP ArrayDataSource', () => {
        expect(ids(sortRows(rows, 0, 'asc'))).toEqual(['b', 'c', 'a', 'e', 'd'])
        expect(ids(sortRows(rows, 0, 'desc'))).toEqual(['d', 'e', 'a', 'c', 'b'])
    })

    it('keeps ties stable and nulls last ascending', () => {
        expect(ids(sortRows(rows, 1, 'asc'))).toEqual(['d', 'e', 'b', 'a', 'c'])
        expect(ids(sortRows(rows, 1, 'desc'))).toEqual(['c', 'a', 'b', 'd', 'e'])
    })

    it('does not mutate the input', () => {
        sortRows(rows, 0, 'asc')
        expect(ids(rows)).toEqual(['a', 'b', 'c', 'd', 'e'])
    })
})

describe('filterRows', () => {
    it('matches case-insensitively on the trimmed search', () => {
        expect(ids(filterRows(rows, '  ALI '))).toEqual(['b'])
        expect(ids(filterRows(rows, '2 b'))).toEqual(['d', 'e'])
        expect(filterRows(rows, '')).toBe(rows)
    })
})

describe('pageNumbers', () => {
    it('adds ellipses around the current page', () => {
        expect(pageNumbers(1, 1)).toEqual([1])
        expect(pageNumbers(1, 3)).toEqual([1, 2, 3])
        expect(pageNumbers(5, 10)).toEqual([1, null, 4, 5, 6, null, 10])
        expect(pageNumbers(1, 10)).toEqual([1, 2, null, 10])
    })
})
