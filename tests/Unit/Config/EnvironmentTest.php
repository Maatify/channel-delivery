<?php

declare(strict_types=1);

namespace Tests\Unit\Config;

use Maatify\ChannelDelivery\Config\Environment;
use PHPUnit\Framework\TestCase;

final class EnvironmentTest extends TestCase
{
    public function testStringReturnsTheConfiguredValue(): void
    {
        self::assertSame('smtp.example.test', Environment::string(['MAIL_HOST' => 'smtp.example.test'], 'MAIL_HOST'));
    }

    public function testStringUsesTheDefaultWhenMissingOrNull(): void
    {
        self::assertSame('', Environment::string([], 'MAIL_HOST'));
        self::assertSame('App', Environment::string(['APP_NAME' => null], 'APP_NAME', 'App'));
    }

    public function testStringKeepsAnExplicitEmptyValue(): void
    {
        self::assertSame('', Environment::string(['SUPPORT_EMAIL' => ''], 'SUPPORT_EMAIL', 'fallback'));
    }

    public function testStringConvertsScalarsAndRejectsNonScalars(): void
    {
        self::assertSame('587', Environment::string(['MAIL_PORT' => 587], 'MAIL_PORT'));
        self::assertSame('1', Environment::string(['FLAG' => true], 'FLAG'));
        self::assertSame('default', Environment::string(['LIST' => ['a']], 'LIST', 'default'));
    }

    public function testRequiredReturnsPresentValuesIncludingEmpty(): void
    {
        self::assertSame('smtp.example.test', Environment::required(['MAIL_HOST' => 'smtp.example.test'], 'MAIL_HOST'));
        self::assertSame('', Environment::required(['MAIL_PASSWORD' => ''], 'MAIL_PASSWORD'));
        self::assertSame('587', Environment::required(['MAIL_PORT' => 587], 'MAIL_PORT'));
    }

    public function testRequiredRejectsMissingNullOrNonScalar(): void
    {
        foreach ([[], ['MAIL_HOST' => null], ['MAIL_HOST' => ['x']]] as $environment) {
            try {
                Environment::required($environment, 'MAIL_HOST');
                self::fail('A missing required setting must be rejected.');
            } catch (\InvalidArgumentException $exception) {
                self::assertSame('MAIL_HOST is required.', $exception->getMessage());
            }
        }
    }

    public function testIntConvertsLikeTheFormerCast(): void
    {
        self::assertSame(587, Environment::int(['MAIL_PORT' => '587'], 'MAIL_PORT'));
        self::assertSame(0, Environment::int(['MAIL_PORT' => ''], 'MAIL_PORT', 25));
        self::assertSame(0, Environment::int(['MAIL_PORT' => 'invalid'], 'MAIL_PORT', 25));
    }

    public function testIntUsesTheDefaultWhenMissingOrNonScalar(): void
    {
        self::assertSame(10, Environment::int([], 'MAIL_TIMEOUT', 10));
        self::assertSame(10, Environment::int(['MAIL_TIMEOUT' => null], 'MAIL_TIMEOUT', 10));
        self::assertSame(10, Environment::int(['MAIL_TIMEOUT' => ['1']], 'MAIL_TIMEOUT', 10));
    }
}
