<?php

declare(strict_types=1);

namespace Maatify\ChannelDelivery\Config;

/**
 * Typed reads from an environment array ($_ENV is array<mixed>).
 *
 * A missing or non-scalar value yields the default; a scalar value is converted
 * with PHP's (string)/(int) rules, matching the casts the configuration used before
 * (for example an empty or non-numeric integer setting becomes 0).
 */
final class Environment
{
    /** @param array<mixed> $environment */
    public static function string(array $environment, string $name, string $default = ''): string
    {
        $value = $environment[$name] ?? $default;

        return is_scalar($value) ? (string) $value : $default;
    }

    /**
     * A setting the configuration cannot work without. It must be present; an
     * explicitly empty value is accepted and converted like string().
     *
     * @param array<mixed> $environment
     */
    public static function required(array $environment, string $name): string
    {
        $value = $environment[$name] ?? null;
        if (!is_scalar($value)) {
            throw new \InvalidArgumentException(sprintf('%s is required.', $name));
        }

        return (string) $value;
    }

    /** @param array<mixed> $environment */
    public static function int(array $environment, string $name, int $default = 0): int
    {
        $value = $environment[$name] ?? $default;

        return is_scalar($value) ? (int) $value : $default;
    }

}
