/**
 * Fail when the theme uses a raw size outside the root block of style.css.
 */
import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'

const themeDirpath = resolve(import.meta.dirname, '../.vitepress/theme')
const stylesheets = ['style.css', 'layout.css', 'content.css', 'search.css', 'flow.css']
const rawSizePattern = /(?<![\w.#-])-?\d*\.?\d+(px|rem|em|ch|vh|vw)\b/

const rawSizes = stylesheets.flatMap((filename) => findRawSizes(filename))

if (rawSizes.length > 0) {
    throw new Error(`E_RAW_SIZE: Use a token for these sizes.\n${rawSizes.join('\n')}`)
}

function findRawSizes(filename) {
    const lines = readCheckedCss(filename).split('\n')
    const numberedLines = lines.map((line, index) => ({ number: index + 1, text: line }))

    return numberedLines
        .filter((line) => hasRawSize(line.text))
        .map((line) => `${filename}:${line.number} ${line.text.trim()}`)
}

function readCheckedCss(filename) {
    const css = readFileSync(resolve(themeDirpath, filename), 'utf8')

    return css.replace(/\/\*[\s\S]*?\*\//g, blankBlock).replace(/:root,\n:root\.dark \{[\s\S]*?\n\}/, blankBlock)
}

function blankBlock(block) {
    // Line breaks stay in place, so the reported line numbers stay right.
    return block.replace(/[^\n]/g, '')
}

function hasRawSize(line) {
    if (line.trimStart().startsWith('@media')) {
        return false
    }

    return rawSizePattern.test(line.replace(/var\([^)]*\)/g, ''))
}
