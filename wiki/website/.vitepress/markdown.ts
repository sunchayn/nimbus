import { readFileSync } from 'node:fs';
import { dirname, resolve } from 'node:path';
import type { MarkdownRenderer } from 'vitepress';

/**
 * Adjust how the wiki renders images, inline code, code blocks and tables.
 */
export function nimbusMarkdown(md: MarkdownRenderer): void {
    // Screenshots are captured at twice their size, so we halve the width.
    const renderImage = findRuleOrFail(md, 'image');

    md.renderer.rules.image = (tokens, index, options, env, self) => {
        const source = decodeURI(tokens[index].attrGet('src') ?? '');

        if (source.endsWith('.png') && !source.includes('://')) {
            // The width sits at byte 16 of every PNG file.
            const width = readFileSync(resolve(dirname(env.path), source)).readUInt32BE(
                16,
            );

            tokens[index].attrSet('width', String(Math.round(width / 2)));
        }

        return renderImage(tokens, index, options, env, self);
    };

    // We keep Vue away from inline code, so {{ name }} shows as text.
    const renderCode = findRuleOrFail(md, 'code_inline');

    md.renderer.rules.code_inline = (tokens, index, options, env, self) => {
        tokens[index].attrSet('v-pre', '');

        return renderCode(tokens, index, options, env, self);
    };

    const renderFence = findRuleOrFail(md, 'fence');

    md.renderer.rules.fence = (tokens, index, options, env, self) => {
        // A block without a language is text. Text and bash hide line numbers.
        tokens[index].info = (tokens[index].info || 'text').replace(
            /^(bash|text)(?!:)/,
            '$1:no-line-numbers',
        );

        return renderFence(tokens, index, options, env, self);
    };

    // The wrapper draws the rounded border and scrolls on narrow screens.
    md.renderer.rules.table_open = () =>
        '<div class="table-frame"><table tabindex="0">\n';
    md.renderer.rules.table_close = () => '</table></div>\n';
}

type RenderRule = NonNullable<MarkdownRenderer['renderer']['rules'][string]>;

function findRuleOrFail(md: MarkdownRenderer, name: string): RenderRule {
    const rule = md.renderer.rules[name];

    if (!rule) {
        throw new Error(`E_MARKDOWN_RULE_NOT_FOUND: Markdown has no ${name} rule`);
    }

    return rule;
}
