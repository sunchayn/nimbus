import algoliaService from './algolia-service.mjs'
import { indexSettings } from './index-settings.mjs'

const batchSize = 500

/**
 * Replace every record of a search index.
 */
export default async function replaceSearchIndexAction(options) {
    const { indexName, records } = options

    // We fill a temporary index first, so the search never shows a partial one.
    const temporaryIndexName = `${indexName}_tmp`

    await algoliaService.clearIndex({ indexName: temporaryIndexName })
    await algoliaService.copyRules({ destinationIndexName: temporaryIndexName, sourceIndexName: indexName })
    await algoliaService.updateSettings({ indexName: temporaryIndexName, settings: indexSettings })
    await addInBatches(temporaryIndexName, records)

    const { taskID } = await algoliaService.moveIndex({
        destinationIndexName: indexName,
        sourceIndexName: temporaryIndexName,
    })

    await algoliaService.waitForTask({ indexName: temporaryIndexName, taskID: taskID })
}

async function addInBatches(indexName, records) {
    for (let start = 0; start < records.length; start += batchSize) {
        const batch = records.slice(start, start + batchSize)

        await algoliaService.addRecords({ indexName: indexName, records: batch })
    }
}
