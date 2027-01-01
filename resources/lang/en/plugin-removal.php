<?php

return [
  'missing' => 'This block needs a plugin that is missing or disabled. Its content is retained.',
  'busy' => 'A worker is still processing this plugin. Wait for it to finish before disabling or removing the plugin.',
  'files' => 'A file changed or could not be safely removed. Check permissions, links and package contents before retrying.',
  'versions' => 'All installed code versions (:versions) and published plugin assets will be removed. Local rollback will no longer be available. Stored data will remain.',
  'external' => 'Check external schedules, webhooks, payment subscriptions, browser storage and remote sessions separately. No external service will be cancelled.',
  'restrict' => ':package blocks deletion because :count records reference this item through :field.',
  'cascade' => ':package will lose :count records linked through :field.',
  'detach' => ':package will retain :count records with :field cleared.',
  'token' => 'A plugin uses this token. You can still revoke access.',
  'usage' => 'Pages and shared slots using these blocks',
  'pause' => 'Pending tasks will pause. After reactivation, review deliveries and enable automation again.',
  'retired' => 'This run belongs to a previous activation. You can cancel it. Start a new run to continue.',
];
