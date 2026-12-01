<?php

declare(strict_types=1);

namespace Tests\Integration;

use Psr\Http\Message\ResponseInterface;
use Slim\App;
use Slim\Psr7\Factory\ServerRequestFactory;
use Slim\Psr7\Factory\StreamFactory;
use Tests\Support\AtomicHttpMysqlTestCase;

/**
 * The real application behind a local reverse proxy (TRUSTED_PROXIES=127.0.0.1), on the
 * synthetic (no-send) endpoint. The fixture key allowlists only 127.0.0.1, the proxy's own
 * address: no request from the proxy may pass as it, whether a client reaches the service
 * through the proxy or the proxy sends no usable client identity.
 */
final class ProxyClientIpHttpMysqlTest extends AtomicHttpMysqlTestCase
{
    public function testAllowlistIsEnforcedOnTheRealClientBehindTheProxy(): void
    {
        // Without TRUSTED_PROXIES the same request is a direct local client and is allowed.
        // (The container reads the setting when the middleware is first built.)
        $_ENV['TRUSTED_PROXIES'] = '';
        [$direct] = $this->application();
        self::assertSame(202, $this->synthetic($direct, null)->getStatusCode());

        $_ENV['TRUSTED_PROXIES'] = '127.0.0.1';
        [$app] = $this->application();

        // nginx appends the real peer; whatever the client sent stays on the left.
        foreach (['198.51.100.7', '127.0.0.1, 198.51.100.7', '127.0.0.1,198.51.100.7'] as $forwarded) {
            $response = $this->synthetic($app, $forwarded);
            self::assertSame(403, $response->getStatusCode(), $forwarded);
            self::assertStringContainsString('198.51.100.7', (string) $response->getBody());
        }

        // No usable client identity from the trusted proxy never falls back to its own address.
        foreach ([null, '', 'unknown', '198.51.100.7, garbage', '127.0.0.1'] as $forwarded) {
            $response = $this->synthetic($app, $forwarded);
            self::assertSame(403, $response->getStatusCode(), var_export($forwarded, true));
            self::assertStringContainsString('Client IP could not be determined', (string) $response->getBody());
        }

        self::assertSame('1', self::scalar($this->pdo, 'SELECT COUNT(*) FROM cd_email_synthetic_requests'), 'Only the direct local request was recorded.');
        self::assertSame('0', self::scalar($this->pdo, 'SELECT COUNT(*) FROM cd_email_queue'), 'The synthetic endpoint never enqueues.');
    }

    /** @param App<\Psr\Container\ContainerInterface> $app */
    private function synthetic(App $app, ?string $forwardedFor): ResponseInterface
    {
        $request = (new ServerRequestFactory())->createServerRequest('POST', '/api/v2/email/synthetic', ['REMOTE_ADDR' => '127.0.0.1'])
            ->withHeader('X-Api-Key', 'fixture-key-a')->withHeader('Content-Type', 'application/json')
            ->withBody((new StreamFactory())->createStream(json_encode($this->payload(), JSON_THROW_ON_ERROR)));
        if ($forwardedFor !== null) {
            $request = $request->withHeader('X-Forwarded-For', $forwardedFor);
        }

        return $app->handle($request);
    }
}
