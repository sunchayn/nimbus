import { type Section, sections } from '../navigation';

export const pagePath = (relativePath: string): string =>
    `/${relativePath.replace(/(^|\/)index\.md$/, '$1').replace(/\.md$/, '')}`;

/**
 * Resolve the section of a page.
 */
export const currentSection = (relativePath: string): Section => {
    const path = pagePath(relativePath);

    // The guide owns the root, so it also takes pages that match nothing else.
    return (
        sections
            .slice(1)
            .find(section => section.folders.some(folder => path.startsWith(folder))) ??
        sections[0]
    );
};
