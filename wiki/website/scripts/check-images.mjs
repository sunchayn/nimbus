/**
 * Fail when a wiki page misses an image, or when an image is not used by any page.
 */
import { existsSync, globSync, readFileSync } from 'node:fs'
import { dirname, resolve } from 'node:path'

const contentDirpath = resolve(import.meta.dirname, '../../content')

const references = findFiles('**/*.md').flatMap((filepath) => findImageReferences(filepath))
const problems = [...findMissingImages(references), ...findUnusedImages(references)]

if (problems.length > 0) {
    throw new Error(`E_IMAGE_CHECK_FAILED: Fix these images.\n${problems.join('\n')}`)
}

function findFiles(pattern) {
    return globSync(pattern, { cwd: contentDirpath }).map((filepath) => resolve(contentDirpath, filepath))
}

function findImageReferences(pageFilepath) {
    const text = readFileSync(pageFilepath, 'utf8')

    // We match Markdown images and also the poster of a video.
    const matches = text.matchAll(/!\[[^\]]*\]\(([^)\s]+)\)|poster="([^"]+)"/g)
    const targets = Array.from(matches, (match) => match[1] ?? match[2])
    const localTargets = targets.filter((target) => !/^https?:/.test(target))

    return localTargets.map((target) => createImageReference(pageFilepath, target))
}

function createImageReference(pageFilepath, target) {
    const imageFilepath = resolve(dirname(pageFilepath), decodeURI(target.split('#')[0]))

    return { imageFilepath: imageFilepath, pageFilepath: pageFilepath, target: target }
}

function findMissingImages(references) {
    return references
        .filter((reference) => !existsSync(reference.imageFilepath))
        .map((reference) => `Missing image: ${reference.pageFilepath} -> ${reference.target}`)
}

function findUnusedImages(references) {
    const usedFilepaths = new Set(references.map((reference) => reference.imageFilepath))

    return findFiles('assets/**/*.{png,jpg,jpeg,gif,webp}')
        .filter((filepath) => !usedFilepaths.has(filepath))
        .map((filepath) => `Unused image: ${filepath}`)
}
