<?php

declare(strict_types=1);

use Maatify\ChannelDelivery\Database\PdoConnectionFactory;
use Maatify\ChannelDelivery\Email\AtomicEmailConnectionFactory;
use Maatify\ChannelDelivery\Email\AtomicEmailGateway;
use Maatify\ChannelDelivery\Email\SyntheticEmailGateway;
use Maatify\Crypto\DX\CryptoProvider;
use Maatify\Crypto\Contract\CryptoContextProviderInterface;
use Maatify\EmailDelivery\Synthetic\SyntheticEmailRecorderInterface;
use Maatify\EmailDelivery\Synthetic\SyntheticEmailMaintenanceInterface;
use Maatify\ChannelDelivery\Email\ConsumerNamespaceRepositoryInterface;
use Maatify\ChannelDelivery\Email\PdoConsumerNamespaceRepository;
use Maatify\EmailDelivery\Queue\IdempotentEmailQueueWriterInterface;
use Maatify\EmailDelivery\Queue\EmailEnqueueReceiptReaderInterface;
use Maatify\EmailDelivery\Config\EmailTransportConfigDTO;
use Maatify\EmailDelivery\Queue\EmailQueueWriterInterface;
use Maatify\EmailDelivery\Queue\PdoEmailQueueWriter;
use Maatify\EmailDelivery\Renderer\EmailRendererInterface;
use Maatify\EmailDelivery\Renderer\TwigEmailRenderer;
use Maatify\EmailDelivery\Transport\EmailTransportInterface;
use Maatify\EmailDelivery\Transport\SmtpEmailTransport;
use Maatify\EmailDelivery\Worker\EmailQueueWorker;
use Maatify\ChannelDelivery\Config\Environment;
use Maatify\ChannelDelivery\Worker\EmailQueueWorkerFactory;
use Maatify\ChannelDelivery\Worker\EmailWorkerRunner;
use Psr\Log\LoggerInterface;

use function DI\autowire;
use function DI\factory;
use function DI\get;

