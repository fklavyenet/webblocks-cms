<?php

return [
  'description' => 'Nur die neuesten Sicherungen und Revisionen aufbewahren.',
  'backups' => 'Anzahl aufzubewahrender Sicherungen',
  'backups_help' => 'Gilt für alle abgeschlossenen Systemsicherungen, einschließlich manueller und hochgeladener Sicherungen.',
  'revisions' => 'Anzahl aufzubewahrender Revisionen',
  'revisions_help' => 'Gilt jeweils separat für jede Seite, jeden Shared Slot und den CSS-/JavaScript-Verlauf der Website.',
  'help' => 'Nach dem erfolgreichen Speichern einer neuen Sicherung oder Revision werden ältere Einträge oberhalb dieses Limits gelöscht. Ein geändertes Limit gilt ab dem nächsten Speichern.',
  'backup_summary' => 'Maximale Anzahl der Sicherungen: :count. Nach Abschluss einer neuen Sicherung werden ältere überzählige Sicherungen gelöscht.',
];
