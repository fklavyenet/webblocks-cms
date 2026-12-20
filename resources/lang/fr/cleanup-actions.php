<?php

return [
  'title' => 'Actions de nettoyage',
  'category' => 'Catégorie',
  'eligible_items' => 'Éléments pouvant être supprimés',
  'reclaimable_space' => 'Espace pouvant être libéré',
  'total' => 'Total',
  'protection_help' => 'Les règles de conservation et de protection s’appliquent à toutes les catégories. Les fichiers multimédias originaux sont conservés.',
  'confirm_title' => 'Nettoyer toutes les catégories ?',
  'confirm_help' => 'Supprimer définitivement les éléments admissibles dans les six catégories selon la politique de conservation actuelle.',
  'completed' => 'Nettoyage terminé',
  'incomplete' => 'Nettoyage incomplet',
  'failure_busy' => 'Le nettoyage n’a pas pu être exécuté, car une autre opération détient le verrou d’exécution. Consultez « Tâches et automatisation » avant de réessayer.',
  'failure_schema_missing' => 'Le nettoyage n’a pas pu être exécuté, car des migrations de base de données requises sont manquantes.',
  'failure_delete_failed' => 'Un fichier ou un espace de travail admissible n’a pas pu être entièrement supprimé. Demandez à l’administrateur de l’hébergement de vérifier les autorisations du système de fichiers et les journaux de l’application.',
  'failure_failed' => 'Le nettoyage a échoué. Consultez la dernière exécution dans « Tâches et automatisation » ainsi que les journaux de l’application pour en déterminer la cause.',
  'remaining_help' => 'Ce tableau présente les éléments encore admissibles au nettoyage selon le dernier rapport. Après le nettoyage, le résultat ci-dessus indique ce qui a été supprimé ; le tableau indique ce qui reste admissible. L’admissibilité est vérifiée à nouveau lors de l’exécution.',
];
