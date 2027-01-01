<?php

namespace WebBlocks\Cms\Support\Extensions\Ownership;

use RuntimeException;
use stdClass;

/** Portable v1 contract. Only the namespace differs in Extensions and CMS. */
final class RemovalManifest
{
  private const ID = '/\A[a-z][a-z0-9_-]{0,62}\z/';

  private const SQL_NAME = '/\A[a-z][a-z0-9_]{0,63}\z/';

  private const MIGRATION = '/\A[0-9]{4}_[0-9]{2}_[0-9]{2}_[0-9]{6}_[a-z][a-z0-9_]{0,150}\z/';

  private const VERSION = '/\A[0-9]{1,9}\.[0-9]{1,9}\.[0-9]{1,9}(?:-[a-zA-Z0-9.-]{1,34})?\z/';

  private const TYPES = [
    'table' => ['name', 'migration', 'previous_names', 'columns'],
    'migration' => ['name'],
    'file' => ['disk', 'directory', 'record', 'file_id'],
    'block' => ['key'], 'content_source' => ['key'], 'system_page' => ['key'],
    'setting' => ['key'], 'permission' => ['key'], 'job' => ['key'],
    'external' => ['service', 'responsible', 'check'],
  ];

  public static function read(string $json, ?string $handle = null, ?string $version = null, string $product = 'webblocks-cms'): array
  {
    $manifest = json_decode($json, false, 64);
    self::require($manifest instanceof stdClass);
    if (! property_exists($manifest, 'removal')) {
      return [];
    }

    self::require(strlen($json) <= 524288 && $product === 'webblocks-cms'
      && ($manifest->product ?? $product) === $product && ($manifest->host_product ?? $product) === $product);
    self::uniqueKeys($json);
    $owner = $manifest->handle ?? null;
    $release = $manifest->version ?? null;
    self::require(self::matches($owner, '/\A[a-z0-9]+(?:-[a-z0-9]+)*\z/') && strlen($owner) <= 128);
    self::require(self::matches($release, self::VERSION) && ($handle === null || $handle === $owner)
      && ($version === null || $version === $release));
    $section = $manifest->removal;
    self::shape($section, ['schema_version', 'resources']);
    self::require($section->schema_version === 1 && is_array($section->resources)
      && count($section->resources) > 0 && count($section->resources) <= 128);
    $resources = $seen = [];
    foreach ($section->resources as $item) {
      $type = $item->type ?? null;
      self::require(is_string($type) && isset(self::TYPES[$type]));
      self::shape($item, ['id', 'type', 'scope', 'sensitivity', 'retention', 'sharing', 'since', 'until', 'action', ...self::TYPES[$type]]);
      self::require(self::matches($item->id, self::ID) && ! isset($resources[$item->id]));
      self::require(in_array($item->scope, ['installation', 'site', 'user', 'external'], true)
        && in_array($item->sensitivity, ['public', 'internal', 'personal', 'sensitive'], true)
        && in_array($item->retention, ['keep', 'review'], true)
        && in_array($item->sharing, ['exclusive', 'shared', 'unknown'], true));
      self::require(self::matches($item->since, self::VERSION) && version_compare($release, $item->since, '>=')
        && ($item->until === null || (self::matches($item->until, self::VERSION) && version_compare($release, $item->until, '<'))));
      $action = match ($type) {
        'table', 'migration', 'file' => 'observe',
        'external' => 'manual',
        default => 'reference',
      };
      self::require($item->action === $action && ($item->scope === 'external') === ($type === 'external'));
      $key = self::identity($item, $owner);
      foreach ([$key, ...($item->previous_names ?? [])] as $name) {
        self::require(! isset($seen[$type][$name]));
        $seen[$type][$name] = true;
      }
      $resources[$item->id] = (array) $item;
    }
    foreach ($resources as $resource) {
      if ($resource['type'] === 'file') {
        self::require(($resources[$resource['record']]['type'] ?? null) === 'table');
      }
    }

    return $resources;
  }

  private static function identity(stdClass $item, string $owner): string
  {
    switch ($item->type) {
      case 'table':
        self::require(self::matches($item->name, self::SQL_NAME) && self::matches($item->migration, self::MIGRATION));
        foreach (['columns' => 128, 'previous_names' => 8] as $key => $limit) {
          $names = $item->{$key};
          self::require(is_array($names) && count($names) <= $limit);
          foreach ($names as $name) {
            self::require(self::matches($name, self::SQL_NAME));
          }
          self::require(count(array_unique($names)) === count($names));
        }
        self::require($item->columns !== []);

        return $item->name;
      case 'migration':
        self::require(self::matches($item->name, self::MIGRATION));

        return $item->name;
      case 'file':
        self::require($item->disk === 'local' && self::matches($item->record, self::ID)
          && self::matches($item->directory, '/\A[a-z][a-z0-9_-]{0,47}(?:\/[a-z][a-z0-9_-]{0,47}){0,2}\z/')
          && self::matches($item->file_id, '/\A[a-z0-9][a-z0-9_-]{0,79}(?:\.[a-z0-9]{1,10})?\z/'));

        return $owner.'/'.$item->directory.'/'.$item->file_id;
      case 'external':
        $checks = ['session' => 'review_sessions', 'browser' => 'review_storage', 'webhook' => 'review_endpoints',
          'payment' => 'review_subscriptions', 'connection' => 'review_access', 'worker' => 'review_workers'];
        self::require(is_string($item->service) && isset($checks[$item->service]) && $item->check === $checks[$item->service]
          && in_array($item->responsible, ['operator', 'provider', 'user'], true));

        return $item->service;
      default:
        self::require(self::matches($item->key, '/\A[a-z0-9][a-z0-9_-]*(?:(?:::|:|\.)[a-z0-9_-]+)*\z/')
          && strlen($item->key) <= 190);

        return $item->key;
    }
  }

  private static function matches(mixed $value, string $pattern): bool
  {
    return is_string($value) && preg_match($pattern, $value) === 1;
  }

  private static function shape(mixed $object, array $keys): void
  {
    self::require($object instanceof stdClass && count((array) $object) === count($keys)
      && array_diff($keys, array_keys((array) $object)) === []);
  }

  // json_decode silently overwrites duplicate members. Scan only key tokens in already valid JSON.
  private static function uniqueKeys(string $json): void
  {
    self::require(preg_match_all('/[{}]|"(?:[^"\\\\]++|\\\\.)*+"\\s*:?/', $json, $matches) !== false);
    $stack = [];
    foreach ($matches[0] as $token) {
      if ($token === '{') {
        $stack[] = [];
      } elseif ($token === '}') {
        array_pop($stack);
      } elseif (str_ends_with($token, ':')) {
        $key = json_decode(substr($token, 0, -1), flags: JSON_THROW_ON_ERROR);
        $level = count($stack) - 1;
        self::require(! isset($stack[$level][$key]));
        $stack[$level][$key] = true;
      }
    }
  }

  private static function require(bool $valid): void
  {
    if (! $valid) {
      throw new RuntimeException('Invalid removal declaration. Check the v1 resource fields, versions and identities.');
    }
  }
}
