<?php

declare(strict_types=1);

namespace Sunchayn\Nimbus\Modules\Relay\DataTransferObjects;

use GuzzleHttp\Cookie\SetCookie;
use Illuminate\Cookie\CookieValuePrefix;
use Illuminate\Support\Str;

class ResponseCookieData
{
    protected ?string $decryptedValue;

    public function __construct(
        public string $key,
        protected string $rawValue,
        protected string $prefix,
        bool $decrypt = true,
    ) {
        $this->decryptedValue = $decrypt ? $this->computeDecryptedValue() : null;
    }

    /**
     * Create the cookie from a Set-Cookie header, with its value URL decoded.
     * The encryption key builds the cookie value prefix that Laravel uses.
     */
    public static function fromSetCookie(string $setCookieHeader, string $encryptionKey, bool $decrypt): self
    {
        $setCookie = SetCookie::fromString($setCookieHeader);

        $prefix = CookieValuePrefix::create(
            $setCookie->getName(),
            $encryptionKey,
        );

        return new self(
            key: $setCookie->getName(),
            rawValue: urldecode($setCookie->getValue() ?? ''),
            prefix: $prefix,
            decrypt: $decrypt,
        );
    }

    /**
     * @return array{
     *     key: string,
     *     value: array{
     *         raw: string,
     *         decrypted: string|null,
     *     },
     * }
     */
    public function toArray(): array
    {
        return [
            'key' => $this->key,
            'value' => [
                'raw' => $this->rawValue,
                'decrypted' => $this->decryptedValue,
            ],
        ];
    }

    private function computeDecryptedValue(): ?string
    {
        return rescue(
            fn () => Str::replaceStart($this->prefix, '', decrypt($this->rawValue, false)),
            report: false,
        );
    }
}
