<?php

namespace App\Service;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;

final class AddressSuggestService
{
    private const BASE_URL = 'https://...';

    private const MIN_QUERY_LENGTH = 3;

    private const MAX_QUERY_LENGTH = 300;

    public function __construct(
        private readonly HttpClientInterface $httpClient,
        #[Autowire('%env(SIMPLE_API_TOKEN)%')]
        private readonly string              $simpleApiToken,
    )
    {
    }

    /**
     * Подсказки по полному адресу.
     *
     * @return array{suggestions: list<array<string, mixed>>}
     */
    public function suggest(string $query): array
    {
        $query = $this->normalizeQuery($query, requireMinLength: false);

        if ($query === null) {
            return ['suggestions' => []];
        }

        $payload = [
            'query' => $query,
            'count' => 10,
        ];

        return $this->requestSuggestions($payload);
    }

    /**
     * Подсказки только по городам (от 3 символов).
     *
     * @return array{suggestions: list<array<string, mixed>>}
     */
    public function getSuggestCities(string $query): array
    {
        $query = $this->normalizeQuery($query, requireMinLength: true);

        if ($query === null) {
            return ['suggestions' => []];
        }

        $payload = [
            'query' => $query,
            'count' => 10,
            'from_bound' => ['value' => 'city'],
            'to_bound' => ['value' => 'settlement'],
        ];
        return $this->requestSuggestions($payload);
    }

    /**
     * Подсказки только по городам (от 3 символов).
     *
     * @return array{suggestions: list<array<string, mixed>>}
     */
    public function getSuggestRegions(string $query): array
    {
        $query = $this->normalizeQuery($query, requireMinLength: true);

        if ($query === null) {
            return ['suggestions' => []];
        }

        $payload = [
            'query' => $query,
            'count' => 10,
            'from_bound' => ['value' => 'area'],
            'to_bound' => ['value' => 'area'],
        ];
        return $this->requestSuggestions($payload);
    }

    /**
     * @return string|null null — слишком короткий/пустой запрос (для городов < 3 символов)
     */
    private function normalizeQuery(string $query, bool $requireMinLength): ?string
    {
        $query = trim($query);

        if ($query === '') {
            return null;
        }

        if (mb_strlen($query) > self::MAX_QUERY_LENGTH) {
            throw new HttpException(
                413,
                sprintf('Длина запроса не должна превышать %d символов.', self::MAX_QUERY_LENGTH),
            );
        }

        if ($requireMinLength && mb_strlen($query) < self::MIN_QUERY_LENGTH) {
            return null;
        }

        return $query;
    }

    /**
     * @param array<string, mixed> $payload
     *
     * @return array{suggestions: list<array<string, mixed>>}
     */
    private function requestSuggestions(array $payload): array
    {
        try {
            $response = $this->httpClient->request('POST', self::BASE_URL, [
                'headers' => [
                    'Authorization' => "Token {$this->simpleApiToken}",
                    'Content-Type' => 'application/json',
                    'Accept' => 'application/json',
                ],
                'json' => $payload,
            ]);
        } catch (TransportExceptionInterface $e) {
            throw new HttpException(502, 'Не удалось связаться с сервисом подсказок адресов.', $e);
        }

        $this->assertSuccessfulResponse($response);

        /** @var array{suggestions?: list<array<string, mixed>>} $data */
        $data = $response->toArray(false);

        return [
            'suggestions' => $data['suggestions'] ?? [],
        ];
    }

    private function assertSuccessfulResponse(ResponseInterface $response): void
    {
        $status = $response->getStatusCode();

        if ($status === 200) {
            return;
        }

        $message = match ($status) {
            400 => 'Некорректный запрос к сервису подсказок адресов.',
            401 => 'В запросе к сервису подсказок отсутствует API-ключ.',
            403 => 'API-ключ Simple отклонён, не подтверждена почта или исчерпан дневной лимит.',
            405 => 'Сервис подсказок адресов принимает только метод POST.',
            413 => 'Слишком большая длина запроса или слишком много условий.',
            429 => 'Слишком много запросов к сервису подсказок. Попробуйте позже.',
            default => $status >= 500
                ? 'Внутренняя ошибка сервиса подсказок адресов.'
                : sprintf('Сервис подсказок адресов вернул ошибку (HTTP %d).', $status),
        };

        $clientStatus = match (true) {
            $status === 400 => 400,
            $status === 413 => 413,
            $status === 429 => 429,
            $status === 401, $status === 403 => 503,
            $status >= 500 => 502,
            default => 502,
        };

        throw new HttpException($clientStatus, $message);
    }
}
