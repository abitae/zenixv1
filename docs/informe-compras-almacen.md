# Zenix V1 · Informe de continuidad para Claude Code

**16 de diciembre de 2026 · Compras y Almacén · Laravel, Inertia, Vue y TypeScript**

## Punto de partida y entrega

La referencia inicial fue `153c287`. Había 65 entradas en `git status --short`, entre ellas controladores, modelos, servicios, pantallas, migraciones y pruebas de Almacén. Algunos directorios completos estaban sin seguimiento. El diff contra HEAD mezcla ese trabajo con esta intervención. Al preparar una entrega, revisar también `git ls-files --others --exclude-standard`. No descartar los archivos previos.

El equipo ya contaba con recepción por lote, FEFO, transferencias, aprobaciones, pagos múltiples, alertas, filtros de sesión, comparativo de ofertas y enlaces entre documentos. La intervención actual amplía estos flujos. La referencia inicial de PHPUnit para ambos módulos fue 29 pruebas y 707 aserciones.

## Cambios funcionales

| Estado       | Área                   | Cambio y comprobación                                                                                                                                                                                                                                                                                |
| ------------ | ---------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Implementado | Kardex                 | El servidor recupera hasta 2001 filas para detectar exceso y responde HTTP 422 si se supera el máximo de 2000. La pantalla ofrece CSV completo o reducir el rango. PDF y CSV envían los filtros visibles, incluso al trabajar con varias pestañas.                                                   |
| Implementado | Órdenes                | Se eliminó la precarga de las 300 últimas órdenes de ambos formularios. Se busca por número, proveedor o documento con paginación de 25. Se conservan enlaces con `?orden=ID`.                                                                                                                       |
| Implementado | Recepciones            | Cantidad ya recibida y pendiente por línea. Se acumulan cantidades por detalle de orden entre lotes, se señala el exceso y se bloquean ambos botones al exceder lo pendiente o no tener líneas.                                                                                                      |
| Implementado | Comprobantes           | La búsqueda de proveedores conserva moneda y días de crédito. La verificación de duplicados distingue consulta en curso, sin coincidencias, duplicado y fallo de red. Cancela solicitudes anteriores y mantiene la validación del servidor. Si el total impreso difiere, se pide confirmación.       |
| Implementado | Cotizaciones y órdenes | El comparativo indexa ofertas y precios por ítem, mantiene encabezados visibles y distingue falta de disponibilidad. La orden muestra cantidades facturadas y por facturar respecto de lo recibido en notas registradas. El indicador suma presentaciones, sin bonificaciones.                       |
| Implementado | Cuentas por pagar      | Se destaca el saldo vencido y se indica el porcentaje pagado en documentos parciales.                                                                                                                                                                                                                |
| Implementado | Existencias            | Listado, detalle y CSV calculan disponible sobre lotes en estado `LIBERADO`, vigentes y con cantidad mayor que la reservada. Se descuenta la reserva por lote. Stock físico, niveles y valorización se mantienen separados. El listado de lotes señala stock no disponible por estado o vencimiento. |
| Implementado | Transferencias         | Se indica el faltante por línea recibida. Al cambiar el origen se cancelan consultas anteriores. Los fallos de lotes permiten reintentar y bloquean el envío durante la carga o el error. Ctrl+Enter guarda borrador, sin despachar.                                                                 |
| Implementado | Ajustes                | Resumen de diferencias y lotes sin contar. Se distinguen errores al consultar existencias y se descartan resultados de otro almacén o motivo. Ajustes y transferencias comparten la selección de lotes con un conjunto de identificadores ocupados.                                                  |
| Parcial      | Modularización         | Se extrajeron selectores, verificación de duplicados, manejo de teclado, totales de comprobante y resumen de ajuste. Las cabeceras y parte de la edición de líneas permanecen en los formularios.                                                                                                    |

## Contratos y navegación

Las rutas GET de búsqueda usan los grupos autenticados y verificados de cada módulo. Reciben `q` y `page` y devuelven `{data, mas}`. La ordenación usa id como desempate. No se modifican contratos POST de registro ni reglas de autorización.

