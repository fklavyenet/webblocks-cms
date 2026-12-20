<?php

return [
  'title' => 'Cleanup actions',
  'category' => 'Category',
  'eligible_items' => 'Eligible items',
  'reclaimable_space' => 'Reclaimable space',
  'total' => 'Total',
  'protection_help' => 'Retention and protection rules apply to all categories. Original media files are kept.',
  'confirm_title' => 'Clean up all categories?',
  'confirm_help' => 'Permanently remove eligible items from all six categories under the current retention policy.',
  'completed' => 'Cleanup completed',
  'incomplete' => 'Cleanup incomplete',
  'failure_busy' => 'Cleanup could not run because another operation holds its execution lock. Review Jobs and automation before retrying.',
  'failure_schema_missing' => 'Cleanup could not run because required database migrations are missing.',
  'failure_delete_failed' => 'An eligible file or workspace could not be fully removed. Ask the hosting administrator to check filesystem permissions and application logs.',
  'failure_failed' => 'Cleanup failed. Review the latest run in Jobs and automation and the application logs for the cause.',
  'remaining_help' => 'This table shows the remaining eligible items in the latest report. After cleanup, the result above shows what was removed; the table shows what is still eligible. Eligibility is checked again when cleanup runs.',
];
