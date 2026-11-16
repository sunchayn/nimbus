import { createRequire } from 'node:module';

const { icons } = createRequire(import.meta.url)(
    '@iconify-json/hugeicons/icons.json',
) as IconSet;

const used = {
    folder: 'folder-01',
    'folder-open': 'folder-open',
    copy: 'copy-01',
    edit: 'pencil-edit-02',
    github: 'github',
    sun: 'sun-03',
    moon: 'moon-02',
    chevron: 'arrow-right-01',
    play: 'play',
    'no-results': 'search-remove',
    install: 'download-04',
    wand: 'magic-wand-01',
    environment: 'globe-02',
    command: 'command',
    agent: 'robot-01',
    enter: 'arrow-move-down-left',
};

/**
 * The CSS variables that hold each icon, which the theme uses as a mask.
 */
export const iconStyles = `:root{${Object.entries(used)
    .map(([alias, name]) => `--icon-${alias}:${toUrl(name)}`)
    .join(';')}}`;

interface IconSet {
    icons: Record<string, { body: string }>;
}

function toUrl(name: string): string {
    const icon = icons[name];

    if (!icon) {
        throw new Error(`E_ICON_NOT_FOUND: Hugeicons has no icon named ${name}`);
    }

    const svg = `<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24'>${icon.body.replaceAll('"', "'")}</svg>`;

    return `url("data:image/svg+xml,${encodeURIComponent(svg)}")`;
}
