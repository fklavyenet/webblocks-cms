<?php

return [
  'description' => 'Conserva solo las últimas copias de seguridad y revisiones.',
  'backups' => 'Número de copias de seguridad que se conservarán',
  'backups_help' => 'Se aplica a todas las copias de seguridad del sistema completadas, incluidas las manuales y las cargadas.',
  'revisions' => 'Número de revisiones que se conservarán',
  'revisions_help' => 'Se aplica por separado a cada página, espacio compartido e historial de CSS/JavaScript del sitio.',
  'help' => 'Cuando se guarda correctamente una nueva copia de seguridad o revisión, se eliminan las entradas antiguas que superen este límite. Los cambios del límite se aplican al guardar la siguiente entrada.',
  'backup_summary' => 'Límite de copias de seguridad: :count. Las copias antiguas que excedan el límite se eliminan al completarse una nueva copia.',
];
