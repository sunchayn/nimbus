import { searchEnv } from '../../search-env.mjs'

const maxTaskAttempts = 120
const env = searchEnv()

const algoliaService = {
    addRecords: addRecords,
    clearIndex: clearIndex,
    copyRules: copyRules,
    moveIndex: moveIndex,
    updateSettings: updateSettings,
    waitForTask: waitForTask,
}

export default algoliaService

async function addRecords(options) {
    const { indexName, records } = options

    const requests = records.map((record) => ({ action: 'addObject', body: record }))

    return sendRequest({ body: { requests: requests }, method: 'POST', path: createPath(indexName, 'batch') })
}

async function clearIndex(options) {
    const { indexName } = options

    return sendRequest({ method: 'POST', path: createPath(indexName, 'clear') })
}

async function copyRules(options) {
    const { destinationIndexName, sourceIndexName } = options

    // We copy the dashboard rules and synonyms. A new index returns a 404.
    return sendRequest({
        allowedStatuses: [404],
        body: { operation: 'copy', destination: destinationIndexName, scope: ['rules', 'synonyms'] },
        method: 'POST',
        path: createPath(sourceIndexName, 'operation'),
    })
}

async function moveIndex(options) {
    const { destinationIndexName, sourceIndexName } = options

    return sendRequest({
        body: { operation: 'move', destination: destinationIndexName },
        method: 'POST',
        path: createPath(sourceIndexName, 'operation'),
    })
}

async function updateSettings(options) {
    const { indexName, settings } = options

    return sendRequest({ body: settings, method: 'PUT', path: createPath(indexName, 'settings') })
}

async function waitForTask(options) {
    const { indexName, taskID } = options

    for (let attempt = 0; attempt < maxTaskAttempts; attempt++) {
        const task = await sendRequest({ method: 'GET', path: createPath(indexName, `task/${taskID}`) })

        if (task.status === 'published') {
            return
        }

        await new Promise((resolve) => setTimeout(resolve, 1000))
    }

    throw new Error(`E_ALGOLIA_TASK_TIMEOUT: Algolia task ${taskID} did not finish in time.`)
}

function createPath(indexName, operation) {
    return `${encodeURIComponent(indexName)}/${operation}`
}

async function sendRequest(options) {
    const { allowedStatuses = [], body, method, path } = options

    const response = await fetch(`https://${env.ALGOLIA_APP_ID}.algolia.net/1/indexes/${path}`, {
        method: method,
        headers: {
            'X-Algolia-Application-Id': env.ALGOLIA_APP_ID,
            'X-Algolia-API-Key': env.ALGOLIA_WRITE_KEY,
            'Content-Type': 'application/json',
        },
        body: body && JSON.stringify(body),
    })

    if (!response.ok && !allowedStatuses.includes(response.status)) {
        const detail = await response.text()

        throw new Error(`E_ALGOLIA_REQUEST_FAILED: ${method} ${path} returned ${response.status}. ${detail}`)
    }

    return response.json()
}
