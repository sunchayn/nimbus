const headingLevels = [0, 1, 2, 3, 4, 5, 6]
const searchableHeadings = headingLevels.map((level) => `unordered(hierarchy.lvl${level})`)

export const indexSettings = {
    searchableAttributes: [...searchableHeadings, 'content'],
    attributesForFaceting: ['type', 'lang'],
    attributesToRetrieve: ['hierarchy', 'content', 'anchor', 'url', 'url_without_anchor', 'type'],
    attributesToHighlight: ['hierarchy', 'content'],
    attributesToSnippet: ['content:12'],
    camelCaseAttributes: ['hierarchy', 'content'],
    attributeForDistinct: 'url',
    distinct: true,
    customRanking: ['desc(weight.level)', 'asc(weight.position)'],
    minWordSizefor1Typo: 3,
    minWordSizefor2Typos: 7,
    allowTyposOnNumericTokens: false,
}
