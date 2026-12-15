<?php

declare(strict_types=1);

namespace BetaKiller\Daemon;

use BetaKiller\Env\AppEnvInterface;
use GuzzleHttp\Psr7\Request;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\UriFactoryInterface;
use RuntimeException;

use function json_decode;
use function rawurlencode;

final class SupervisorApiClient
{
    private string $baseUri;

    private string $token;

    public function __construct(
        private readonly ClientInterface $httpClient,
        private readonly UriFactoryInterface $uriFactory,
        AppEnvInterface $appEnv
    ) {
        $host        = trim($appEnv->getEnvVariable('DAEMON_API_HOST', true));
        $port        = (int)$appEnv->getEnvVariable('DAEMON_API_PORT', true);
        $this->token = $appEnv->getEnvVariable('DAEMON_API_TOKEN', true);

        if ($host === '' || $port < 1 || $port > 65535 || $this->token === '') {
            throw new RuntimeException('Invalid Supervisor API client configuration');
        }

        $this->baseUri = 'http://'.$host.':'.$port;
    }

    /**
     * @return array<string, mixed>
     * @throws \Psr\Http\Client\ClientExceptionInterface
     */
    public function getStatus(): array
    {
        return $this->request('GET', '/status');
    }

    /**
     * @return array<string, mixed>
     * @throws \Psr\Http\Client\ClientExceptionInterface
     */
    public function start(string $daemonName): array
    {
        return $this->request('POST', '/'.rawurlencode($daemonName).'/start');
    }

    /**
     * @return array<string, mixed>
     * @throws \Psr\Http\Client\ClientExceptionInterface
     */
    public function stop(string $daemonName): array
    {
        return $this->request('POST', '/'.rawurlencode($daemonName).'/stop');
    }

    /**
     * @return array<string, mixed>
     * @throws \Psr\Http\Client\ClientExceptionInterface
     */
    public function restart(string $daemonName): array
    {
        return $this->request('POST', '/'.rawurlencode($daemonName).'/restart');
    }

    /**
     * @return array<string, mixed>
     * @throws \Psr\Http\Client\ClientExceptionInterface
     */
    private function request(string $method, string $path): array
    {
        $uri     = $this->uriFactory->createUri($this->baseUri.$path);
        $request = new Request($method, $uri, [
            'Authorization' => 'Bearer '.$this->token,
            'Accept'        => 'application/json',
        ]);

        $response = $this->httpClient->sendRequest($request);

        return $this->decodeResponse($response);
    }

    /**
     * @return array<string, mixed>
     */
    private function decodeResponse(ResponseInterface $response): array
    {
        $data = json_decode((string)$response->getBody(), true);

        if (!is_array($data)) {
            throw new RuntimeException('Supervisor API returned an invalid JSON response');
        }

        if ($response->getStatusCode() < 200 || $response->getStatusCode() >= 300) {
            throw new RuntimeException($data['error'] ?? 'Supervisor API request failed', $response->getStatusCode());
        }

        return $data;
    }
}
