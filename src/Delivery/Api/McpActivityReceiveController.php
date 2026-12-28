<?php

declare(strict_types=1);

namespace App\Delivery\Api;

use App\Features\McpActivity\ReceiveActivity\ReceiveActivity;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\Routing\Attribute\Route;

/**
 * HTTPS endpoint where a website's MCP server sends its activity
 * (docs/MCP-ACTIVITY.md), authenticated by a per-website write-only key. Never
 * logs request bodies, keys, IP addresses or User-Agents. In a cluster the
 * administration server serves it, because the keys are in config/secrets,
 * which never leaves that server.
 */
#[AsController]
final class McpActivityReceiveController
{
    public function __construct(
        private readonly ReceiveActivity $activity,
        private readonly LoggerInterface $logger,
    ) {
    }

    #[Route('/api/mcp/receive', name: 'api_mcp_activity_receive', methods: ['POST'])]
    public function __invoke(Request $request): Response
    {
        if (!$this->activity->isEnabled()) {
            return new JsonResponse(['error' => 'Not found.'], Response::HTTP_NOT_FOUND);
        }
        $headers = $request->headers;
        if ((int) $headers->get('Content-Length', '0') > ReceiveActivity::MAX_BYTES) {
            return new JsonResponse(
                ['error' => 'Request body exceeds the 64 KiB limit.'],
                Response::HTTP_REQUEST_ENTITY_TOO_LARGE,
            );
        }
        $scheme = (string) $headers->get('Authorization', '');
        $secret = preg_match('/^Bearer[ \t]+(\S+)[ \t]*$/iD', $scheme, $found) === 1
            ? $found[1]
            : '';
        try {
            $result = $this->activity->receive(
                $secret,
                (string) $headers->get('X-Aggregate-Batch-Id', ''),
                $request->getContent(),
                (string) $headers->get('Content-Encoding', ''),
                new \DateTimeImmutable('now', new \DateTimeZone('UTC')),
            );
        } catch (\Throwable $error) {
            $this->logger->error('An MCP activity batch could not be stored.', [
                'exception_class' => $error::class,
            ]);

            return new JsonResponse(
                ['error' => 'Could not store the batch.'],
                Response::HTTP_INTERNAL_SERVER_ERROR,
            );
        }

        return new JsonResponse($result->body, $result->status, $result->headers);
    }
}
