<?php

declare(strict_types=1);

namespace Sunchayn\Nimbus\Modules\Magic\Toolbox\Actions;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Cookie\CookieValuePrefix;
use Illuminate\Encryption\Encrypter;
use Sunchayn\Nimbus\Modules\Magic\Toolbox\Exceptions\InvalidToolInputException;

/** @final */
class DecryptValueAction
{
    public function __construct(private readonly Encrypter $encrypter) {}

    /**
     * URL decodes, trims and decrypts a value, a cookie, or a session ID.
     * Pass the cookie name to check the cookie prefix.
     * Pass false as `$clean` to get the decrypted string as it is.
     *
     * @return array{value: string, prefix_valid: bool|null}
     *
     * @throws InvalidToolInputException
     */
    public function execute(
        string $value,
        ?string $cookieName = null,
        bool $clean = true,
    ): array {
        $plain = $this->decrypt($value);

        if (! $clean) {
            return ['value' => $plain, 'prefix_valid' => null];
        }

        $plain = $this->unwrapSerializedString($plain);

        return $this->removeCookiePrefix(
            plain: $plain,
            cookieName: $cookieName,
        );
    }

    /**
     * @throws InvalidToolInputException
     */
    private function decrypt(string $value): string
    {
        try {
            $plain = $this->encrypter->decrypt(urldecode(trim($value)), false);
        } catch (DecryptException) {
            throw InvalidToolInputException::becauseValueCannotBeDecrypted();
        }

        if (! is_string($plain)) {
            throw InvalidToolInputException::becauseValueCannotBeDecrypted();
        }

        return $plain;
    }

    private function unwrapSerializedString(string $plain): string
    {
        // Values encrypted with serialization hold a PHP string, such as `s:3:"abc";`.
        if (preg_match('/^s:\d+:"(.*)";$/s', $plain, $matches) === 1) {
            return $matches[1];
        }

        return $plain;
    }

    /**
     * @return array{value: string, prefix_valid: bool|null}
     */
    private function removeCookiePrefix(
        string $plain,
        ?string $cookieName,
    ): array {
        if ($cookieName !== null && $cookieName !== '') {
            $prefix = CookieValuePrefix::create($cookieName, $this->encrypter->getKey());

            $valid = str_starts_with($plain, $prefix);

            return ['value' => $valid ? CookieValuePrefix::remove($plain) : $plain, 'prefix_valid' => $valid];
        }

        if (preg_match('/^[a-f0-9]{40,64}\|/', $plain) === 1) {
            return ['value' => CookieValuePrefix::remove($plain), 'prefix_valid' => null];
        }

        return ['value' => $plain, 'prefix_valid' => null];
    }
}
