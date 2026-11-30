<?php

declare(strict_types=1);

namespace Sunchayn\Nimbus\Modules\Mcp\Actions;

use Sunchayn\Nimbus\Modules\Magic\Toolbox\Actions\DecryptValueAction as DecryptToolboxValueAction;
use Sunchayn\Nimbus\Modules\Magic\Toolbox\Exceptions\InvalidToolInputException;
use Sunchayn\Nimbus\Modules\Mcp\DataTransferObjects\ValueDecryptionResult;
use Sunchayn\Nimbus\Modules\Mcp\Exceptions\McpToolException;

/** @final */
class DecryptValueAction
{
    public const KINDS = ['cookie', 'payload'];

    public function __construct(private readonly DecryptToolboxValueAction $decryptToolboxValueAction) {}

    /**
     * @throws McpToolException
     */
    public function execute(string $value, string $kind = 'cookie', ?string $name = null): ValueDecryptionResult
    {
        $this->assertKnownKind(kind: $kind);

        $decrypted = match ($kind) {
            'cookie' => $this->decrypt(value: $value, cookieName: $name),
            default => $this->readPayloadValue(value: $value),
        };

        return new ValueDecryptionResult(
            kind: $kind,
            value: $decrypted,
        );
    }

    /**
     * @throws McpToolException
     */
    private function assertKnownKind(string $kind): void
    {
        if (in_array($kind, self::KINDS, true)) {
            return;
        }

        $knownKinds = implode(', ', self::KINDS);

        throw McpToolException::becauseInputIsInvalid(
            message: "Unknown kind `{$kind}`.",
            hint: "Use one of {$knownKinds}.",
        );
    }

    /**
     * Payloads are serialized by `encrypt()`, so classes are never rebuilt from them.
     *
     * @throws McpToolException
     */
    private function readPayloadValue(string $value): mixed
    {
        // Cleaning would alter a serialized payload, so we read it as it is.
        $raw = $this->decrypt(value: $value, clean: false);

        $payload = @unserialize($raw, ['allowed_classes' => false]);

        return $payload === false && $raw !== serialize(false) ? $raw : $payload;
    }

    /**
     * @throws McpToolException
     */
    private function decrypt(
        string $value,
        ?string $cookieName = null,
        bool $clean = true,
    ): string {
        try {
            $decrypted = $this->decryptToolboxValueAction->execute(
                value: $value,
                cookieName: $cookieName,
                clean: $clean,
            );
        } catch (InvalidToolInputException) {
            throw McpToolException::becauseDecryptionFailed();
        }

        return $decrypted['value'];
    }
}
