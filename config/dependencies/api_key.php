<?php

declare(strict_types=1);

use Maatify\ChannelDelivery\ApiKey\ApiKeyRepository;
use Maatify\ChannelDelivery\ApiKey\ApiKeyRepositoryInterface;
use Maatify\ChannelDelivery\Http\ClientIpResolver;
use Maatify\ChannelDelivery\Http\Middleware\ApiKeyMiddleware;
use Psr\Http\Message\ResponseFactoryInterface;
use Slim\Psr7\Factory\ResponseFactory;

use function DI\autowire;
use function DI\factory;
use function DI\get;

return [

    ResponseFactoryInterface::class => autowire(ResponseFactory::class),

    ApiKeyRepository::class          => autowire(ApiKeyRepository::class),
    ApiKeyRepositoryInterface::class => get(ApiKeyRepository::class),

    // TRUSTED_PROXIES: unset or empty for direct connections, otherwise a comma-separated
    // list of exact proxy IP addresses (ClientIpResolver::parseSetting). Any other type or
    // format fails here (fail closed) instead of being repaired or disabling proxy trust.
    ApiKeyMiddleware::class => factory(function (
        ApiKeyRepositoryInterface $repository,
        ResponseFactoryInterface $responseFactory,
    ): ApiKeyMiddleware {
        $raw = array_key_exists('TRUSTED_PROXIES', $_ENV) ? $_ENV['TRUSTED_PROXIES'] : '';
        if (!is_string($raw)) {
            throw new \InvalidArgumentException('TRUSTED_PROXIES must be a string of comma-separated IP addresses.');
        }

        return new ApiKeyMiddleware(
            repository:      $repository,
            responseFactory: $responseFactory,
            trustedProxies:  ClientIpResolver::parseSetting($raw),
        );
    }),

];