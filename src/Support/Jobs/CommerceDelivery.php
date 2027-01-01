<?php

namespace WebBlocks\Cms\Support\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Queue;
use WebBlocks\Cms\Support\Plugins\PluginRegistry;

/** Stable queue envelope. Only a fixed, active provider can claim the outbox row. */
final class CommerceDelivery implements ShouldQueue
{
  use Dispatchable, InteractsWithQueue, Queueable;

  public const OWNER = 'webblocks-commerce';

  private const LEGACY = 'WebBlocks\\Commerce\\Jobs\\DeliverIntegration';

  private static bool $tagging = false;

  public int $tries = 5;

  public static function tagLegacyEnvelopes(): void
  {
    if (self::$tagging) {
      return;
    }
    self::$tagging = true;
    Queue::createPayloadUsing(static function ($connection, $queue, $payload): array {
      $command = $payload['data']['command'] ?? null;
      if (! is_object($command) || get_class($command) !== self::LEGACY) {
        return [];
      }

      return ['cms_commerce_generation' => app(PluginRegistry::class)->jobGeneration(self::OWNER)];
    });
  }

  public function __construct(public readonly int $outboxId, public readonly ?string $generation) {}

  public function handle(): void
  {
    $plugins = app(PluginRegistry::class);
    if (! PluginJobs::accepts(self::OWNER, $this->generation)
      || $plugins->jobGeneration(self::OWNER) !== $this->generation || ! $plugins->isActive(self::OWNER)) {
      return;
    }
    $service = 'WebBlocks\\Commerce\\Support\\Integrations\\Runtime\\Deliveries';
    if (method_exists($service, 'deliverQueued') && app($service)->deliverQueued($this->outboxId) && $this->job) {
      $this->release([15, 45, 120, 300][min(3, max(0, $this->attempts() - 1))]);
    }
  }

  public static function guardLegacy(JobProcessing $event): void
  {
    // Match Laravel's envelope only. Do not deserialize a command to look for an ID.
    $payload = $event->job->payload();
    if (($payload['data']['commandName'] ?? null) !== self::LEGACY) {
      return;
    }
    $plugins = app(PluginRegistry::class);
    $generation = $payload['cms_commerce_generation'] ?? null;
    if (($generation !== null && ! is_string($generation)) || ! PluginJobs::accepts(self::OWNER, $generation)
      || $plugins->jobGeneration(self::OWNER) !== $generation || ! $plugins->isActive(self::OWNER) || ! class_exists(self::LEGACY)) {
      // The durable outbox remains available for review or explicit, current-generation dispatch.
      $event->job->delete();
    }
  }
}
