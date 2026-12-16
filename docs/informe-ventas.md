# Zenix V1 · Informe del módulo de Ventas

**16 de diciembre de 2026 · Ventas · Laravel, Inertia, Vue y TypeScript**

Antes de modificar Ventas, leer también [el informe de Compras y Almacén](informe-compras-almacen.md) y [la revisión de Terceros y Configuración](revision-terceros-configuracion.md). Ventas consume sus servicios de stock, numeración, permisos y selectores. Hay trabajo previo sin commit en el repositorio: revisar `git status` y `git ls-files --others --exclude-standard` antes de preparar una entrega.

## Alcance y decisiones

Ciclo comercial completo, conectado con los demás módulos:

Cotización → Pedido (reserva stock) → Comprobante (salida FEFO y kardex) → Cobro → Comisión, con la Nota de crédito como reversa.

- La cotización usa estados comerciales y **no reserva stock**. Solo informa el disponible.
- El stock se reserva al **aprobar el pedido**, por lote y FEFO. La reserva queda registrada en `pedido_venta_reservas` para liberar exactamente lo retenido.
- Sin facturación electrónica SUNAT. Se emite con serie y PDF internos. El punto de extensión es `App\Contracts\EmisorElectronico`, enlazado a `EmisorSinEnvio` en `AppServiceProvider`.
- Los precios de venta incluyen IGV. El descuento es un importe por línea. `total = cantidad × precio − descuento` y, con afectación `10`, `subtotal = total / (1 + IGV)`.

## Estados

| Documento   | Flujo                                                                                                                                                             |
| ----------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Cotización  | `BORRADOR → ENVIADA → ACEPTADA / RECHAZADA / VENCIDA`, `ACEPTADA → CONVERTIDA`. `ANULADA` mientras no esté convertida. Editar una ENVIADA la devuelve a BORRADOR. |
| Pedido      | `BORRADOR → APROBADO` (reserva) `→ PARCIAL → FACTURADO`. `VENCIDO` y `ANULADO` liberan la reserva. Anular el pedido devuelve su cotización a ACEPTADA.            |
| Comprobante | `EMITIDA` / `ANULADA`. Situación de cobro en `estado_pago`: PENDIENTE, PARCIAL o PAGADO.                                                                          |
| Liquidación | `BORRADOR → APROBADA → PAGADA`. El borrador se puede descartar.                                                                                                   |

El vencimiento es perezoso al abrir los listados y el detalle de cotizaciones, y se ejecuta además con el comando programado `ventas:vencer-documentos` (diario, 00:20).

## Cambios por capa

**Esquema.** La migración `2026_12_17_100015_ventas_cotizaciones_y_pedidos.php`:

- agrega a `pedidos_venta` moneda, tipo de cambio, condición, días de crédito, descuento, `origen_id`, marcas de envío, respuesta y aprobación, y motivos;
- agrega a `pedido_venta_detalles` factor, afectación, IGV, total, `cantidad_atendida` y `origen_detalle_id`;
- agrega a `venta_detalles` `pedido_detalle_id` y `venta_detalle_referencia_id`;
- crea `pedido_venta_reservas`.

También completa los datos existentes: mapea los estados antiguos del seed, reparte por FEFO las reservas ya presentes en `stock_lotes` y crea la serie global `CV01` (o `CVG1`) si hay almacenes y no existe serie de cotización. El método `down` revierte todo y solo borra esa serie global sin uso.

**Servicios** en `app/Services/Ventas`:

- `CotizacionVentaService` y `PedidoVentaService` comparten el trait `GuardaDocumentoVenta`, que se encarga de numeración, valores por defecto del cliente, versión optimista y bloqueo.
- `LineasVenta`: importes, totales y validación de precio mínimo de lista, convertido a la moneda del documento.
- `ReservaStock`: FEFO sobre lotes LIBERADO y vigentes, con `lockForUpdate`.
- `CreditoCliente`: cliente bloqueado y límite de crédito, solo en PEN.
- `VentaService`: emisión, anulación y nota de crédito.
- `ComisionService`: cálculo y liquidaciones.
- `OpcionesVenta`: datos para formularios y selectores.
- `TrazabilidadVentas` y `PendientesVentas`.

