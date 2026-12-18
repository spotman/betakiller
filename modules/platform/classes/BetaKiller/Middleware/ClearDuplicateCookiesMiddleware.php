<?php

declare(strict_types=1);

namespace BetaKiller\Middleware;

use BetaKiller\Config\AppConfigInterface;
use BetaKiller\Helper\ResponseHelper;
use Dflydev\FigCookies\FigResponseCookies;
use Dflydev\FigCookies\Modifier\SameSite;
use Dflydev\FigCookies\SetCookie;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

final readonly class ClearDuplicateCookiesMiddleware implements MiddlewareInterface
{
    public function __construct(private AppConfigInterface $appConfig)
    {
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $duplicateCookies = $this->checkForDuplicateCookies($request);

        if (count($duplicateCookies) > 0) {
            $response = ResponseHelper::temporaryRedirect((string)$request->getUri(), 'duplicate-cookies');

            foreach ($duplicateCookies as $cookieName) {
                $response = $this->removeDuplicateCookie($response, $cookieName, true, true);
                $response = $this->removeDuplicateCookie($response, $cookieName, false, true);
                $response = $this->removeDuplicateCookie($response, $cookieName, true, false);
                $response = $this->removeDuplicateCookie($response, $cookieName, false, false);
            }

            return $response;
        }

        return $handler->handle($request);
    }

    private function checkForDuplicateCookies(ServerRequestInterface $request): array
    {
        $raw    = $request->getServerParams()['HTTP_COOKIE'] ?? '';
        $counts = [];

        foreach (explode(';', $raw) as $pair) {
            $pair = trim($pair);
            if ($pair === '') {
                continue;
            }

            [$name] = array_pad(explode('=', $pair, 2), 2, '');
            $counts[$name] = ($counts[$name] ?? 0) + 1;
        }

        return array_keys(array_filter($counts, fn($count) => $count > 1));
    }

    private function removeDuplicateCookie(ResponseInterface $response, string $cookieName, bool $withDomain, bool $httpOnly): ResponseInterface
    {
        // No domain defined => lock cookies to current domain only
        $cookie = SetCookie::create($cookieName)
            ->withExpires(new \DateTimeImmutable('- 1 year'))
            ->withPath('/')
            ->withSecure()
            ->withHttpOnly($httpOnly)
            ->withSameSite(SameSite::lax());

        if ($withDomain) {
            $cookie = $cookie->withDomain($this->appConfig->getBaseUri()->getHost());
        }

        return FigResponseCookies::set($response, $cookie);
    }
}
