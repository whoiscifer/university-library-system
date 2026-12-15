<?php

declare(strict_types=1);

namespace App\File\Store;

use Aws\Exception\AwsException;
use Aws\Exception\MultipartUploadException;
use Aws\S3\MultipartUploader;
use Aws\S3\S3Client;
use Exception;
use Override;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\String\Slugger\SluggerInterface;

/**
 * @api
 */
final readonly class S3FileStore implements FileStore
{
    public function __construct(
        private S3Client         $s3,
        #[Autowire('%app.uploadBucket%')]
        private string           $bucket,
        private SluggerInterface $slugger,
        private LoggerInterface  $logger,
    )
    {
    }

    /**
     * @return array{key: string, objectUrl: string}
     */
    private static function GetParts(string $identifier): array
    {
        return substr($identifier, strlen('s3:'))
                |> (fn($s) => explode(':', $s, 2))
                |> (fn($a) => ['key' => $a[0], 'objectUrl' => $a[1]]);
    }

    #[Override]
    public function Save(UploadedFile $file): string
    {
        $key = pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME)
                |> $this->slugger->slug(...)
                |> (fn($s) => uniqid() . '-' . $s . '-' . $file->guessExtension())
                |> (fn($s) => $s[0] . '/' . $s);

        $uploader = new MultipartUploader($this->s3, $file->getRealPath(), [
            'bucket' => $this->bucket,
            'key' => $key,
        ]);

        try {
            $result = $uploader->upload();
            return 's3:' . $key . $result['ObjectURL'];
        } catch (MultipartUploadException $e) {
            $this->logger->debug('Failed to upload file to S3.', [
                'errorMessage' => $e->getMessage(),
                'error' => $e,
                'bucket' => $this->bucket
            ]);
            throw $e;
        }
    }

    #[Override]
    public function Delete(string $identifier): bool
    {
        try {
            $this->s3->deleteObject([
                'Bucket' => $this->bucket,
                'Key' => self::GetParts($identifier)['key']
            ]);
            return true;
        } catch (AwsException $e) {
            $this->logger->debug('Failed to delete file.', [
                'errorMessage' => $e->getMessage(),
                'error' => $e,
                'identifier' => $identifier
            ]);
        }
        return false;
    }

    #[Override]
    public function Resolve(string $identifier): ?string
    {
        return self::GetParts($identifier)['objectUrl'] ?: null;
    }

    #[Override]
    public function CanResolve(string $identifier): bool
    {
        return str_starts_with($identifier, 's3:');
    }

    #[Override]
    public function Download(string $identifier): ?string
    {
        throw new Exception('Not implemented');
    }
}
