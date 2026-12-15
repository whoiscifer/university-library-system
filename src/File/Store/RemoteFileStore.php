<?php

declare(strict_types=1);

namespace App\File\Store;

use Exception;
use Override;
use Symfony\Component\HttpFoundation\File\UploadedFile;

final readonly class RemoteFileStore implements FileStore
{
    private static function GetPath(string $identifier): string
    {
        return substr($identifier, strlen('remote:'));
    }

    #[Override]
    public function Save(UploadedFile $file): ?string
    {
        throw new Exception();
    }

    #[Override]
    public function Delete(string $identifier): bool
    {
        return true;
    }

    #[Override]
    public function Resolve(string $identifier): ?string
    {
        return self::GetPath($identifier) ?: null;
    }

    #[Override]
    public function CanResolve(string $identifier): bool
    {
        return str_starts_with($identifier, 'remote:');
    }

    #[Override]
    public function Download(string $identifier): ?string
    {
        throw new Exception('Not implemented');
    }
}
