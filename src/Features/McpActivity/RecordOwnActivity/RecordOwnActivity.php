<?php

declare(strict_types=1);

namespace App\Features\McpActivity\RecordOwnActivity;

use App\Entities\McpActivity\ActivityAccess;
use App\Entities\McpActivity\ActivityStore;
use App\Entities\McpActivity\OwnWebsite;
use App\Entities\TrafficClass\LogRequestRules;
use Psr\Log\LoggerInterface;

/**
 * Counts what AI assistants ask of Aggregate's own MCP server, under the website
 * chosen for it and by that website's rules. It stores directly instead of sending
 * to the receiving endpoint, which is on this same server. An assistant is answered
 * even when its request cannot be counted.
 */
final class RecordOwnActivity
{
    public function __construct(
        private readonly OwnWebsite $website,
        private readonly ActivityAccess $access,
        private readonly LogRequestRules $rules,
        private readonly ActivityStore $store,
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * @param array<mixed>         $message the request
     * @param array<string, mixed> $answer  the server's answer to it
     * @param string|null          $app     the name the app signed in with, if it did
     */
    public function record(
        array $message,
        array $answer,
        ?string $app,
        \DateTimeImmutable $now,
    ): void {
        try {
            $this->store($message, $answer, $app, $now);
        } catch (\Throwable $error) {
            $this->logger->warning('A request to the MCP server could not be counted.', [
                'exception_class' => $error::class,
            ]);
        }
    }

    /**
     * @param array<mixed>         $message
     * @param array<string, mixed> $answer
     */
    private function store(
        array $message,
        array $answer,
        ?string $app,
        \DateTimeImmutable $now,
    ): void {
        if (!$this->access->isFeatureEnabled()) {
            return;
        }
        $website = $this->website->token();
        if ($website === null || $this->access->rejectionReason($website) !== null) {
            return;
        }
        $activity = OwnRequest::read($message, $answer, $app);
        $path = $activity === null ? null : $this->rules->sanitize($activity->path);
        if ($activity === null || $path === null || $this->rules->isExcluded($website, $path)) {
            return;
        }
        $this->store->save($website, $activity->at($path), $now);
    }
}
