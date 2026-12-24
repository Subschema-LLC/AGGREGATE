<?php

declare(strict_types=1);

namespace App\Delivery\Api;

use App\Features\TrafficClassification\ReceiveLogBatch\ReceiveLogBatch;
use App\Service\Cluster\ClusterGate;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\Routing\Attribute\Route;

/**
 * HTTPS endpoint for pushed access-log batches (e.g. Cloudflare Logpush or Workers).
 * Accepts up to 5 MiB plain or gzipped NDJSON authenticated by a per-website
 * write-only key. Never logs request bodies, keys, IP addresses, or User-Agents.
 */
#[AsController]
final class LogReceiveController
{
    public function __construct(
        private readonly ReceiveLogBatch $receiveBatch,
        private readonly LoggerInterface $logger,
        private readonly ?ClusterGate $cluster = null,
    ) {
    }

    #[Route('/api/logs/receive', name: 'api_logs_receive', methods: ['POST'])]
    public function __invoke(Request $request): Response
    {
        if (!$this->receiveBatch->isEnabled()) {
            return new JsonResponse(['error' => 'Not found.'], Response::HTTP_NOT_FOUND);
        }
        if ($this->cluster?->pauseReason() !== null) {
            return new JsonResponse(
                ['error' => 'Collection is paused on this server.'],
                Response::HTTP_SERVICE_UNAVAILABLE,
            );
        }

        $contentLength = $request->headers->get('Content-Length');
        $maxBytes = ReceiveLogBatch::MAX_COMPRESSED_BYTES;
        if ($contentLength !== null && (int) $contentLength > $maxBytes) {
            return new JsonResponse(
                ['error' => 'Request body exceeds 5 MiB limit.'],
                Response::HTTP_REQUEST_ENTITY_TOO_LARGE,
            );
        }

        $secret = self::extractKey($request);
        $requestedWebsite = trim((string) $request->query->get('website', ''));
        $encoding = (string) $request->headers->get('Content-Encoding', '');
        $now = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));

        try {
            $result = $this->receiveBatch->receive(
                $secret,
                $request->getContent(),
                $encoding,
                $requestedWebsite,
                $now,
            );
        } catch (\Throwable $error) {
            $this->logger->error('Log batch ingestion failed.', [
                'exception_class' => $error::class,
            ]);

            return new JsonResponse(
                ['error' => 'Could not save log batch.'],
                Response::HTTP_INTERNAL_SERVER_ERROR,
            );
        }

        return new JsonResponse($result->body, $result->status);
    }

    private static function extractKey(Request $request): string
    {
        $auth = trim((string) $request->headers->get('Authorization', ''));
        if (str_starts_with(strtolower($auth), 'bearer ')) {
            return trim(substr($auth, 7));
        }

        return trim((string) $request->headers->get('X-Aggregate-Log-Key', ''));
    }
}