| Ruta                                | Criterio                                                                        |
| ----------------------------------- | ------------------------------------------------------------------------------- |
| `/almacen/recepciones/ordenes`      | Órdenes aprobadas o parciales según CompraService                               |
| `/compras/comprobantes/ordenes`     | Órdenes no anuladas con recepción registrada pendiente o parcialmente facturada |
| `/compras/comprobantes/proveedores` | Proveedores activos por razón social o documento                                |

Los formularios reciben `urlOrdenes`. Comprobantes recibe además `urlProveedores` y `proveedorInicial`. Se retiraron de estas pantallas las colecciones completas de opciones. Los listados mantienen sus propios filtros.

En requerimientos, comprobantes, recepciones, ajustes y transferencias se muestran ayudas de teclado y un resumen de validación. El foco intenta ir al primer campo marcado como inválido y, en su defecto, al resumen. Las tablas tienen desplazamiento interno y encabezado fijo.

| Tecla                | Acción                                                                                            |
| -------------------- | ------------------------------------------------------------------------------------------------- |
| F2 o Alt+N           | Enfocar el buscador de productos para agregar una línea. Requiere un buscador habilitado.         |
| F4                   | Buscar proveedor u orden, según el formulario y los campos disponibles.                           |
| Flechas, Enter y Esc | Recorrer, seleccionar y cerrar sugerencias.                                                       |
| Re Pág y Av Pág      | Paginar órdenes y proveedores.                                                                    |
| Enter y Mayús+Enter  | Avanzar y retroceder entre entradas editables de la tabla. Tab conserva su comportamiento normal. |
| Ctrl+Enter           | Ejecutar la acción de guardar habilitada desde el formulario.                                     |

## Mapa de mantenimiento

- En `app/Http/Controllers/Compras`, SelectorCompraController implementa las búsquedas, ComprobanteCompraController precarga solo el proveedor vinculado y OrdenCompraController agrega las cantidades de las recepciones.
- En `app/Http/Controllers/Almacen`, RecepcionController entrega la URL de búsqueda y KardexController protege la exportación. Las rutas están en `routes/compras.php` y `routes/almacen.php`.
- `app/Services/Inventario/ConsultaStock.php` centraliza la disponibilidad que consume `app/Http/Controllers/Maestros/ProductoController.php`. La nueva propiedad de FilaProducto es `disponible`.
- En `resources/js/composables`, usar useTecladoDocumento con ref de plantilla `documento`, avanzarLinea en el cuerpo de la tabla y useDuplicado para comprobantes.
- En `resources/js/components/compras`, SelectorDocumento emite orden o proveedor. EstadoDocumento muestra atajos y errores. TotalesComprobante conserva el total impreso por v-model. BuscadorProductos, CampoLote, ItemsRequerimiento y CuadroComparativo contienen las mejoras de interacción.
- En `resources/js/components/almacen`, SelectorLote recibe un Set de lotes ocupados y ResumenAjuste muestra el recuento y valor. En `components/maestros`, Campo identifica errores, BotonExportar admite una URL explícita y BarraFiltros aclara la limpieza de filtros.
- En `resources/js/pages` se integraron estos cambios en los cinco formularios, el detalle de órdenes y transferencias, cuentas por pagar, productos, lotes y Kardex.

## Migración y rendimiento

La migración `2026_12_16_100013_index_ordenes_y_recepciones_pendientes.php` agrega índices en `ordenes_compra(fecha,id)` y `recepciones(orden_compra_id,estado,estado_facturacion)`. No transforma registros. Se probaron aplicación, reversión y reaplicación en SQLite temporal y aplicación en MariaDB temporal. No se tocó la base habitual del proyecto.

Al desplegar, revisar migraciones pendientes con `php artisan migrate:status`, incluir las dependencias previas de recepciones, ejecutar `php artisan migrate` y reconstruir el frontend con `npm run build`. El método down elimina solo estos dos índices. El archivo CLAUDE.md de la raíz es local y está ignorado por Git. Este informe se puede versionar.