`app/Services/Tesoreria/CobroService.php` replica `PagoService`.

**Controladores** en `app/Http/Controllers/Ventas`: cotizaciones, pedidos, comprobantes, notas de crédito, cuentas por cobrar, comisiones, reglas de comisión (extiende `CatalogoController`) y `SelectorVentaController`. Cotizaciones y pedidos comparten `Concerns/DocumentoVenta`. Las rutas están en `routes/ventas.php` (54 rutas), incluido desde `routes/web.php`.

**Otros enlaces con el resto del sistema:**

- `Venta` serializa `numero_completo`.
- `EnlaceDocumento` lleva del kardex al comprobante o a la nota de crédito.
- El tablero y el menú muestran pedidos por facturar, cobros vencidos y por vencer, y cotizaciones por responder o convertir.
- `SerieController::TIPOS` y `SucursalSeeder` incluyen `COTIZACION_VENTA`.
- `MovimientoSeeder` siembra con los estados y columnas nuevos.

**Frontend:**

- Las páginas están en `resources/js/pages/ventas/` y los componentes en `resources/js/components/ventas/`.
- Cotización y pedido comparten `FormularioDocumentoVenta`, `ListadoDocumentoVenta` y `DetalleDocumentoVenta`.
- Comprobantes y notas comparten `ListadoComprobantesVenta` y `comprobantes/Detalle.vue`.
- `DialogoCobro` y `DialogoCobroMultiple` son adaptaciones de los diálogos de pago.

Se generalizaron sin cambiar su uso en Compras:

- `BuscadorProductos` acepta la prop opcional `url`.
- `SelectorDocumento` admite el modo `clientes` (evento `cliente`) y filas con `cliente`.
- `EstadoDocumento` acepta `textoSelector` para el atajo F4.

## Reglas de negocio que no se deben romper

- Todo cambio de estado ocurre en `DB::transaction` con `lockForUpdate` sobre el documento y sobre `stock_lotes`. `ReservaStock` y `MovimientoInventario` exigen transacción.
- Una cotización genera como máximo un pedido no anulado.
- Facturar un pedido consume primero lo reservado, por vencimiento, y luego stock libre. La venta directa solo toma stock libre: nunca lo reservado por otros pedidos. Hay una línea de comprobante por lote, y el costo promedio de salida queda congelado en la línea.
- No se vende bajo costo salvo que la empresa lo permita (`permitir_vender_bajo_costo`). La factura exige cliente con RUC.
- Anular un comprobante exige que no tenga cobros ni notas vigentes. Reingresa el stock al mismo costo, restituye la reserva y la cantidad atendida del pedido, y revierte las comisiones.
- Una nota de crédito no supera lo facturado menos las notas previas. La devolución (motivos 01, 02, 06 y 07) reingresa a los mismos lotes al costo de venta. Las demás solo acreditan importe. Si el importe excede el saldo, el excedente queda como saldo de la nota.
- Comisiones:
    - Gana la regla vigente más específica: producto > laboratorio > categoría > vendedor. Luego decide la prioridad. Sin regla, se usa el porcentaje del vendedor.
    - Con base VENTA_NETA o UTILIDAD se generan al emitir. Con base COBRADO, al cobrar.
    - Al anular, una comisión pendiente sin liquidar pasa a ANULADA. Una ya liquidada o incluida en una liquidación genera un ajuste de signo contrario.
- Los importes se separan por moneda. El crédito solo se controla en PEN.

## Permisos

En `config/maestros.php`:

| Pantalla                 | Acciones                                                           |
| ------------------------ | ------------------------------------------------------------------ |
| `ventas.cotizaciones`    | ver, crear, editar, enviar, responder, convertir, anular, exportar |
| `ventas.pedidos`         | ver, crear, editar, aprobar, anular, exportar                      |
| `ventas.comprobantes`    | ver, crear, anular, exportar                                       |
| `ventas.notas_credito`   | ver, crear, anular, exportar                                       |
| `ventas.cuentas_cobrar`  | ver, cobrar, cobrar_varios, anular, exportar                       |
| `ventas.comisiones`      | ver, liquidar, aprobar, pagar, exportar                            |
| `ventas.reglas_comision` | CRUD                                                               |

