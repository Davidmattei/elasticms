import { EVENT_DRAW, initTables } from '@elasticms/table'
import '@elasticms/table/table.css'
import Core from '../core'

export default class EmsTable {
    load(target) {
        initTables(target).forEach((table) => {
            table.element.addEventListener(EVENT_DRAW, () =>
                Core.load(table.element.querySelector('tbody'))
            )
        })
    }
}
