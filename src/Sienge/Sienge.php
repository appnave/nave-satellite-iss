<?php

namespace Nave\IssSatellite\Sienge;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Sienge
 *
 * Documentação: https://api.sienge.com.br/docs/
 */
class Sienge
{
    private const array REQUIRED_CREDENTIALS = ['SIENGE_HOST', 'SIENGE_SUBDOMAIN', 'SIENGE_USER', 'SIENGE_PASS'];

    private const int UNITS_PAGE_SIZE = 200;

    private const int UNITS_CONCURRENCY = 5;

    private const int TIMEOUT_IN_SECONDS = 30;

    private array $config = [];

    public function setCredentials(array $credentials): self
    {
        $this->config = $credentials;

        return $this;
    }

    public function host(): ?string
    {
        return isset($this->config['SIENGE_HOST']) ? rtrim($this->config['SIENGE_HOST'], '/') : null;
    }

    public function subdomain(): ?string
    {
        return $this->config['SIENGE_SUBDOMAIN'] ?? null;
    }

    /**
     * Requisição autenticada, para os endpoints que ainda não têm método próprio.
     *
     * @throws MissingCredentialsException
     */
    public function request(): PendingRequest
    {
        return $this->configure(Http::asJson());
    }

    /**
     * @return array<string, mixed>
     *
     * @throws MissingCredentialsException|ConnectionException|RequestException
     */
    public function unitsPage(int $enterpriseId, int $offset = 0, int $limit = self::UNITS_PAGE_SIZE, string $additionalData = 'ALL'): array
    {
        return $this->request()
            ->get('/units', $this->unitsQuery($enterpriseId, $offset, $limit, $additionalData))
            ->throw()
            ->json();
    }

    /**
     * Todas as unidades do empreendimento, buscando em paralelo as páginas seguintes à primeira.
     *
     * @return Collection<int, array<string, mixed>>
     *
     * @throws MissingCredentialsException|ConnectionException|RequestException
     */
    public function units(int $enterpriseId): Collection
    {
        $firstPage = $this->unitsPage($enterpriseId);
        $pages = [$firstPage];

        $total = (int) data_get($firstPage, 'resultSetMetadata.count', 0);

        if ($total > self::UNITS_PAGE_SIZE) {
            $offsets = [];

            for ($offset = self::UNITS_PAGE_SIZE; $offset < $total; $offset += self::UNITS_PAGE_SIZE) {
                $offsets[] = $offset;
            }

            $responses = Http::pool(function (Pool $pool) use ($enterpriseId, $offsets): void {
                foreach ($offsets as $offset) {
                    $this->configure($pool->as((string) $offset))->get('/units', $this->unitsQuery($enterpriseId, $offset));
                }
            }, concurrency: self::UNITS_CONCURRENCY);

            foreach ($offsets as $offset) {
                $response = $responses[(string) $offset];

                if ($response instanceof Throwable) {
                    throw $response;
                }

                $pages[] = $response->throw()->json();
            }
        }

        return collect($pages)->flatMap(fn (array $page): array => $page['results'] ?? []);
    }

    /**
     * @return array<string, int|string>
     */
    private function unitsQuery(int $enterpriseId, int $offset, int $limit = self::UNITS_PAGE_SIZE, string $additionalData = 'ALL'): array
    {
        return [
            'enterpriseId'   => $enterpriseId,
            'limit'          => $limit,
            'offset'         => $offset,
            'additionalData' => $additionalData,
        ];
    }

    private function configure(PendingRequest $request): PendingRequest
    {
        $missing = array_values(array_filter(
            self::REQUIRED_CREDENTIALS,
            fn (string $key): bool => blank($this->config[$key] ?? null),
        ));

        if ($missing !== []) {
            throw new MissingCredentialsException($missing);
        }

        return $request
            ->baseUrl("{$this->host()}/{$this->config['SIENGE_SUBDOMAIN']}/public/api/v1")
            ->withBasicAuth($this->config['SIENGE_USER'], $this->config['SIENGE_PASS'])
            ->acceptJson()
            ->timeout(Config::get('iss-satellite.sienge.timeout', self::TIMEOUT_IN_SECONDS));
    }
}
