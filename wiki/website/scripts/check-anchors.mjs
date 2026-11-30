/**
 * Fail when a link in the built site points to a heading that does not exist.
 */
import { globSync, readFileSync } from 'node:fs'
import { resolve } from 'node:path'
import { base } from '../base.mjs'

const distDirpath = resolve(import.meta.dirname, '../dist')

// VitePress reports dead pages itself, so we only check the anchors here.
const pages = readPages()
const brokenLinks = [...pages.keys()].flatMap((route) => findBrokenLinks(route))

if (brokenLinks.length > 0) {
    throw new Error(`E_BROKEN_ANCHOR: These links point to a missing heading.\n${brokenLinks.join('\n')}`)
}

function readPages() {
    const filepaths = globSync('**/*.html', { cwd: distDirpath })

    return new Map(
        filepaths.map((filepath) => [toRoute(filepath), readFileSync(resolve(distDirpath, filepath), 'utf8')]),
    )
}

function toRoute(filepath) {
    return filepath.replace(/(^|\/)index\.html$/, '$1').replace(/\.html$/, '')
}

function findBrokenLinks(route) {
    const matches = pages.get(route).matchAll(/href="([^"]*#[^"]+)"/g)
    const links = Array.from(matches, (match) => match[1])

    return links.filter((link) => isBrokenLink(link, route)).map((link) => `${route || 'index'} -> ${link}`)
}

function isBrokenLink(link, route) {
    const isExternal = /^[a-z]+:/i.test(link)

    if (isExternal) {
        return false
    }

    const [path, anchor] = link.split('#')
    const targetRoute = path.startsWith(base) ? path.slice(base.length) : path || route
    const heading = `id="${decodeURIComponent(anchor)}"`

    return !pages.get(targetRoute)?.includes(heading)
}
