<?php

declare(strict_types=1);

namespace App\File\Store;

use Override;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\String\Slugger\SluggerInterface;

/**
 * @api
 */
final readonly class LocalFileStore implements FileStore
{
    public function __construct(
        #[Autowire('%app.localUploadPath%')]
        private string $localPath,
        #[Autowire('%app.remoteUploadPath%')]
        private string $remotePath,
        private SluggerInterface $slugger,
    )
    {
    }

    private static function GetPath(string $identifier): string
    {
        return substr($identifier, strlen('local:'));
    }

    #[Override]
    public function Save(UploadedFile $file): string
    {
        $key = pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME)
                |> $this->slugger->slug(...)
                |> (fn($s) => uniqid() . '-' . $s . '.' . $file->guessExtension());
        $directory = $key[0];

        $file->move($this->localPath . '/' . $directory, $key);

        return 'local:' . $directory . '/' . $key;
    }

    #[Override]
    public function Delete(string $identifier): bool
    {
        return unlink($this->localPath . '/' . self::GetPath($identifier));
    }

    #[Override]
    public function Resolve(string $identifier): ?string
    {
        $path = self::GetPath($identifier);
        return $path !== '' ? $this->remotePath . '/' . $path : null;
    }

    #[Override]
    public function CanResolve(string $identifier): bool
    {
        return str_starts_with($identifier, 'local:');
    }

    #[Override]
    public function Download(string $identifier): ?string
    {
        if (self::GetPath($identifier) == '') {
            return null;
        }

        return realpath($this->localPath . '/' . self::GetPath($identifier)) ?: null;
    }
}
