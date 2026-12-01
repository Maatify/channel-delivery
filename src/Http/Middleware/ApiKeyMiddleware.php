<?php

declare(strict_types=1);

namespace Maatify\ChannelDelivery\Http\Middleware;

use Maatify\ChannelDelivery\ApiKey\ApiKeyRepositoryInterface;
use Maatify\ChannelDelivery\Http\ClientIpResolver;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

final readonly class ApiKeyMiddleware implements MiddlewareInterface
{
    public const ATTRIBUTE = 'api_key';

    private ClientIpResolver $clientIps;

    /**
     * @param list<string> $trustedProxies
     *   Exact IP addresses of the explicitly trusted ingress (TRUSTED_PROXIES); empty for
     *   direct connections. Same parameter as before; the behaviour is hardened (see
     *   ClientIpResolver): forwarded metadata is read from the right, a request from a
     *   trusted peer without an independent client address is refused, and an entry that
     *   is not an IP address is rejected here instead of being ignored.
     *
     * @throws \InvalidArgumentException when an entry is not an IP address
     */
    public function __construct(
        private ApiKeyRepositoryInterface $repository,
        private ResponseFactoryInterface $responseFactory,
        array                            $trustedProxies = [],
    ) {
        $this->clientIps = new ClientIpResolver($trustedProxies);
    }

    public function process(
        ServerRequestInterface  $request,
        RequestHandlerInterface $handler
    ): ResponseInterface {
        // ── 1. Extract key from header ────────────────────────
        $rawKey = $request->getHeaderLine('X-Api-Key');

        if ($rawKey === '') {
            return $this->unauthorized('Missing X-Api-Key header');
        }

        // ── 2. Lookup in DB ───────────────────────────────────
        $apiKey = $this->repository->findByRawKey($rawKey);

        if ($apiKey === null) {
            return $this->unauthorized('Invalid API key');
        }

        // ── 3. Validate IP ────────────────────────────────────
        $remote   = $request->getServerParams()['REMOTE_ADDR'] ?? '';
        $clientIp = $this->clientIps->resolve(is_string($remote) ? $remote : '', $request->getHeaderLine('X-Forwarded-For'));

        if ($clientIp === null) {
            // Fail closed: never fall back to the proxy's own address.
            return $this->forbidden('Client IP could not be determined');
        }

        if (!$this->isAllowed($clientIp, $apiKey->ipWhitelist)) {
            return $this->forbidden("IP not allowed: {$clientIp}");
        }

        // ── 4. Debounced last_used_at update ─────────────────
        // Writing last_used_at on every request is a synchronous DB write
        // that bottlenecks high-throughput enqueue endpoints.
        // We debounce: only update if not updated in the last 60 seconds.
        if ($this->shouldUpdateLastUsed($apiKey->lastUsedAt)) {
            $this->repository->touchLastUsed($apiKey->id);
        }

        // ── 5. Pass API key to handler via attribute ──────────
        return $handler->handle(
            $request->withAttribute(self::ATTRIBUTE, $apiKey)
        );
    }

    private function shouldUpdateLastUsed(?\DateTimeImmutable $lastUsedAt): bool
    {
        if ($lastUsedAt === null) {
            return true;
        }

        return (new \DateTimeImmutable())->getTimestamp() - $lastUsedAt->getTimestamp() > 60;
    }

    /** @param list<string> $whitelist */
    private function isAllowed(string $clientIp, array $whitelist): bool
    {
        foreach ($whitelist as $allowed) {
            if (ClientIpResolver::canonical($allowed) === $clientIp) {
                return true;
            }
        }

        return false;
    }

    private function unauthorized(string $message): ResponseInterface
    {
        return $this->jsonResponse(401, 'unauthorized', $message);
    }

    private function forbidden(string $message): ResponseInterface
    {
        return $this->jsonResponse(403, 'forbidden', $message);
    }

    private function jsonResponse(int $status, string $error, string $message): ResponseInterface
    {
        $response = $this->responseFactory->createResponse($status);
        $response->getBody()->write(
            json_encode(['error' => $error, 'message' => $message], JSON_THROW_ON_ERROR)
        );
        return $response->withHeader('Content-Type', 'application/json');
    }
}
