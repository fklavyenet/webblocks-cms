<?php

namespace WebBlocks\Cms\Support\Admin;

use Carbon\CarbonImmutable;
use DateTimeInterface;

final class AdminDate
{
  public static function value(DateTimeInterface|string|int|null $value, ?string $sourceTimezone = null): ?CarbonImmutable
  {
    if ($value === null || $value === '') {
      return null;
    }

    $date = match (true) {
      $value instanceof DateTimeInterface => CarbonImmutable::instance($value),
      is_int($value) => CarbonImmutable::createFromTimestampUTC($value),
      default => CarbonImmutable::parse($value, $sourceTimezone ?? config('app.timezone', 'UTC')),
    };

    return $date->setTimezone(config('app.timezone', 'UTC'));
  }

  public static function label(DateTimeInterface|string|int|null $value, bool $seconds = false, string $missing = 'not_recorded'): string
  {
    return self::value($value)?->format($seconds ? 'Y-m-d H:i:s' : 'Y-m-d H:i')
      ?? __('webblocks-cms::dates.'.$missing);
  }
}
