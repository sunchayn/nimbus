/**
 * Replace the Algolia index with one record for every heading and text block of the wiki.
 * @todo apply for algolia `docsearch`.
 */
import { globSync } from 'node:fs'
import { resolve } from 'node:path'
import { createMarkdownRenderer } from 'vitepress'
import { searchEnv } from '../search-env.mjs'
import createPageRecordsAction from './search/create-page-records-action.mjs'
import replaceSearchIndexAction from './search/replace-search-index-action.mjs'

const contentDirpath = resolve(import.meta.dirname, '../../content')
const requiredSettings = ['ALGOLIA_APP_ID', 'ALGOLIA_WRITE_KEY', 'ALGOLIA_INDEX_NAME']
const env = searchEnv()

const missingSettings = requiredSettings.filter((name) => !env[name])

if (missingSettings.length > 0) {
    throw new Error(`E_ALGOLIA_SETTINGS_MISSING: Set ${missingSettings.join(', ')} to sync the search index.`)
}

const markdown = await createMarkdownRenderer(contentDirpath)
const filepaths = globSync('**/*.md', { cwd: contentDirpath }).sort()

const records = filepaths.flatMap((filepath) =>
    createPageRecordsAction({ contentDirpath: contentDirpath, filepath: filepath, markdown: markdown }),
)

await replaceSearchIndexAction({ indexName: env.ALGOLIA_INDEX_NAME, records: records })

console.log(`Synced ${records.length} records from ${filepaths.length} pages to ${env.ALGOLIA_INDEX_NAME}.`)
