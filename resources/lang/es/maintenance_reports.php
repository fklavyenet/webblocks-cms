<?php

return [
  'refresh_completed' => 'Se han actualizado las comprobaciones y los informes de mantenimiento.',
  'refresh_pending' => 'Una solicitud de informe anterior aún mantiene un bloqueo de ejecución. No se ha confirmado que haya terminado. Revisa las tareas y la automatización antes de reintentarlo; un bloqueo abandonado caduca automáticamente.',
  'cleanup_preview_stale' => 'Los datos de limpieza han cambiado desde este informe. Actualiza los informes de almacenamiento y mantenimiento antes de elegir otra acción de limpieza.',
  'refreshing' => 'Actualizando informes de mantenimiento…',
  'cleanup_report_unavailable' => 'Los datos de almacenamiento e historial estarán disponibles cuando termine el primer informe. Actualiza los informes de almacenamiento y mantenimiento para generarlo. Los ajustes de retención siguen disponibles en la siguiente pestaña.',
  'cleanup_actions_unavailable' => 'Las vistas previas de limpieza estarán disponibles cuando termine el primer informe. Actualiza los informes de almacenamiento y mantenimiento para calcular los elementos aptos antes de elegir una acción de limpieza.',
  'refresh_failed' => 'No se pudieron actualizar los informes. Se conserva el último informe completado.',
  'missing' => 'El informe aún no está disponible.',
  'stale' => 'Último informe completado: :time. Estos valores pueden estar desactualizados.',
  'fresh' => 'Último informe completado: :time.',
  'help' => 'La actualización automática de informes es opcional. Use Estado del sistema para actualizar los informes de mantenimiento y medir el almacenamiento manualmente.',
  'validation_pending' => 'Hay :count archivo(s) de copia pendientes de validación. La elegibilidad para limpieza queda suspendida hasta que termine.',
];
