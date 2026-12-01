<?php

declare(strict_types=1);

namespace Maatify\ChannelDelivery\Http;

/**
 * Derives the client IP used by the per-key IP allowlist.
 *
 * The direct peer (REMOTE_ADDR) is authoritative. Without trusted proxies it is the
 * client. When the direct peer is explicitly trusted ingress, X-Forwarded-For is read
 * from the right: each trusted hop appends the address it received the request from, so
 * the nearest untrusted address is the client. Entries to its left were sent by the
 * client and are never trusted.
 *
 * A request from trusted ingress must carry an independent client identity. When it
 * cannot be determined (no or empty X-Forwarded-For, a malformed entry in the part that
 * is read, or only trusted hops in the chain) the resolver returns null and the request
 * must be refused (fail closed); it is never attributed to the ingress itself.
 *
 * This only holds if the deployment keeps trusted ingress exclusive: no untrusted path may
 * be able to connect from a trusted address. The deployment chooses and qualifies how it
 * enforces that (see docs/how-to/reverse-proxy.md, "Trust contract").
 *
 * Addresses are compared in canonical form, so 2001:db8::1 and 2001:0db8:0:0:0:0:0:1
 * are the same address, and an IPv4-mapped IPv6 address (::ffff:192.0.2.1) is its IPv4
 * address. CIDR ranges are not supported.
 */
final readonly class ClientIpResolver
{
    /** @var array<string, true> canonical trusted proxy addresses */
    private array $trusted;

    /**
     * @param list<string> $trustedProxies exact proxy IP addresses
     *
     * @throws \InvalidArgumentException when an entry is not an IP address
     */
    public function __construct(array $trustedProxies = [])
    {
        $trusted = [];
        foreach ($trustedProxies as $proxy) {
            $canonical = self::canonical($proxy);
            if ($canonical === null) {
                throw new \InvalidArgumentException(sprintf('TRUSTED_PROXIES contains an entry that is not an IP address: "%s".', $proxy));
            }
            $trusted[$canonical] = true;
        }
        $this->trusted = $trusted;
    }

    /**
     * Parses TRUSTED_PROXIES. Only an empty string means "no proxy" (direct connections).
     * Otherwise the value must be one or more exact IP addresses separated by commas;
     * spaces around an address are allowed, but an empty or blank entry (" ", ",",
     * "127.0.0.1,", "a,,b") is rejected instead of being dropped, so a broken setting
     * can never silently turn proxy trust off or change which proxies are trusted.
     *
     * Returns the entries; each is then validated as an IP address by the constructor.
     *
     * @return list<string>
     *
     * @throws \InvalidArgumentException when the setting is not in that format
     */
    public static function parseSetting(string $setting): array
    {
        if ($setting === '') {
            return [];
        }
        $entries = array_map('trim', explode(',', $setting));
        foreach ($entries as $entry) {
            if ($entry === '') {
                throw new \InvalidArgumentException('TRUSTED_PROXIES must be empty or a comma-separated list of IP addresses without empty entries.');
            }
        }

        return $entries;
    }

    /** The client's canonical IP address, or null when it cannot be determined. */
    public function resolve(string $remoteAddr, string $forwardedFor): ?string
    {
        $peer = self::canonical($remoteAddr);
        if ($peer === null || !isset($this->trusted[$peer])) {
            return $peer;
        }

        if (trim($forwardedFor) === '') {
            return null;
        }

        $hops = array_map('trim', explode(',', $forwardedFor));
        for ($index = count($hops) - 1; $index >= 0; --$index) {
            $hop = self::canonical($hops[$index]);
            if ($hop === null) {
                return null;
            }
            if (!isset($this->trusted[$hop])) {
                return $hop;
            }
        }

        // Only trusted proxies in the chain: no independent client identity.
        return null;
    }

    /** Canonical text form of an IP address, or null when the value is not one. */
    public static function canonical(string $address): ?string
    {
        $address = trim($address);
        if (filter_var($address, FILTER_VALIDATE_IP) === false) {
            return null;
        }
        $binary = inet_pton($address);
        if ($binary === false) {
            return null;
        }
        // ::ffff:a.b.c.d is the IPv4 address a.b.c.d.
        if (strlen($binary) === 16 && str_starts_with($binary, str_repeat("\0", 10) . "\xff\xff")) {
            $binary = substr($binary, 12);
        }
        $text = inet_ntop($binary);

        return $text === false ? null : $text;
    }
}
