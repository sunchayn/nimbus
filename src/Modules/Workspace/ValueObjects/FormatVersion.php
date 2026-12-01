<?php

declare(strict_types=1);

namespace Sunchayn\Nimbus\Modules\Workspace\ValueObjects;

use Sunchayn\Nimbus\Modules\Workspace\Exceptions\WorkspaceException;

/**
 * The version of the format that the workspace files are written in.
 */
final class FormatVersion
{
    public const CURRENT = 1;

    /**
     * Data written before the field existed has no version, which means version 1.
     *
     * @param  array<array-key, mixed>  $data  The decoded content of a workspace file.
     *
     * @throws WorkspaceException when the version is newer than this Nimbus reads, or is not a version number.
     */
    public static function assertSupported(array $data, string $subject): void
    {
        $version = $data['version'] ?? 1;

        if (is_int($version) && $version >= 1 && $version <= self::CURRENT) {
            return;
        }

        throw WorkspaceException::unsupportedVersion(
            subject: $subject,
            version: is_scalar($version) ? (string) $version : 'unknown',
        );
    }
}
