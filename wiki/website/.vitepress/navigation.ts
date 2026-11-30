import type { DefaultTheme } from 'vitepress';

export const sections: Section[] = [
    {
        label: 'Guide',
        link: '/',
        folders: ['/', '/guide/'],
        items: [
            { text: 'Introduction', link: '/' },
            { text: 'Release notes', link: '/guide/release-notes' },
            { text: 'Upgrade guide', link: '/guide/upgrade-guide' },
            group(
                'Get started',
                [
                    { text: 'Installation', link: '/guide/get-started/installation' },
                    {
                        text: 'Your first request',
                        link: '/guide/get-started/your-first-request',
                    },
                    { text: 'Interface tour', link: '/guide/get-started/interface-tour' },
                ],
                false,
            ),
            group('Send requests', [
                { text: 'Request builder', link: '/guide/send-requests/request-builder' },
                {
                    text: 'Schema and auto-fill',
                    link: '/guide/send-requests/schema-and-auto-fill',
                },
                {
                    text: 'Value generators and variables',
                    link: '/guide/send-requests/value-generators-and-variables',
                },
                { text: 'Authentication', link: '/guide/send-requests/authentication' },
                { text: 'Environments', link: '/guide/send-requests/environments' },
                { text: 'Global headers', link: '/guide/send-requests/global-headers' },
            ]),
            group('Read responses', [
                {
                    text: 'Response viewer',
                    link: '/guide/read-responses/response-viewer',
                },
                { text: 'History', link: '/guide/read-responses/history' },
                { text: 'Insight', link: '/guide/read-responses/insight' },
            ]),
            group('Test safely', [
                { text: 'Transaction mode', link: '/guide/test-safely/transaction-mode' },
                { text: 'Time travel', link: '/guide/test-safely/time-travel' },
                { text: 'Sandbox mode', link: '/guide/test-safely/sandbox-mode' },
                { text: 'Rate limits', link: '/guide/test-safely/rate-limits' },
            ]),
            group('Organize and share', [
                { text: 'Workspaces', link: '/guide/organize-and-share/workspaces' },
                {
                    text: 'Sharing and export',
                    link: '/guide/organize-and-share/sharing-and-export',
                },
                { text: 'OpenAPI', link: '/guide/organize-and-share/openapi' },
                {
                    text: 'Routes snapshot',
                    link: '/guide/organize-and-share/routes-snapshot',
                },
                { text: 'Toolbox', link: '/guide/organize-and-share/toolbox' },
                { text: 'MCP server', link: '/guide/organize-and-share/mcp-server' },
                {
                    text: 'Command palette and themes',
                    link: '/guide/organize-and-share/command-palette-and-themes',
                },
            ]),
            group('Configuration', [
                { text: 'Options', link: '/guide/configuration/options' },
                {
                    text: 'Multiple applications',
                    link: '/guide/configuration/multiple-applications',
                },
                {
                    text: 'Artisan commands',
                    link: '/guide/configuration/artisan-commands',
                },
            ]),
            group('Concepts', [
                {
                    text: 'How routes are read',
                    link: '/guide/concepts/how-routes-are-read',
                },
                {
                    text: 'How requests are relayed',
                    link: '/guide/concepts/how-requests-are-relayed',
                },
            ]),
        ],
    },
    {
        label: 'Help',
        link: '/troubleshooting/',
        folders: ['/troubleshooting/'],
        items: [
            { text: 'Start here', link: '/troubleshooting/' },
            {
                text: 'Single-threaded servers',
                link: '/troubleshooting/single-threaded-servers',
            },
            {
                text: 'Common problems',
                link: '/troubleshooting/common-problems',
            },
        ],
    },
    {
        label: 'Contribute',
        link: '/contributing/',
        folders: ['/contributing/'],
        items: [
            { text: 'Overview', link: '/contributing/' },
            { text: 'Local setup', link: '/contributing/local-setup' },
            { text: 'Commands', link: '/contributing/commands' },
            group('How Nimbus works', [
                {
                    text: 'Route extraction',
                    link: '/contributing/how-nimbus-works/route-extraction',
                },
                {
                    text: 'Schema building',
                    link: '/contributing/how-nimbus-works/schema-building',
                },
                {
                    text: 'Request relay',
                    link: '/contributing/how-nimbus-works/request-relay',
                },
                {
                    text: 'Routes snapshot',
                    link: '/contributing/how-nimbus-works/routes-snapshot',
                },
                {
                    text: 'Module boundaries',
                    link: '/contributing/how-nimbus-works/module-boundaries',
                },
            ]),
            group('Standards', [
                {
                    text: 'Commits and pull requests',
                    link: '/contributing/standards/commits-and-pull-requests',
                },
                { text: 'PHP', link: '/contributing/standards/php' },
                { text: 'Frontend', link: '/contributing/standards/frontend' },
                { text: 'Tests', link: '/contributing/standards/tests' },
                { text: 'Comments', link: '/contributing/standards/comments' },
                {
                    text: 'PHP and Laravel support',
                    link: '/contributing/standards/php-and-laravel-support',
                },
                {
                    text: 'Design system',
                    link: '/contributing/standards/design-system',
                },
            ]),
            group('Tooling', [
                {
                    text: 'Working with AI agents',
                    link: '/contributing/tooling/working-with-ai-agents',
                },
                {
                    text: 'Editing these docs',
                    link: '/contributing/tooling/editing-these-docs',
                },
            ]),
        ],
    },
];

/**
 * The sidebar of each section, keyed by folder.
 * VitePress picks the longest folder that starts the page path.
 */
export const sidebar: DefaultTheme.SidebarMulti = Object.fromEntries(
    sections.flatMap(section => section.folders.map(folder => [folder, section.items])),
);

/**
 * A top level section of the wiki with its own sidebar.
 */
export interface Section {
    label: string;
    link: string;
    folders: string[];
    items: DefaultTheme.SidebarItem[];
}

function group(
    text: string,
    items: DefaultTheme.SidebarItem[],
    collapsed = true,
): DefaultTheme.SidebarItem {
    return { text: text, collapsed: collapsed, items: items };
}
