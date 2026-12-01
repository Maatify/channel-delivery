<?php

declare(strict_types=1);

namespace Tests\Unit\Http;

use DI\Container;
use Maatify\ChannelDelivery\ApiKey\ApiKeyRepositoryInterface;
use Maatify\ChannelDelivery\Http\Middleware\ApiKeyMiddleware;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** TRUSTED_PROXIES as read by the container (config/dependencies/api_key.php). */
final class TrustedProxiesConfigTest extends TestCase
{
    /** @var array<mixed> */
    private array $environment;

    protected function setUp(): void
    {
        $this->environment = $_ENV;
        $_ENV = ['APP_ENV' => 'testing'];
    }

    protected function tearDown(): void
    {
        $_ENV = $this->environment;
    }

    /** @return iterable<string, array{string}> */
    public static function validSettings(): iterable
    {
        yield 'empty' => [''];
        yield 'single' => ['127.0.0.1'];
        yield 'several with spaces' => ['127.0.0.1, ::1'];
        yield 'spaces around one address' => [' 127.0.0.1 '];
    }

    #[Test]
    #[DataProvider('validSettings')]
    public function testValidSettingBuildsTheMiddleware(string $setting): void
    {
        $_ENV['TRUSTED_PROXIES'] = $setting;

        $this->assertInstanceOf(ApiKeyMiddleware::class, $this->container()->get(ApiKeyMiddleware::class));
    }

    /** @return iterable<string, array{mixed}> */
    public static function invalidSettings(): iterable
    {
        yield 'blank' => [' '];
        yield 'only a comma' => [','];
        yield 'only separators' => [' , , '];
        yield 'trailing comma' => ['127.0.0.2,'];
        yield 'empty entry inside' => ['127.0.0.2,,127.0.0.3'];
        yield 'leading comma' => [',127.0.0.2'];
        yield 'cidr' => ['127.0.0.1, 10.0.0.0/8'];
        yield 'hostname' => ['proxy.internal'];
        yield 'port' => ['127.0.0.1:8080'];
        yield 'boolean' => [true];
        yield 'integer' => [1];
        yield 'list' => [['127.0.0.1']];
        yield 'null' => [null];
    }

    /** A setting that is not a string of IP addresses stops the service instead of disabling proxy trust. */
    #[Test]
    #[DataProvider('invalidSettings')]
    public function testInvalidSettingFailsClosed(mixed $setting): void
    {
        $_ENV['TRUSTED_PROXIES'] = $setting;
        $container = $this->container();

        // Only building the middleware is inside the try; every assertion is outside it.
        $failure = null;
        try {
            $container->get(ApiKeyMiddleware::class);
        } catch (\Throwable $caught) {
            $failure = $caught;
        }

        $this->assertNotNull($failure, 'An invalid TRUSTED_PROXIES setting was accepted.');
        $messages = [];
        for ($cause = $failure; $cause !== null; $cause = $cause->getPrevious()) {
            $messages[] = $cause->getMessage();
        }
        $this->assertStringContainsString('TRUSTED_PROXIES', implode("\n", $messages));
    }

    #[Test]
    public function testUnsetSettingMeansDirectConnections(): void
    {
        unset($_ENV['TRUSTED_PROXIES']);

        $this->assertInstanceOf(ApiKeyMiddleware::class, $this->container()->get(ApiKeyMiddleware::class));
    }

    private function container(): Container
    {
        $container = require dirname(__DIR__, 3) . '/config/container.php';
        $this->assertInstanceOf(Container::class, $container);
        // Only the setting is under test; no database is needed to build the middleware.
        $container->set(ApiKeyRepositoryInterface::class, $this->createStub(ApiKeyRepositoryInterface::class));

        return $container;
    }
}
