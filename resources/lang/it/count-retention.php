<?php

return [
  'description' => 'Conserva solo gli ultimi backup e le ultime revisioni.',
  'backups' => 'Numero di backup da conservare',
  'backups_help' => 'Si applica a tutti i backup di sistema completati, inclusi quelli manuali e caricati.',
  'revisions' => 'Numero di revisioni da conservare',
  'revisions_help' => 'Si applica separatamente a ogni pagina, slot condiviso e cronologia CSS/JavaScript del sito.',
  'help' => 'Quando un nuovo backup o una nuova revisione vengono salvati correttamente, le voci più vecchie oltre questo limite vengono eliminate. Le modifiche al limite si applicano al salvataggio successivo.',
  'backup_summary' => 'Limite dei backup: :count. I backup più vecchi oltre il limite vengono eliminati al completamento di un nuovo backup.',
];