En una comparación sintética SQLite en memoria, con 3000 órdenes, 3000 recepciones y seis mediciones de la primera página sin texto, las medianas SQL fueron 0,285 a 0,049 ms para recibir y 1,109 a 0,083 ms para facturar. EXPLAIN dejó de mostrar ordenamiento temporal y usó el índice compuesto para la recepción. Son mediciones aisladas de SQL. Quedan pendientes p95 HTTP, tamaño de respuestas con datos reales y tiempos humanos de digitación.

## Pruebas y continuidad

- PHPUnit de Compras y Almacén pasó 32 pruebas con 763 aserciones. Al cerrar esta intervención la suite completa pasó 74 pruebas con 910 aserciones en SQLite en memoria. Tras la revisión de Terceros y Configuración (ver `revision-terceros-configuracion.md`), la suite completa pasa 84 pruebas con 1097 aserciones (verificado el 16/12/2026).
- En `tests/Feature/Almacen/RecepcionesTest.php` se cubren sesión, búsqueda y página 13 entre 301 órdenes, selección por estado y ciclo requerimiento → envío → cotización → adjudicación → orden → recepción parcial → factura → pago. Se comprobó que 4 cajas de 100 mantienen 400 unidades tras facturar y pagar.
- En `tests/Feature/Almacen/InventarioTest.php` se valida cuarentena con 320 unidades físicas y 300 disponibles. Las pruebas de 1999 y 2000 movimientos interceptan el generador PDF para comprobar filas y sumas. Con 2001 se exige 422 y CSV completo. Hay además una prueba de PDF real de menor tamaño.
- En MariaDB 12.3 temporal se lanzaron dos procesos contra la misma línea con 50 pendientes. Uno registró 50 y el otro recibió un error por saldo pendiente cero. La línea terminó en 50 de 50. Es una comprobación manual de concurrencia, fuera de PHPUnit.
- En Firefox con datos sembrados se abrieron los cinco formularios a tamaños de ventana de 1366×768, 1440×900 y 1920×1080 y los once listados a 1366×768, sin desbordamiento horizontal de la página. Se verificaron selección de orden y proveedor con F4 y Enter, avance y retroceso en recepción, verificación sin coincidencias y retorno de foco al agregar producto con F2.
- Pasaron TypeScript, el build, Pint en el PHP intervenido, lint en los 27 archivos de frontend revisados y `git diff --check`.
- El build avisa que falta el paquete opcional fontaine para optimizar fuentes de respaldo. No se añadieron dependencias.

Comandos de regresión desde la raíz con PHP, Node y dependencias instaladas.

```bash
DB_CONNECTION=sqlite DB_DATABASE=:memory: vendor/bin/phpunit tests/Feature/Compras tests/Feature/Almacen
DB_CONNECTION=sqlite DB_DATABASE=:memory: vendor/bin/phpunit
npm run types:check
npm run build
git diff --check
```

**Pendientes de validación**. Probar desconexión y respuestas desordenadas de duplicados en navegador, confirmación del cuadre, diálogos y guardado por teclado con datos completos en los cinco formularios. Revisar contraste y navegación asistida en todos los detalles. Medir las metas de productividad con operadores antes de atribuir reducciones del 30 % en tiempo o 50 % en uso del mouse. Verificar p95 de búsquedas y listados en infraestructura representativa. Los límites existentes de lotes y otras consultas ajenas a los selectores de órdenes siguen vigentes.

El módulo de Ventas consume `ConsultaStock`, `MovimientoInventario`, `Numerador` y los selectores de este informe sin cambiar sus contratos. Generalizó `BuscadorProductos` (prop `url`), `SelectorDocumento` (modo `clientes`) y `EstadoDocumento` (`textoSelector`), y añadió la serie `COTIZACION_VENTA`. Ver [el informe de Ventas](informe-ventas.md). Con Ventas, la suite completa pasa 99 pruebas con 1616 aserciones.

Al continuar, conservar la distinción entre ingreso directo y facturación de una recepción, la validación del servidor, los bloqueos de orden y los controles de aprobación de ajustes. Actualizar este documento al modificar contratos o resultados.