return [

    // ── SMTP Config ───────────────────────────────────────────
    // MAIL_HOST, MAIL_PORT, MAIL_USERNAME, MAIL_PASSWORD, MAIL_FROM_ADDRESS and MAIL_FROM_NAME
    // are required (docs/reference/configuration.md); a missing one fails when SMTP is resolved.
    // MAIL_HOSTNAME is opt-in: unset or empty passes null and keeps PHPMailer's own naming. It is
    // never derived from the sender address and has no default (docs/reference/configuration.md#smtp-host-identity).
    EmailTransportConfigDTO::class   => factory(function (): EmailTransportConfigDTO {
        $encryption = $_ENV['MAIL_ENCRYPTION'] ?? null;
        if (!in_array($encryption, ['tls', 'ssl', '', null], true)) {
            throw new InvalidArgumentException('MAIL_ENCRYPTION must be tls, ssl or empty.');
        }

        $hostname = Environment::string($_ENV, 'MAIL_HOSTNAME');
        $hostname = $hostname === '' ? null : $hostname;

        $settings = [
            'host'           => Environment::required($_ENV, 'MAIL_HOST'),
            'port'           => (int) Environment::required($_ENV, 'MAIL_PORT'),
            'username'       => Environment::required($_ENV, 'MAIL_USERNAME'),
            'password'       => Environment::required($_ENV, 'MAIL_PASSWORD'),
            'fromAddress'    => Environment::required($_ENV, 'MAIL_FROM_ADDRESS'),
            'fromName'       => Environment::required($_ENV, 'MAIL_FROM_NAME'),
            'encryption'     => $encryption,
            'timeoutSeconds' => Environment::int($_ENV, 'MAIL_TIMEOUT', 10),
            'debugLevel'     => Environment::int($_ENV, 'MAIL_DEBUG_LEVEL'),
        ];

        try {
            return new EmailTransportConfigDTO(...$settings, hostname: $hostname);
        } catch (InvalidArgumentException $invalid) {
            // Only the hostname is validated by the constructor; its message never contains the value.
            throw new InvalidArgumentException('MAIL_HOSTNAME is invalid: ' . $invalid->getMessage(), 0, $invalid);
        }
    }),

    // ── Transport ─────────────────────────────────────────────
    SmtpEmailTransport::class        => autowire(SmtpEmailTransport::class),
    EmailTransportInterface::class   => get(SmtpEmailTransport::class),

    // ── Renderer ──────────────────────────────────────────────
    TwigEmailRenderer::class         => factory(function (): TwigEmailRenderer {
        $root = dirname(__DIR__, 2);
        $appName = Environment::string($_ENV, 'APP_NAME', 'App');

        return new TwigEmailRenderer(
            templatesPath: $root . '/templates',
            globals    : [
                'app_name'      => $appName,
                'support_email' => Environment::string($_ENV, 'SUPPORT_EMAIL'),
                'brand_name_ar' => Environment::string($_ENV, 'APP_BRAND_NAME_AR', $appName),
                'brand_name_en' => Environment::string($_ENV, 'APP_BRAND_NAME_EN', $appName),
            ],
            cachePath: $root . '/var/cache/twig',
        );
    }),
    EmailRendererInterface::class    => get(TwigEmailRenderer::class),

    // ── Queue Writer ──────────────────────────────────────────
    PdoEmailQueueWriter::class       => autowire(PdoEmailQueueWriter::class),
    EmailQueueWriterInterface::class => get(PdoEmailQueueWriter::class),

    // v2 owns a separate UTC session. Never change the clock/transaction of legacy PDO::class.
    AtomicEmailConnectionFactory::class => factory(function (): AtomicEmailConnectionFactory {
        return new AtomicEmailConnectionFactory(static function (): PDO {
            $dsn = sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
                Environment::string($_ENV, 'DB_HOST', '127.0.0.1'), Environment::string($_ENV, 'DB_PORT', '3306'), Environment::string($_ENV, 'DB_DATABASE', 'channel_delivery'));
            $pdo = new PDO($dsn, Environment::string($_ENV, 'DB_USERNAME'), Environment::string($_ENV, 'DB_PASSWORD'), [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES => false,
            ]);
            $pdo->exec("SET SESSION time_zone = '+00:00'");
            return $pdo;
        });
    }),
    AtomicEmailGateway::class => autowire(AtomicEmailGateway::class),
    IdempotentEmailQueueWriterInterface::class => get(AtomicEmailGateway::class),
    EmailEnqueueReceiptReaderInterface::class => get(AtomicEmailGateway::class),
    ConsumerNamespaceRepositoryInterface::class => autowire(PdoConsumerNamespaceRepository::class),

    // Optional no-send path. Explicit retention is validated when recording/maintenance is used.
    SyntheticEmailGateway::class => factory(function (AtomicEmailConnectionFactory $connections, CryptoProvider $crypto, CryptoContextProviderInterface $contexts): SyntheticEmailGateway {
        return new SyntheticEmailGateway($connections, $crypto, $contexts, Environment::string($_ENV, 'SYNTHETIC_EMAIL_RETENTION_SECONDS'));
    }),
    SyntheticEmailRecorderInterface::class => get(SyntheticEmailGateway::class),
    SyntheticEmailMaintenanceInterface::class => get(SyntheticEmailGateway::class),

    // ── Worker ────────────────────────────────────────────────
    EmailQueueWorkerFactory::class => factory(function (
        CryptoProvider $crypto,
        EmailRendererInterface $renderer,
        EmailTransportInterface $transport,
        CryptoContextProviderInterface $contexts,
        LoggerInterface $logger,
    ): EmailQueueWorkerFactory {
        return new EmailQueueWorkerFactory(
            $crypto,
            $renderer,
            $transport,
            $contexts,
            $logger,
            EmailQueueWorkerFactory::leaseSeconds($_ENV['EMAIL_PROCESSING_LEASE_SECONDS'] ?? null),
        );
    }),
    EmailQueueWorker::class => factory(function (
        PdoConnectionFactory $connections,
        EmailQueueWorkerFactory $workers,
    ): EmailQueueWorker {
        return $workers->create($connections->createForWorker(...));
    }),
    EmailWorkerRunner::class => factory(function (
        PdoConnectionFactory $connections,
        EmailQueueWorkerFactory $workers,
        LoggerInterface $logger,
    ): EmailWorkerRunner {
        return new EmailWorkerRunner($connections->createForWorker(...), $workers->create(...), $logger);
    }),

];
