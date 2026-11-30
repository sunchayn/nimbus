<?php

declare(strict_types=1);

namespace Sunchayn\Nimbus\Mcp\Magic\Tools;

use Mcp\Schema\Tool;
use Sunchayn\Nimbus\Mcp\NimbusTool;
use Sunchayn\Nimbus\Modules\Mcp\Actions\DecryptValueAction;

class DecryptValueTool extends NimbusTool
{
    public function __construct(
        private readonly DecryptValueAction $decryptValueAction,
    ) {}

    public function definition(): Tool
    {
        return self::defineTool(
            name: 'nimbus_decrypt_value',
            description: 'Decrypts a value encrypted by this application, such as a cookie from a response, with the application key. A URL encoded value is accepted.',
            properties: [
                'value' => self::stringProperty('The encrypted value.'),
                'kind' => self::stringProperty(
                    description: '`cookie` for an encrypted cookie, `payload` for a value made by `encrypt()`.',
                    enum: DecryptValueAction::KINDS,
                ),
                'name' => self::stringProperty('The cookie name. Nimbus uses it to check and remove the prefix of a `cookie` value.'),
            ],
            required: ['value'],
            annotations: self::readOnly(),
        );
    }

    protected function handle(array $arguments): array
    {
        $valueDecryptionResult = $this->decryptValueAction->execute(
            value: (string) $arguments['value'],
            kind: (string) ($arguments['kind'] ?? 'cookie'),
            name: self::readOptionalString(arguments: $arguments, key: 'name'),
        );

        return [
            'kind' => $valueDecryptionResult->kind,
            'value' => $valueDecryptionResult->value,
        ];
    }
}
