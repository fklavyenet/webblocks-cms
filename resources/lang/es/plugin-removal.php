<?php

return [
  'missing' => 'Falta el complemento de este bloque o está desactivado. Se conserva el contenido.',
  'busy' => 'Hay una tarea de este complemento en curso. Espere a que termine antes de desactivarlo o eliminarlo.',
  'files' => 'Un archivo ha cambiado o no se ha podido eliminar de forma segura. Compruebe los permisos, los enlaces y el contenido del paquete antes de volver a intentarlo.',
  'versions' => 'Se eliminarán todas las versiones del código instalado (:versions) y los archivos publicados del complemento. Ya no podrá restaurar una versión local. Se conservarán los datos.',
  'external' => 'Revise por separado las tareas programadas externas, los webhooks, las suscripciones de pago, los datos del navegador y las sesiones remotas. No se cancelará ningún servicio externo.',
  'restrict' => ':package impide la eliminación porque :count registros hacen referencia a este elemento mediante :field.',
  'cascade' => 'Se eliminarán :count registros de :package vinculados mediante :field.',
  'detach' => 'Se conservarán :count registros de :package y se vaciará el campo :field.',
  'token' => 'Un complemento usa este token. Aún puede revocar el acceso.',
  'usage' => 'Páginas y espacios compartidos que usan estos bloques',
  'pause' => 'Se pausarán las tareas pendientes. Tras la reactivación, revise las entregas y vuelva a activar la automatización.',
  'retired' => 'Esta ejecución pertenece a una activación anterior. Puede cancelarla. Inicie una nueva ejecución para continuar.',
];
