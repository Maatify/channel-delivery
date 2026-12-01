<?php

declare(strict_types=1);

namespace Tests\Unit\Http;

use Maatify\ChannelDelivery\Http\ClientIpResolver;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class ClientIpResolverTest extends TestCase
{
    /** @return iterable<string, array{list<string>, string, string, ?string}> */
    public static function requests(): iterable
    {
        // trusted proxies, REMOTE_ADDR, X-Forwarded-For, expected client
        yield 'no proxy configured: peer, header ignored' => [[], '203.0.113.5', '198.51.100.1', '203.0.113.5'];
        yield 'untrusted peer: header ignored' => [['127.0.0.1'], '203.0.113.5', '198.51.100.1', '203.0.113.5'];
        yield 'trusted peer, single hop' => [['127.0.0.1'], '127.0.0.1', '198.51.100.1', '198.51.100.1'];
        yield 'client-prepended entries are ignored' => [['127.0.0.1'], '127.0.0.1', '198.51.100.9, 203.0.113.7', '203.0.113.7'];
        yield 'two trusted proxies' => [['127.0.0.1', '10.0.0.2'], '127.0.0.1', '198.51.100.1, 10.0.0.2', '198.51.100.1'];
        yield 'trusted peer, blank header' => [['127.0.0.1'], '127.0.0.1', '   ', null];
        yield 'trusted peer, no header' => [['127.0.0.1'], '127.0.0.1', '', null];
        yield 'only trusted proxies in the chain' => [['127.0.0.1', '10.0.0.2'], '127.0.0.1', '10.0.0.2', null];
        yield 'the peer itself forwarded' => [['127.0.0.1'], '127.0.0.1', '127.0.0.1', null];
        yield 'malformed nearest hop' => [['127.0.0.1'], '127.0.0.1', '198.51.100.1, garbage', null];
        yield 'empty nearest hop' => [['127.0.0.1'], '127.0.0.1', '198.51.100.1,', null];
        yield 'port in hop' => [['127.0.0.1'], '127.0.0.1', '198.51.100.1:443', null];
        yield 'malformed hop left of the client is not read' => [['127.0.0.1'], '127.0.0.1', 'garbage, 198.51.100.1', '198.51.100.1'];
        yield 'invalid peer' => [['127.0.0.1'], 'not-an-ip', '198.51.100.1', null];
        yield 'empty peer' => [[], '', '', null];
        yield 'ipv6 proxy in another notation' => [['::1'], '0:0:0:0:0:0:0:1', '2001:db8::7', '2001:db8::7'];
        yield 'ipv4-mapped peer is a trusted ipv4 proxy' => [['127.0.0.1'], '::ffff:127.0.0.1', '198.51.100.1', '198.51.100.1'];
        yield 'ipv6 client canonicalised' => [['127.0.0.1'], '127.0.0.1', '2001:0DB8:0000::0001', '2001:db8::1'];
    }

    /** @param list<string> $trusted */
    #[Test]
    #[DataProvider('requests')]
    public function testResolvesTheClient(array $trusted, string $remote, string $forwarded, ?string $expected): void
    {
        $this->assertSame($expected, (new ClientIpResolver($trusted))->resolve($remote, $forwarded));
    }

    /** @return iterable<string, array{string}> */
    public static function invalidProxies(): iterable
    {
        yield 'cidr' => ['10.0.0.0/8'];
        yield 'hostname' => ['proxy.local'];
        yield 'with port' => ['127.0.0.1:80'];
        yield 'empty' => [''];
    }

    #[Test]
    #[DataProvider('invalidProxies')]
    public function testRejectsAnInvalidTrustedProxy(string $proxy): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new ClientIpResolver([$proxy]);
    }

    #[Test]
    public function testCanonicalForms(): void
    {
        $this->assertSame('192.0.2.1', ClientIpResolver::canonical(' 192.0.2.1 '));
        $this->assertSame('192.0.2.1', ClientIpResolver::canonical('::ffff:192.0.2.1'));
        $this->assertSame('2001:db8::1', ClientIpResolver::canonical('2001:0DB8::0:1'));
        $this->assertNull(ClientIpResolver::canonical('192.0.2.256'));
        $this->assertNull(ClientIpResolver::canonical(''));
    }

    /** @return iterable<string, array{string, list<string>|null}> */
    public static function settings(): iterable
    {
        // setting => trusted proxies it yields, or null when it must be rejected
        yield 'empty: direct' => ['', []];
        yield 'single' => ['127.0.0.2', ['127.0.0.2']];
        yield 'two with spaces' => ['127.0.0.2, 10.0.0.5', ['127.0.0.2', '10.0.0.5']];
        yield 'blank' => [' ', null];
        yield 'tab' => ["\t", null];
        yield 'only a comma' => [',', null];
        yield 'only separators' => [' , , ', null];
        yield 'trailing comma' => ['127.0.0.2,', null];
        yield 'leading comma' => [',127.0.0.2', null];
        yield 'empty entry inside' => ['127.0.0.2,,127.0.0.3', null];
        yield 'not an address' => ['127.0.0.2, proxy', null];
    }

    /** @param list<string>|null $trusted */
    #[Test]
    #[DataProvider('settings')]
    public function testSettingFormatIsStrict(string $setting, ?array $trusted): void
    {
        $failure = null;
        $resolver = null;
        try {
            $resolver = new ClientIpResolver(ClientIpResolver::parseSetting($setting));
        } catch (\InvalidArgumentException $caught) {
            $failure = $caught;
        }

        if ($trusted === null) {
            $this->assertNotNull($failure, 'Accepted the setting ' . json_encode($setting));
            $this->assertStringContainsString('TRUSTED_PROXIES', $failure->getMessage());

            return;
        }
        $this->assertNull($failure, (string) $failure?->getMessage());
        $this->assertNotNull($resolver);
        // Behaviour proves which proxies are trusted: a trusted peer's header is used.
        foreach ($trusted as $proxy) {
            $this->assertSame('198.51.100.1', $resolver->resolve($proxy, '198.51.100.1'));
        }
        if ($trusted === []) {
            $this->assertSame('127.0.0.2', $resolver->resolve('127.0.0.2', '198.51.100.1'), 'Empty means direct connections.');
        }
    }
}
