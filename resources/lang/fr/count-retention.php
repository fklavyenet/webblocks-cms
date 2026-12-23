<?php

return [
  'description' => 'Conserver uniquement les dernières sauvegardes et révisions.',
  'backups' => 'Nombre de sauvegardes à conserver',
  'backups_help' => 'S’applique à toutes les sauvegardes système terminées, y compris les sauvegardes manuelles et téléversées.',
  'revisions' => 'Nombre de révisions à conserver',
  'revisions_help' => 'S’applique séparément à chaque page, emplacement partagé et historique CSS/JavaScript du site.',
  'help' => 'Après l’enregistrement réussi d’une nouvelle sauvegarde ou révision, les anciennes entrées dépassant cette limite sont supprimées. Toute modification de la limite s’applique au prochain enregistrement.',
  'backup_summary' => 'Nombre maximal de sauvegardes : :count. Après la création d’une nouvelle sauvegarde, les anciennes sauvegardes en surnombre sont supprimées.',
];
