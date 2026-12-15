<?php

declare(strict_types=1);

namespace App\Application\User\Booking;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

final readonly class AttendeeEmailLookup
{
    public function __construct(
        private HttpClientInterface $client,
        private UrlGeneratorInterface $urlGenerator,
        #[Autowire(env: 'API_KEY')]
        public string $apiKey
    ) {
    }

    /** @param list<string> $emails */
    public function allRegistered(array $emails): ?bool
    {
        $addresses = array_values(array_unique(array_map('strtolower', $emails)));
        foreach (array_chunk($addresses, 100) as $batch) {
            $requestId = bin2hex(random_bytes(16));
            try {
                $response = $this->client->request('POST', $this->urlGenerator->generate('api_user_management_guest_emails_check', [], UrlGeneratorInterface::ABSOLUTE_URL), [
                    'headers' => [
                        'Accept' => 'application/json',
                        'Authorization' => 'Bearer ' . $this->apiKey,
                    ],
                    'json' => ['requestID' => $requestId, 'emails' => $batch],
                    'max_duration' => 5.0,
                    'max_redirects' => 0,
                ])->toArray();
            } catch (ExceptionInterface) {
                return null;
            }

            if (($response['status'] ?? null) !== 'S'
                || ($response['requestID'] ?? null) !== $requestId
                || !is_string($response['timestamp'] ?? null)
                || !is_bool($response['allRegistered'] ?? null)
            ) {
                return null;
            }
            if (!$response['allRegistered']) {
                return false;
            }
        }

        return true;
    }
}