En `AccesoMaestros`:

- Los selectores `ventas.selector.*` son auxiliares de las acciones crear o editar correspondientes.
- Alias: `ventas.cobros.` → `cuentas_cobrar` y `ventas.liquidaciones.` → `comisiones`.
- Equivalencias de acción: aceptar y rechazar → responder; duplicar → crear; ajustar y descartar → liquidar.

`permisos.ts` y la pantalla de Accesos están sincronizados. Los colaboradores siguen empezando sin permisos.

## Pruebas y verificación

- Nuevas en `tests/Feature/Ventas`, con el trait de preparación `PreparaVentas`:
    - `CotizacionesTest` (4)
    - `PedidosTest` (3)
    - `ComprobantesVentaTest` (4)
    - `CobrosYComisionesTest` (3)
- En `tests/Feature/Maestros/AccesosTest.php` se añadió una prueba de permisos de Ventas: 403 sin acción y auxiliares según la acción.
- La suite completa en SQLite en memoria pasa **99 pruebas con 1616 aserciones**. La base previa era de 84 pruebas y 1097 aserciones.
- En SQLite temporal se probaron migrar, revertir y volver a migrar, además de `db:seed` con `SEED_ESCALA=0.2`. Las reservas por lote coinciden con `stock_lotes.cantidad_reservada`, con 0 diferencias, también tras revertir y volver a migrar.
- Chrome headless a 1366×768, contra la SQLite temporal sembrada, abrió 20 pantallas sin excepciones de JavaScript ni errores HTTP: tablero, listados, formularios, detalles, liquidación, reglas y kardex. Por la interfaz se recorrió cotización → enviar → aceptar → convertir → aprobar con reserva → factura desde el pedido con Ctrl+Enter → diálogo de cobro, incluida la validación del N° de operación.
- Pasaron `npm run types:check`, `npm run build`, `vp check` (lint y formato), Pint y `git diff --check`.

```bash
DB_CONNECTION=sqlite DB_DATABASE=:memory: vendor/bin/phpunit tests/Feature/Ventas
DB_CONNECTION=sqlite DB_DATABASE=:memory: vendor/bin/phpunit
npm run types:check && npm run build
vendor/bin/pint --dirty && git diff --check
```

Para levantar la aplicación contra una base temporal no se debe usar `php artisan serve`: no transmite `DB_CONNECTION` al proceso hijo y caería en la base del `.env`. Usar `php -S` desde `public/` con el `server.php` del framework y las variables de entorno de la base temporal.

## Puesta en marcha

1. Revisar `php artisan migrate:status`. La migración 100015 **no se aplicó** a la base MySQL habitual (zenixv1).
2. Ejecutar `php artisan migrate` y `npm run build`.
3. Configurar en Configuración → Series las series por sucursal: `COTIZACION_VENTA`, `PEDIDO`, `FACTURA`, `BOLETA`, `NOTA_VENTA`, `NOTA_CREDITO`, `COBRO` y `LIQUIDACION_COMISION`.
4. Asignar los permisos de Ventas a los colaboradores.
5. Programar el scheduler (`php artisan schedule:run`) para el vencimiento diario.

## Pendientes verificables

- Facturación electrónica SUNAT (XML, firma, OSE y CDR) mediante una implementación real de `EmisorElectronico`.
- Flujo de aprobación de precios bajo el mínimo de lista. Hoy se rechazan.
- Consolidación de crédito multimoneda. Hoy solo se controla PEN.
- Envío de la cotización por correo o portal del cliente. Hoy solo se marca como enviada.
- Al cambiar la lista de precios en un formulario no se recalculan las líneas ya agregadas. Solo afecta a los productos nuevos.
- `EnlaceDocumento` hace una consulta por movimiento de venta para distinguir nota de comprobante. Si el kardex crece, conviene resolverlo por lotes.
- Probar la concurrencia de reservas y facturación con MySQL o MariaDB (dos aprobaciones simultáneas sobre el mismo lote). Las pruebas actuales son secuenciales.
- Recorrido completo con teclado en cada formulario y pruebas a 1440×900 y 1920×1080.
