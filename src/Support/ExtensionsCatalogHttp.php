<?php

namespace WebBlocks\Cms\Support;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use RuntimeException;

final class ExtensionsCatalogHttp
{
  public function json(string $path, array $query, int $limit, ?array $legacyQuery = null): array
  {
    $response = $this->request()->acceptJson()->withOptions([
      'progress' => static function ($total, $downloaded) use ($limit): void {
        if ($total > $limit || $downloaded > $limit) {
          throw new RuntimeException('Extensions catalog response exceeded its size limit.');
        }
      },
    ])->get($this->url($path), $query);
    // Only opt-in callers retry a protocol validation rejection, once. Network,
    // server and malformed-response failures must not downgrade the request.
    if ($response->status() === 422 && $legacyQuery !== null) {
      return $this->json($path, $legacyQuery, $limit);
    }
    $result = $response->successful() && strlen($response->body()) <= $limit ? $response->json() : null;
    if (! is_array($result)) {
      throw new RuntimeException('Extensions catalog did not return a JSON object.');
    }

    return $result;
  }

  /** Metadata only; a missing catalog identity is not an update-check failure. */
  public function jsonBatch(array $paths, array $query, int $limit): array
  {
    $responses = Http::pool(function (Pool $pool) use ($paths, $query, $limit): void {
      foreach ($paths as $key => $path) {
        $this->request($pool->as($key))->acceptJson()->withOptions([
          'progress' => static function ($total, $downloaded) use ($limit): void {
            if ($total > $limit || $downloaded > $limit) {
              throw new RuntimeException('Extensions catalog response exceeded its size limit.');
            }
          },
        ])->get($this->url($path), $query);
      }
    }, concurrency: 5);
    $results = [];
    foreach ($responses as $key => $response) {
      if ($response instanceof Response && $response->notFound()) {
        continue;
      }
      if (! $response instanceof Response || ! $response->successful() || strlen($response->body()) > $limit
        || ! is_array($json = $response->json())) {
        throw new RuntimeException('Extensions catalog did not return valid metadata.');
      }
      $results[$key] = $json;
    }

    return $results;
  }

  public function download(string $path, mixed $file, int $size, string $checksum): void
  {
    $deadline = hrtime(true) + 15000000000;
    $response = $this->request()->withOptions(['stream' => true, 'read_timeout' => 5])->get($this->url($path));
    $body = $response->toPsrResponse()->getBody();
    try {
      if (! $response->successful()) {
        throw new RuntimeException('Extensions download did not return a successful response.');
      }

      $bytes = 0;
      $hash = hash_init('sha256');
      while (! $body->eof()) {
        $chunk = $body->read(min(65536, $size - $bytes + 1));
        $bytes += strlen($chunk);
        if ($chunk === '' || $bytes > $size || hrtime(true) > $deadline || fwrite($file, $chunk) !== strlen($chunk)) {
          throw new RuntimeException('Extensions download could not be read within its limits.');
        }
        hash_update($hash, $chunk);
      }

      if ($bytes !== $size || ! hash_equals($checksum, hash_final($hash)) || ! fflush($file)) {
        throw new RuntimeException('Extensions download failed integrity verification.');
      }
    } finally {
      $body->close();
    }
  }

  private function request(?PendingRequest $request = null): PendingRequest
  {
    return ($request ?? Http::withOptions([]))->connectTimeout(3)->timeout(15)->withoutRedirecting()->withHeaders(['Accept-Encoding' => 'identity']);
  }

  private function url(string $path): string
  {
    $base = ExtensionsCatalog::secureBaseUrl();
    if ($base === null) {
      throw new RuntimeException('Extensions catalog URL is unavailable.');
    }

    return $base.$path;
  }
}
