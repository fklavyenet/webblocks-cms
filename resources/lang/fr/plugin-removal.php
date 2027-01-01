<?php

return [
  'missing' => 'L’extension de ce bloc est absente ou désactivée. Le contenu est conservé.',
  'busy' => 'Une tâche de cette extension est en cours. Attendez la fin de la tâche avant de désactiver ou de supprimer l’extension.',
  'files' => 'Un fichier a changé ou sa suppression présente un risque. Vérifiez les autorisations, les liens et le contenu du paquet avant de réessayer.',
  'versions' => 'Toutes les versions du code installé (:versions) et les fichiers publiés de l’extension seront supprimés. Le retour à une version locale ne sera plus possible. Les données seront conservées.',
  'external' => 'Vérifiez séparément les tâches planifiées externes, les webhooks, les abonnements payants, les données du navigateur et les sessions distantes. Aucun service externe ne sera résilié.',
  'restrict' => ':package bloque la suppression car :count enregistrements font référence à cet élément via :field.',
  'cascade' => 'Dans :package, :count enregistrements liés via :field seront supprimés.',
  'detach' => 'Dans :package, :count enregistrements seront conservés et le champ :field sera vidé.',
  'token' => 'Une extension utilise ce jeton. Vous pouvez toujours révoquer l’accès.',
  'usage' => 'Pages et emplacements partagés utilisant ces blocs',
  'pause' => 'Les tâches en attente seront suspendues. Après la réactivation, vérifiez les envois et réactivez l’automatisation.',
  'retired' => 'Cette exécution est liée à une activation précédente. Vous pouvez l’annuler. Lancez une nouvelle exécution pour continuer.',
];
