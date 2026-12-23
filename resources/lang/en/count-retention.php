<?php

return [
  'description' => 'Keep only the latest backups and revisions.',
  'backups' => 'Number of backups to keep',
  'backups_help' => 'Applies to all completed system backups, including manual and uploaded backups.',
  'revisions' => 'Number of revisions to keep',
  'revisions_help' => 'Applies separately to each page, Shared Slot and site CSS/JavaScript history.',
  'help' => 'When a new backup or revision is saved successfully, older entries above this limit are deleted. Changing a limit applies on the next save.',
  'backup_summary' => 'Backup limit: :count. Older backups are deleted after a new backup completes.',
];
