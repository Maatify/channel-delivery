<?php

declare(strict_types=1);

namespace Tests\Unit\EmailDelivery;

use DI\Container;
use Maatify\EmailDelivery\Config\EmailTransportConfigDTO;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class EmailTransportConfigTest extends TestCase
{
    /** @var array<mixed> */
    private array $environment;

    protected function setUp(): void
    {
        $this->environment = $_ENV;
        $_ENV = [
            'APP_ENV' => 'testing',
            'MAIL_HOST' => '127.0.0.1',
            'MAIL_PORT' => '1025',
            'MAIL_USERNAME' => 'fixture',
            'MAIL_PASSWORD' => 'fixture',
            'MAIL_FROM_ADDRESS' => 'fixture@example.invalid',
            'MAIL_FROM_NAME' => 'Fixture',
        ];
    }

    protected function tearDown(): void
    {
        $_ENV = $this->environment;
    }

    #[DataProvider('supportedModes')]
    public function testSupportedSmtpModesKeepTheirMeaning(?string $value): void
    {
        if ($value !== null) {
            $_ENV['MAIL_ENCRYPTION'] = $value;
        }

        self::assertSame($value, $this->configuration()->encryption);
    }

    /** @return array<string, array{string|null}> */
    public static function supportedModes(): array
    {
        return [
            'omitted' => [null],
            'empty' => [''],
            'STARTTLS' => ['tls'],
            'implicit TLS' => ['ssl'],
        ];
    }

    public function testInvalidSmtpModeFailsBeforeTransportCanBeCreated(): void
    {
        $_ENV['MAIL_ENCRYPTION'] = 'starttls';

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('MAIL_ENCRYPTION must be tls, ssl or empty.');
        $this->configuration();
    }

    public function testConfiguredValuesReachTheTransportConfiguration(): void
    {
        $_ENV['MAIL_TIMEOUT'] = '7';
        $_ENV['MAIL_DEBUG_LEVEL'] = '2';
        $configuration = $this->configuration();

        self::assertSame('127.0.0.1', $configuration->host);
        self::assertSame(1025, $configuration->port);
        self::assertSame('fixture', $configuration->username);
        self::assertSame('fixture', $configuration->password);
        self::assertSame('fixture@example.invalid', $configuration->fromAddress);
        self::assertSame('Fixture', $configuration->fromName);
        self::assertSame(7, $configuration->timeoutSeconds);
        self::assertSame(2, $configuration->debugLevel);
    }

    public function testOptionalSettingsKeepTheirDefaults(): void
    {
        $configuration = $this->configuration();

        self::assertNull($configuration->encryption);
        self::assertSame(10, $configuration->timeoutSeconds);
        self::assertSame(0, $configuration->debugLevel);
    }

    public function testEmptyCredentialsRemainAcceptedByTransportConfiguration(): void
    {
        $_ENV['MAIL_USERNAME'] = '';
        $_ENV['MAIL_PASSWORD'] = '';
        $configuration = $this->configuration();

        self::assertSame('', $configuration->username);
        self::assertSame('', $configuration->password);
    }

    public function testUnsetHostnameLeavesPhpMailerNamingUnchanged(): void
    {
        self::assertNull($this->configuration()->hostname);
    }

    public function testEmptyHostnameLeavesPhpMailerNamingUnchanged(): void
    {
        $_ENV['MAIL_HOSTNAME'] = '';

        self::assertNull($this->configuration()->hostname);
    }

    /** The value is opt-in and never derived: a sender domain does not become the hostname. */
    public function testHostnameIsNotDerivedFromTheSenderAddress(): void
    {
        $_ENV['MAIL_FROM_ADDRESS'] = 'sender@mailer.example.com';

        self::assertNull($this->configuration()->hostname);
    }

    #[DataProvider('validHostnames')]
    public function testConfiguredHostnameReachesTheTransportConfiguration(string $value, string $expected): void
    {
        $_ENV['MAIL_HOSTNAME'] = $value;

        self::assertSame($expected, $this->configuration()->hostname);
    }

    /** @return array<string, array{string, string}> */
    public static function validHostnames(): array
    {
        return [
            'subdomain' => ['mailer.example.com', 'mailer.example.com'],
            'two labels' => ['example.com', 'example.com'],
            'upper case is stored in lower case' => ['Mailer.Example.COM', 'mailer.example.com'],
        ];
    }

    #[DataProvider('invalidHostnames')]
    public function testInvalidHostnameFailsClearlyWhenSmtpIsResolved(string $value): void
    {
        $_ENV['MAIL_PASSWORD'] = 'secret-fixture-password';
        $_ENV['MAIL_HOSTNAME'] = $value;

        $failure = null;
        try {
            $this->configuration();
        } catch (\Throwable $caught) {
            $failure = $caught;
        }
        self::assertNotNull($failure, 'An invalid MAIL_HOSTNAME must be rejected.');

        $messages = [];
        $invalidArgument = false;
        for ($cause = $failure; $cause !== null; $cause = $cause->getPrevious()) {
            $messages[] = $cause->getMessage();
            $invalidArgument = $invalidArgument || $cause instanceof \InvalidArgumentException;
        }
        self::assertTrue($invalidArgument, 'The failure must be an InvalidArgumentException.');
        $named = array_filter($messages, static fn (string $message): bool => str_starts_with($message, 'MAIL_HOSTNAME '));
        self::assertNotSame([], $named, 'The failure must name MAIL_HOSTNAME.');
        foreach ($messages as $message) {
            self::assertStringNotContainsString('secret-fixture-password', $message);
            if (trim($value) !== '') {
                self::assertStringNotContainsString($value, $message, 'The rejected value is not echoed.');
            }
        }
    }

    /** @return array<string, array{string}> */
    public static function invalidHostnames(): array
    {
        return [
            'single label' => ['localhost'],
            'IPv4 address' => ['192.0.2.10'],
            'trailing dot' => ['mailer.example.com.'],
            'whitespace' => [' mailer.example.com'],
            'underscore' => ['mail_er.example.com'],
            'whitespace only' => [' '],
        ];
    }

    #[DataProvider('requiredSettings')]
    public function testMissingRequiredSettingFailsWhenSmtpIsResolved(string $name): void
    {
        unset($_ENV[$name]);

        try {
            $this->configuration();
            self::fail($name . ' must be required.');
        } catch (\Throwable $failure) {
            $messages = [];
            for ($cause = $failure; $cause !== null; $cause = $cause->getPrevious()) {
                $messages[] = $cause->getMessage();
            }
            self::assertContains($name . ' is required.', $messages);
        }
    }

    /** @return array<string, array{string}> */
    public static function requiredSettings(): array
    {
        $names = ['MAIL_HOST', 'MAIL_PORT', 'MAIL_USERNAME', 'MAIL_PASSWORD', 'MAIL_FROM_ADDRESS', 'MAIL_FROM_NAME'];

        return array_combine($names, array_map(static fn (string $name): array => [$name], $names));
    }

    private function configuration(): EmailTransportConfigDTO
    {
        $container = require dirname(__DIR__, 3) . '/config/container.php';
        self::assertInstanceOf(Container::class, $container);
        $configuration = $container->get(EmailTransportConfigDTO::class);
        self::assertInstanceOf(EmailTransportConfigDTO::class, $configuration);

        return $configuration;
    }
}
