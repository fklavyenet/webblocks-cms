<?php

return [
  'title' => 'Operazioni di pulizia',
  'category' => 'Categoria',
  'eligible_items' => 'Elementi eliminabili',
  'reclaimable_space' => 'Spazio liberabile',
  'total' => 'Totale',
  'protection_help' => 'Le regole di conservazione e protezione si applicano a tutte le categorie. I file multimediali originali vengono conservati.',
  'confirm_title' => 'Pulire tutte le categorie?',
  'confirm_help' => 'Eliminare definitivamente gli elementi idonei da tutte e sei le categorie secondo la politica di conservazione attuale.',
  'completed' => 'Pulizia completata',
  'incomplete' => 'Pulizia incompleta',
  'failure_busy' => 'Impossibile eseguire la pulizia perché un’altra operazione detiene il blocco di esecuzione. Controllare «Attività e automazione» prima di riprovare.',
  'failure_schema_missing' => 'Impossibile eseguire la pulizia perché mancano migrazioni del database necessarie.',
  'failure_delete_failed' => 'Non è stato possibile rimuovere completamente un file o un’area di lavoro idonei alla pulizia. Chiedere all’amministratore dell’hosting di verificare le autorizzazioni del file system e i log dell’applicazione.',
  'failure_failed' => 'La pulizia non è riuscita. Controllare l’ultima esecuzione in «Attività e automazione» e i log dell’applicazione per individuarne la causa.',
  'remaining_help' => 'Questa tabella mostra gli elementi ancora idonei alla pulizia secondo l’ultimo rapporto. Dopo la pulizia, il risultato sopra indica ciò che è stato rimosso; la tabella indica ciò che è ancora idoneo. L’idoneità viene verificata nuovamente durante l’esecuzione.',
];
