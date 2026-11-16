/**
 * The path the wiki is served under.
 *
 * @type {`/${string}/`}
 */
export const base = '/docs/'

/**
 * Resolve the path of a page in the built site.
 *
 * @param {string} file
 */
export const pageRoute = (file) => {
    // URLs drop the sidebar position, and the introduction is the home page.
    return file.replace(/(^|\/)\d+-/g, '$1').replace(/^guide\/index\.md$/, 'index.md')
}
