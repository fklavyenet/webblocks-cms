<?php

namespace WebBlocks\Cms\Actions\ContactMessages;

use Illuminate\Support\Facades\DB;
use WebBlocks\Cms\Models\ContactMessage;
use WebBlocks\Cms\Support\Antispam\ContactAntispamService;

final class StoreContactMessage
{
  public function execute(array $attributes, ?int $elapsed): ContactMessage
  {
    return DB::transaction(function () use ($attributes, $elapsed): ContactMessage {
      $message = ContactMessage::create($attributes);
      app(ContactAntispamService::class)->prepare($message, $elapsed);

      return $message;
    });
  }
}
