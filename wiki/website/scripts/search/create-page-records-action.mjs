import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'
import { sections } from '../../.vitepress/navigation.ts'
import { base, pageRoute } from '../../base.mjs'

// A record must stay under the size limit of Algolia.
const maxContentLength = 5000

/**
 * Create the search records of one wiki page.
 */
export default function createPageRecordsAction(options) {
    const { contentDirpath, filepath, markdown } = options

    const env = { path: resolve(contentDirpath, filepath), relativePath: filepath, cleanUrls: true }
    const tokens = markdown.parse(readFileSync(env.path, 'utf8'), env)

    return createRecords(tokens, createPage(filepath))
}

function createPage(filepath) {
    const route = pageRoute(filepath)
        .replace(/(^|\/)index\.md$/, '$1')
        .replace(/\.md$/, '')

    // Records hold paths only, so results open on the host of the wiki.
    return { folder: resolveFolder(route), url: base + route }
}

// The sidebar folder of a page names its group in the results.
function resolveFolder(route) {
    const section = resolveSection(route)
    const link = `/${route}`
    const group = section.items.find((item) => item.items?.some((page) => page.link === link))

    return group?.text ?? section.label
}

function resolveSection(route) {
    const section = sections.slice(1).find((candidate) => hasRoute(candidate, route))

    return section ?? sections[0]
}

function hasRoute(section, route) {
    return section.folders.some((folder) => `/${route}`.startsWith(folder))
}

function createRecords(tokens, page) {
    const records = []
    let hierarchy = createHierarchy(page.folder)
    let anchor = null
    let cells = []

    const addRecord = (type, level, text) => {
        records.push(
            createRecord({
                anchor: anchor,
                hierarchy: hierarchy,
                level: level,
                page: page,
                position: records.length,
                text: text,
                type: type,
            }),
        )
    }

    tokens.forEach((token, index) => {
        if (token.type === 'fence') {
            addRecord('content', 0, truncate(token.content.trim()))

            return
        }

        // The cells of a table row make one record.
        if (token.type === 'tr_close') {
            addRecord('content', 0, truncate(cells.join(' ')))
            cells = []

            return
        }

        const text = token.type === 'inline' ? resolveText(token) : ''

        if (!text) {
            return
        }

        const openingToken = tokens[index - 1]

        if (['td_open', 'th_open'].includes(openingToken?.type)) {
            cells = [...cells, text]

            return
        }

        if (openingToken?.type !== 'heading_open') {
            addRecord('content', 0, truncate(text))

            return
        }

        const level = Number(openingToken.tag.slice(1))

        // The page title links to the top of the page.
        anchor = level === 1 ? null : openingToken.attrGet('id')
        hierarchy = createHeadingHierarchy(hierarchy, level, text)
        addRecord(`lvl${level}`, 100 - level * 10, null)
    })

    return records
}

function createHierarchy(folder) {
    return { lvl0: folder, lvl1: null, lvl2: null, lvl3: null, lvl4: null, lvl5: null, lvl6: null }
}

function createHeadingHierarchy(hierarchy, level, text) {
    const headingHierarchy = { ...hierarchy, [`lvl${level}`]: text }

    for (let deeperLevel = level + 1; deeperLevel <= 6; deeperLevel++) {
        headingHierarchy[`lvl${deeperLevel}`] = null
    }

    return headingHierarchy
}

function createRecord(options) {
    const { anchor, hierarchy, level, page, position, text, type } = options

    const isTitle = type === 'lvl1'
    const trail = isTitle ? hierarchy.lvl1 : createTrail(hierarchy, type)

    return {
        objectID: `${page.url}-${position}`,
        url: anchor ? `${page.url}#${anchor}` : page.url,
        url_without_anchor: page.url,
        anchor: anchor,
        type: type,
        content: isTitle ? page.folder : text,
        hierarchy: { ...hierarchy, lvl1: trail },
        weight: { level: level, position: position },
        lang: 'en-US',
    }
}

// The search window shows lvl1 under a match, so it holds the trail.
function createTrail(hierarchy, type) {
    const headingLevel = Number(type.slice(3)) || 7
    const parents = Object.values(hierarchy).slice(2, headingLevel)

    return [hierarchy.lvl0, hierarchy.lvl1, ...parents].filter(Boolean).join(' > ')
}

function resolveText(token) {
    const parts = (token.children ?? []).map((child) => resolveChildText(child))

    return parts.join('').trim()
}

function resolveChildText(child) {
    if (child.type === 'softbreak') {
        return ' '
    }

    if (['text', 'code_inline'].includes(child.type)) {
        return child.content
    }

    return ''
}

function truncate(text) {
    return text.slice(0, maxContentLength)
}
