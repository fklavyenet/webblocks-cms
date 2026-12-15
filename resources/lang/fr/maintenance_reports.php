<?php

return [
  'refresh_completed' => 'Les vérifications et les rapports de maintenance ont été actualisés.',
  'refresh_pending' => 'Une demande de rapport précédente détient encore un verrou d’exécution. Sa fin n’a pas été confirmée. Consultez les tâches et l’automatisation avant de réessayer ; un verrou abandonné expire automatiquement.',
  'cleanup_preview_stale' => 'Les données de nettoyage ont changé depuis ce rapport. Actualisez les rapports de stockage et de maintenance avant de choisir une autre action de nettoyage.',
  'refreshing' => 'Actualisation des rapports de maintenance…',
  'cleanup_report_unavailable' => 'Les données de stockage et d’historique seront disponibles après le premier rapport. Actualisez les rapports de stockage et de maintenance pour le générer. Les paramètres de conservation restent disponibles dans l’onglet suivant.',
  'cleanup_actions_unavailable' => 'Les aperçus de nettoyage seront disponibles après le premier rapport. Actualisez les rapports de stockage et de maintenance pour calculer les éléments éligibles avant de choisir une action de nettoyage.',
  'refresh_failed' => 'Les rapports n’ont pas pu être actualisés. Le dernier rapport terminé a été conservé.',
  'missing' => 'Le rapport n’est pas encore disponible.',
  'stale' => 'Dernier rapport terminé : :time. Ces valeurs peuvent être obsolètes.',
  'fresh' => 'Dernier rapport terminé : :time.',
  'help' => 'L’actualisation automatique des rapports est facultative. Utilisez Santé du système pour actualiser les rapports de maintenance et mesurer le stockage manuellement.',
  'validation_pending' => 'La validation de :count archive(s) de sauvegarde est en attente. L’éligibilité au nettoyage reste suspendue jusqu’à sa fin.',
];
