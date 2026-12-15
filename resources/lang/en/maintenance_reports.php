<?php

return [
  'refresh_completed' => 'Checks and maintenance reports refreshed.',
  'refresh_pending' => 'A previous report request still holds an execution lock. Completion has not been confirmed. Review Jobs and automation before retrying; an abandoned lock expires automatically.',
  'cleanup_preview_stale' => 'Cleanup data changed after this report. Refresh storage and maintenance reports before choosing another cleanup action.',
  'refreshing' => 'Refreshing maintenance reports…',
  'cleanup_report_unavailable' => 'Storage and history figures are not available until the first report completes. Refresh storage and maintenance reports to generate it. Retention settings remain available in the next tab.',
  'cleanup_actions_unavailable' => 'Cleanup previews are not available until the first report completes. Refresh storage and maintenance reports to calculate eligible items before choosing a cleanup action.',
  'refresh_failed' => 'Reports could not be refreshed. The last completed report has been retained.',
  'missing' => 'Report not available yet.',
  'stale' => 'Last completed report: :time. These figures may be out of date.',
  'fresh' => 'Last completed report: :time.',
  'help' => 'Automatic report refresh is optional. Use System health to refresh maintenance reports and measure storage manually.',
  'validation_pending' => ':count backup archive validation(s) are pending. Cleanup eligibility is withheld until validation completes.',
];
