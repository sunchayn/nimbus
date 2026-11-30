import tailwindcss from '@tailwindcss/vite';
import { type DefaultTheme, defineConfig } from 'vitepress';
import { base, pageRoute } from '../base.mjs';
import { searchEnv } from '../search-env.mjs';
import { iconStyles } from './icons.ts';
import { nimbusMarkdown } from './markdown.ts';
import { sidebar } from './navigation.ts';

const version = 'v0.9.0-alpha'; // x-release-please-version

const translations = {
    button: {
        buttonText: 'Search the wiki...',
        buttonAriaLabel: 'Search the wiki',
    },
};

const { ALGOLIA_APP_ID, ALGOLIA_SEARCH_KEY, ALGOLIA_INDEX_NAME } = searchEnv();

// Builds without Algolia keys, such as pull requests, use local search.
const search: DefaultTheme.Config['search'] =
    ALGOLIA_APP_ID && ALGOLIA_SEARCH_KEY && ALGOLIA_INDEX_NAME
        ? {
              provider: 'algolia',
              options: {
                  appId: ALGOLIA_APP_ID,
                  apiKey: ALGOLIA_SEARCH_KEY,
                  indexName: ALGOLIA_INDEX_NAME,
                  placeholder: translations.button.buttonText,
                  translations: translations,
              },
          }
        : { provider: 'local', options: { translations: translations } };

export default defineConfig({
    title: 'Nimbus',
    description: 'An in-browser API client for Laravel apps.',
    base: base,
    srcDir: '../content',
    outDir: 'dist',
    rewrites: pageRoute,
    cleanUrls: true,
    lastUpdated: true,
    head: [
        [
            'link',
            {
                rel: 'icon',
                href: `${base}favicon.ico`,
                sizes: '48x48',
            },
        ],
        [
            'link',
            {
                rel: 'icon',
                href: `${base}favicon.svg`,
                type: 'image/svg+xml',
            },
        ],
        [
            'link',
            {
                rel: 'apple-touch-icon',
                href: `${base}apple-touch-icon.png`,
            },
        ],
        ['style', {}, iconStyles],
    ],
    markdown: {
        theme: { light: 'github-light', dark: 'github-dark-default' },
        lineNumbers: true,
        languageLabel: { bash: 'Terminal', text: ' ' },
        config: nimbusMarkdown,
    },
    vite: {
        plugins: [tailwindcss()],
        // Both paths start from the content folder, which Vite uses as its root.
        publicDir: '../website/public',
        server: { fs: { allow: ['../..'] } },
    },
    themeConfig: {
        logo: '/favicon.svg',
        version: version,
        sidebar: sidebar,
        outline: { level: [2, 3], label: 'On this page' },
        docFooter: { prev: 'Previous', next: 'Next' },
        editLink: {
            pattern: 'https://github.com/sunchayn/nimbus/edit/base/wiki/content/:path',
            text: 'Edit this page',
        },
        lastUpdated: { text: 'Last updated', formatOptions: { dateStyle: 'medium' } },
        search: search,
    },
});
