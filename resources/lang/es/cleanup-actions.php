<?php

return [
  'title' => 'Acciones de limpieza',
  'category' => 'Categoría',
  'eligible_items' => 'Elementos que se pueden eliminar',
  'reclaimable_space' => 'Espacio que se puede liberar',
  'total' => 'Total',
  'protection_help' => 'Las reglas de retención y protección se aplican a todas las categorías. Se conservan los archivos multimedia originales.',
  'confirm_title' => '¿Limpiar todas las categorías?',
  'confirm_help' => 'Elimine permanentemente las copias de seguridad y revisiones que cumplan los criterios de la política de conservación actual.',
  'completed' => 'Limpieza completada',
  'incomplete' => 'Limpieza incompleta',
  'failure_busy' => 'No se pudo ejecutar la limpieza porque otra operación mantiene el bloqueo de ejecución. Revise «Tareas y automatización» antes de volver a intentarlo.',
  'failure_schema_missing' => 'No se pudo ejecutar la limpieza porque faltan migraciones de base de datos necesarias.',
  'failure_delete_failed' => 'No se pudo eliminar por completo un archivo o espacio de trabajo apto para la limpieza. Pida al administrador del alojamiento que compruebe los permisos del sistema de archivos y los registros de la aplicación.',
  'failure_failed' => 'La limpieza ha fallado. Revise la última ejecución en «Tareas y automatización» y los registros de la aplicación para determinar la causa.',
  'remaining_help' => 'Esta tabla muestra los elementos que siguen siendo aptos para la limpieza según el último informe. Después de la limpieza, el resultado anterior muestra lo que se eliminó; la tabla muestra lo que aún puede eliminarse. Los requisitos se vuelven a comprobar al ejecutar la limpieza.',
];
