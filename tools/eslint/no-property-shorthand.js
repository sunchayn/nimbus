/**
 * Reports a shorthand property in an object literal, such as `{ key }`.
 * The built-in `object-shorthand` rule would also rewrite every method.
 */
export default {
    meta: {
        type: 'suggestion',
        fixable: 'code',
        schema: [],
        messages: { shorthand: 'Write `{{name}}: {{name}}`.' },
    },
    create(context) {
        const visitor = {
            'ObjectExpression > Property[shorthand=true]'(node) {
                const name = node.key.name;

                context.report({
                    node,
                    messageId: 'shorthand',
                    data: { name },
                    fix: fixer => fixer.replaceText(node, `${name}: ${name}`),
                });
            },
        };

        return visitor;
    },
};
