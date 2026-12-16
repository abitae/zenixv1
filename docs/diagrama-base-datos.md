# Zenix — Diagrama de Base de Datos (v2.1)

Sistema de gestión para empresa de compra y venta de productos farmacéuticos.
Stack: Laravel 13 + Inertia + Vue 3. Motor sugerido: MySQL 8 / PostgreSQL.

## Cambios respecto a la v1

| #   | Problema detectado en v1                                                                                | Mejora en v2                                                                                                                                |
| --- | ------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------- |
| 1   | No existían los datos de la empresa ni parámetros del sistema                                           | Nuevo módulo **Configuración**: `empresa` (logotipos, RUC, datos fiscales, pie de comprobante) y `configuraciones` (parámetros clave-valor) |
| 2   | Un producto tenía una sola unidad; en farmacia se compra por caja y se vende por caja, blíster o unidad | `producto_presentaciones` con factor de conversión; el stock siempre se guarda en la **unidad mínima**                                      |
| 3   | `afecto_igv` booleano no cubre exonerado/inafecto (SUNAT catálogo 07)                                   | `productos.tipo_afectacion_igv` + `%IGV` configurable en `empresa`                                                                          |
| 4   | Lotes sin control sanitario                                                                             | `lotes.estado` (CUARENTENA, LIBERADO, BLOQUEADO, VENCIDO): solo se vende lo LIBERADO                                                        |
| 5   | Comisión "sobre lo cobrado" imposible sin cobros                                                        | Nuevo módulo **Tesorería**: `cobros`, `pagos` y sus aplicaciones a documentos; `ventas.saldo` y `compras.saldo`                             |
| 6   | El vendedor no podía tomar pedidos ni cotizar al cliente                                                | `pedidos_venta` + detalle, con reserva de stock (`stock_lotes.cantidad_reservada`)                                                          |
| 7   | Devoluciones a proveedor sin estructura                                                                 | `compras.tipo_comprobante = NOTA_CREDITO` + `compra_referencia_id` (simétrico a ventas)                                                     |
| 8   | Precio único por producto                                                                               | `listas_precio` asignables a clientes (farmacia, clínica, público…)                                                                         |
| 9   | Sin relación proveedor-producto para cotizar rápido                                                     | `proveedor_productos` (código del proveedor, último precio, proveedor preferido)                                                            |
| 10  | Correlativos solo para comprobantes de venta                                                            | `series` cubre todos los documentos (OC, SC, transferencias, ajustes, cobros…)                                                              |
| 11  | Cualquier usuario veía todos los almacenes                                                              | `almacen_user` (almacenes permitidos por usuario)                                                                                           |
| 12  | Monedas y tipo de cambio repetidos como texto                                                           | `monedas` y `tipos_cambio` diarios                                                                                                          |
| 13  | Kardex sin saldo por lote                                                                               | `kardex.saldo_lote` además del saldo por producto-almacén                                                                                   |
| 14  | Cliente con una sola dirección; proveedor con un solo contacto                                          | `cliente_direcciones`, `proveedor_contactos`                                                                                                |
| 15  | Sin condiciones de almacenamiento (cadena de frío)                                                      | `productos.condicion_almacenamiento`, `temperatura_min/max`                                                                                 |

### Actualización v2.1 (16/12/2026)

| Área                    | Cambio                                                                                                                                                        |
| ----------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Recepción de mercadería | Nuevas tablas `recepciones` y `recepcion_detalles` (nota de ingreso). El stock de una orden de compra entra al **recibir**, no al facturar                    |
| Compras                 | `compras.ingresa_stock` (solo la compra directa sin orden mueve stock) y `compra_detalles.recepcion_detalle_id` (qué parte de una recepción factura la línea) |
| Lotes                   | `motivo_estado`, `estado_actualizado_por`, `estado_actualizado_at` para el control de cuarentena y bloqueo                                                    |
| Kardex                  | Nuevo tipo `AJUSTE_COSTO` (diferencia de precio entre la orden y la factura, sin cantidades)                                                                  |
| Seguridad               | `users.rol` y `users.permisos` (JSON) reemplazan el diseño con spatie, que no se implementó                                                                   |
| Índices                 | `ordenes_compra(fecha, id)` y `recepciones(orden_compra_id, estado, estado_facturacion)`                                                                      |

## Módulos

| Módulo                   | Tablas                                                                                                                                                                  |
| ------------------------ | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Configuración            | `empresa`, `configuraciones`, `monedas`, `tipos_cambio`, `series`                                                                                                       |
| Seguridad                | `users` (`rol`, `permisos`), `almacen_user`                                                                                                                             |
| Maestros de productos    | `categorias`, `laboratorios`, `unidades_medida`, `formas_farmaceuticas`, `productos`, `producto_presentaciones`, `listas_precio`, `lista_precio_detalles`               |
| Almacenes e inventario   | `almacenes`, `lotes`, `stock_lotes`, `kardex`, `recepciones`, `recepcion_detalles`, `transferencias`, `transferencia_detalles`, `ajustes_inventario`, `ajuste_detalles` |
| Terceros                 | `proveedores`, `proveedor_contactos`, `proveedor_productos`, `clientes`, `cliente_direcciones`, `vendedores`                                                            |
| Cotización a proveedores | `solicitudes_cotizacion`, `solicitud_cotizacion_detalles`, `solicitud_cotizacion_proveedores`, `cotizaciones_proveedor`, `cotizacion_proveedor_detalles`                |
| Compras                  | `ordenes_compra`, `orden_compra_detalles`, `compras`, `compra_detalles`                                                                                                 |
| Ventas                   | `pedidos_venta`, `pedido_venta_detalles`, `ventas`, `venta_detalles`                                                                                                    |
| Tesorería                | `metodos_pago`, `cobros`, `cobro_aplicaciones`, `pagos`, `pago_aplicaciones`                                                                                            |
| Comisiones               | `reglas_comision`, `comisiones`, `liquidaciones_comision`                                                                                                               |

## Convenciones

- Nombres de tablas en plural y snake_case; PK `id` bigint; FK `<tabla_singular>_id`.
- Cantidades: `decimal(14,3)` en **unidad mínima** del producto. Importes: `decimal(14,2)`. Precios y costos unitarios: `decimal(14,6)`.
- Todas las tablas llevan `created_at` / `updated_at`. Maestros con `deleted_at` (SoftDeletes). Documentos con `user_id` (quién registró) y nunca se borran: se **anulan**.
- Estados y tipos como `string` respaldados por _Enums_ de PHP (`app/Enums`).

---

## 1. Vista general (relaciones)

```mermaid
erDiagram
    empresa ||--o{ almacenes : "opera"
    monedas ||--o{ tipos_cambio : "cotiza"
    almacenes ||--o{ series : "emite"
    users }o--o{ almacenes : "almacen_user"
    users ||--o| vendedores : "es"

    categorias ||--o{ productos : "clasifica"
    laboratorios ||--o{ productos : "fabrica"
    formas_farmaceuticas ||--o{ productos : "presenta"
    productos ||--|{ producto_presentaciones : "se vende en"
    unidades_medida ||--o{ producto_presentaciones : "mide"
    listas_precio ||--o{ lista_precio_detalles : "contiene"
    producto_presentaciones ||--o{ lista_precio_detalles : "precio"

    productos ||--o{ lotes : "tiene"
    almacenes ||--o{ stock_lotes : "guarda"
    lotes ||--o{ stock_lotes : "stock en"
    lotes ||--o{ kardex : "movimientos"
    almacenes ||--o{ kardex : "movimientos"

    proveedores ||--o{ proveedor_productos : "ofrece"
    productos ||--o{ proveedor_productos : "ofrecido por"
    listas_precio ||--o{ clientes : "aplica a"
    vendedores ||--o{ clientes : "cartera"

    solicitudes_cotizacion ||--|{ solicitud_cotizacion_detalles : "pide"
    solicitudes_cotizacion ||--|{ solicitud_cotizacion_proveedores : "invita"
    solicitudes_cotizacion ||--o{ cotizaciones_proveedor : "recibe"
    proveedores ||--o{ cotizaciones_proveedor : "responde"
    cotizaciones_proveedor ||--|{ cotizacion_proveedor_detalles : "ofrece"
    solicitud_cotizacion_detalles ||--o{ cotizacion_proveedor_detalles : "se compara"

    cotizaciones_proveedor ||--o{ ordenes_compra : "origina"
    proveedores ||--o{ ordenes_compra : "recibe"
    ordenes_compra ||--|{ orden_compra_detalles : "contiene"
    ordenes_compra ||--o{ recepciones : "se recibe en"
    almacenes ||--o{ recepciones : "recibe"
    recepciones ||--|{ recepcion_detalles : "contiene"
    lotes ||--o{ recepcion_detalles : "ingresa"
    ordenes_compra ||--o{ compras : "se factura en"
    proveedores ||--o{ compras : "factura"
    compras ||--|{ compra_detalles : "contiene"
    recepcion_detalles ||--o{ compra_detalles : "facturada en"
    lotes ||--o{ compra_detalles : "ingresa (compra directa)"

    clientes ||--o{ pedidos_venta : "pide"
    vendedores ||--o{ pedidos_venta : "toma"
    pedidos_venta ||--|{ pedido_venta_detalles : "contiene"
    pedidos_venta ||--o{ ventas : "se factura en"
    clientes ||--o{ ventas : "compra"
    vendedores ||--o{ ventas : "realiza"
    series ||--o{ ventas : "numera"
    ventas ||--|{ venta_detalles : "contiene"
    lotes ||--o{ venta_detalles : "sale"

    clientes ||--o{ cobros : "paga"
    cobros ||--|{ cobro_aplicaciones : "aplica"
    ventas ||--o{ cobro_aplicaciones : "cobrada por"
    proveedores ||--o{ pagos : "recibe"
    pagos ||--|{ pago_aplicaciones : "aplica"
    compras ||--o{ pago_aplicaciones : "pagada por"
    metodos_pago ||--o{ cobros : ""
    metodos_pago ||--o{ pagos : ""

    vendedores ||--o{ comisiones : "gana"
    ventas ||--o{ comisiones : "genera"
    liquidaciones_comision ||--o{ comisiones : "agrupa"

    almacenes ||--o{ transferencias : "origen/destino"
    transferencias ||--|{ transferencia_detalles : "contiene"
    almacenes ||--o{ ajustes_inventario : "ajusta"
    ajustes_inventario ||--|{ ajuste_detalles : "contiene"
```

---

## 2. Configuración de la empresa

`empresa` es una tabla de **una sola fila** (singleton, `id = 1`) editable desde _Configuración → Datos de la empresa_. Sus datos alimentan el encabezado de comprobantes, órdenes de compra, solicitudes de cotización, reportes y la pantalla de login.

```mermaid
erDiagram
    empresa {
        bigint id PK "siempre 1"
        string ruc UK
        string razon_social
        string nombre_comercial
        string direccion_fiscal
        string ubigeo "INEI 6 dígitos"
        string departamento
        string provincia
        string distrito
        string telefono
        string celular
        string email
        string web
        string logo "storage: logo principal (sistema y PDF A4)"
        string logo_ticket "logo monocromo para ticketera 80mm"
        string isotipo "favicon / ícono"
        string color_primario "#hex para la interfaz"
        string representante_legal
        string dni_representante
        string autorizacion_digemid "n° resolución de funcionamiento"
        string director_tecnico "químico farmacéutico"
        string colegiatura_director "n° CQFP"
        bigint moneda_id FK "moneda base"
        decimal igv_porcentaje "18.00"
        string metodo_costeo "PROMEDIO_PONDERADO, FIFO"
        int dias_alerta_vencimiento "ej. 90"
        int decimales_precio
        boolean permitir_stock_negativo "false"
        boolean permitir_vender_bajo_costo
        text pie_comprobante "texto legal / cuentas bancarias"
        text cuentas_bancarias "json: banco, n° cuenta, CCI"
        string zona_horaria "America/Lima"
        timestamps created_updated
    }
    configuraciones {
        bigint id PK
        string grupo "ventas, compras, inventario, correo, impresion"
        string clave UK "grupo.clave"
        text valor
        string tipo "string, int, bool, json"
        string descripcion
    }
    monedas {
        bigint id PK
        string codigo UK "PEN, USD"
        string nombre
        string simbolo "S/, $"
        boolean es_base
        boolean activo
    }
    tipos_cambio {
        bigint id PK
        bigint moneda_id FK
        date fecha
        decimal compra
        decimal venta
    }
    series {
        bigint id PK
        bigint almacen_id FK "nullable: documentos internos globales"
        string tipo_documento "FACTURA, BOLETA, NOTA_CREDITO, NOTA_VENTA, PEDIDO, ORDEN_COMPRA, SOLICITUD_COTIZACION, TRANSFERENCIA, AJUSTE, COBRO, PAGO"
        string serie "F001, B001, OC01..."
        int correlativo "último número usado"
        boolean es_electronico
        boolean activo
    }

    monedas ||--o{ empresa : "base"
    monedas ||--o{ tipos_cambio : ""
```

Reglas:

- `UNIQUE(moneda_id, fecha)` en `tipos_cambio`; `UNIQUE(tipo_documento, serie)` en `series`.
- El correlativo se obtiene con bloqueo de fila (`lockForUpdate`) dentro de la transacción del documento.
- Los archivos de logo se guardan en `storage/app/public/empresa/` y se validan (PNG/SVG/JPG, máx. 2 MB). Se cachean los datos de empresa (`Cache::rememberForever('empresa')`) y se invalida la caché al guardar.
- `configuraciones` guarda parámetros que no merecen columna propia (ej. `ventas.dias_validez_pedido`, `correo.smtp_host`, `impresion.formato_defecto`).

---

## 3. Seguridad

```mermaid
erDiagram
    users {
        bigint id PK
        string name
        string email UK
        string password
        string avatar
        boolean activo
        bigint almacen_defecto_id FK
        string rol "administrador, colaborador (por defecto)"
        json permisos "pantalla.accion: almacen.ajustes.aprobar..."
    }
    almacen_user {
        bigint user_id PK, FK
        bigint almacen_id PK, FK
    }

    users ||--o{ almacen_user : ""
```

Reglas:

- El administrador tiene acceso completo. El colaborador solo tiene las acciones de `permisos`; cada acción incluye la lectura de su pantalla.
- El catálogo de acciones por pantalla está en `config/maestros.php`; el middleware `AccesoMaestros` traduce el nombre de la ruta (`modulo.pantalla.metodo`) a un permiso. Se mantiene sincronizado con `resources/js/lib/permisos.ts`.
- `rol` y `permisos` no son asignables en masa; solo los cambia otro administrador en Configuración › Usuarios y permisos. El primer administrador se designa con `php artisan zenix:administrador <correo>`.
- Los cambios de permisos se registran en el log de la aplicación. No hay tabla de auditoría (`activity_log` quedó fuera de esta versión).

---

## 4. Maestros de productos y precios

```mermaid
erDiagram
    categorias {
        bigint id PK
        bigint parent_id FK "subcategoría (nullable)"
        string nombre
        boolean activo
    }
    laboratorios {
        bigint id PK
        string nombre
        string pais
        boolean activo
    }
    unidades_medida {
        bigint id PK
        string codigo "SUNAT: NIU, BX, ..."
        string nombre "unidad, caja, blíster, frasco"
    }
    formas_farmaceuticas {
        bigint id PK
        string nombre "tableta, jarabe, inyectable..."
    }
    productos {
        bigint id PK
        string codigo UK
        string codigo_digemid
        string nombre
        string principio_activo
        string concentracion "500 mg"
        bigint categoria_id FK
        bigint laboratorio_id FK
        bigint forma_farmaceutica_id FK
        bigint unidad_minima_id FK "unidad en que se guarda el stock"
        string registro_sanitario
        date vencimiento_registro
        string tipo_afectacion_igv "10 gravado, 20 exonerado, 30 inafecto"
        string condicion_venta "LIBRE, RECETA, RECETA_RETENIDA"
        boolean controlado "estupefacientes / psicotrópicos"
        string condicion_almacenamiento "AMBIENTE, REFRIGERADO, CONGELADO"
        decimal temperatura_min
        decimal temperatura_max
        decimal stock_minimo
        decimal stock_maximo
        string imagen
        boolean activo
        timestamp deleted_at
    }
    producto_presentaciones {
        bigint id PK
        bigint producto_id FK
        bigint unidad_medida_id FK
        string nombre "Caja x 100, Blíster x 10, Unidad"
        decimal factor "unidades mínimas que contiene"
        string codigo_barras UK
        decimal precio_venta "precio base"
        boolean es_compra "presentación por defecto en compras"
        boolean es_venta "presentación por defecto en ventas"
        boolean activo
    }
    listas_precio {
        bigint id PK
        string nombre "Público, Farmacias, Clínicas, Mayorista"
        bigint moneda_id FK
        boolean es_defecto
        boolean activo
    }
    lista_precio_detalles {
        bigint id PK
        bigint lista_precio_id FK
        bigint producto_presentacion_id FK
        decimal precio
        decimal precio_minimo "tope de descuento del vendedor"
    }

    categorias ||--o{ categorias : "padre"
    categorias ||--o{ productos : ""
    laboratorios ||--o{ productos : ""
    formas_farmaceuticas ||--o{ productos : ""
    unidades_medida ||--o{ productos : "unidad mínima"
    productos ||--|{ producto_presentaciones : ""
    unidades_medida ||--o{ producto_presentaciones : ""
    listas_precio ||--o{ lista_precio_detalles : ""
    producto_presentaciones ||--o{ lista_precio_detalles : ""
```

Reglas:

- Cada producto tiene al menos una presentación con `factor = 1` (la unidad mínima).
- Ejemplo: _Paracetamol 500 mg_ → Unidad (factor 1), Blíster x 10 (factor 10), Caja x 100 (factor 100). Se compra 5 cajas → entran 500 unidades al stock.
- `UNIQUE(lista_precio_id, producto_presentacion_id)`. Si no hay precio en la lista del cliente se usa `producto_presentaciones.precio_venta`.

---

## 5. Almacenes, lotes y kardex

```mermaid
erDiagram
    almacenes {
        bigint id PK
        string codigo UK
        string nombre
        string direccion
        string ubigeo
        string codigo_establecimiento "anexo SUNAT"
        bigint responsable_id FK "users"
        boolean es_principal
        boolean permite_venta
        boolean activo
    }
    lotes {
        bigint id PK
        bigint producto_id FK
        string numero_lote
        date fecha_fabricacion
        date fecha_vencimiento
        string estado "CUARENTENA, LIBERADO, BLOQUEADO, VENCIDO"
        bigint proveedor_id FK "primer ingreso"
        string motivo_estado "motivo de cuarentena o bloqueo"
        bigint estado_actualizado_por FK "users"
        datetime estado_actualizado_at
    }
    stock_lotes {
        bigint id PK
        bigint almacen_id FK
        bigint lote_id FK
        bigint producto_id FK "desnormalizado para consultas"
        decimal cantidad "en unidad mínima"
        decimal cantidad_reservada "pedidos aprobados"
        decimal costo_unitario
    }
    kardex {
        bigint id PK
        datetime fecha
        bigint almacen_id FK
        bigint producto_id FK
        bigint lote_id FK
        string tipo_movimiento "INVENTARIO_INICIAL, COMPRA, VENTA, DEVOLUCION_CLIENTE, DEVOLUCION_PROVEEDOR, TRANSF_SALIDA, TRANSF_ENTRADA, AJUSTE_ENTRADA, AJUSTE_SALIDA, AJUSTE_COSTO, ANULACION"
        string documento_type "morph: compra, recepcion, venta, transferencia, ajuste_inventario"
        bigint documento_id
        string documento_ref "F001-000123"
        decimal cantidad_entrada
        decimal cantidad_salida
        decimal saldo_cantidad "saldo producto-almacén"
        decimal saldo_lote "saldo del lote en el almacén"
        decimal costo_unitario
        decimal costo_total
        decimal costo_promedio "tras el movimiento"
        decimal saldo_valorizado
        bigint user_id FK
        string observacion
    }
    recepciones {
        bigint id PK
        bigint serie_id FK "NOTA_INGRESO (NI01, global)"
        string numero UK
        date fecha
        bigint orden_compra_id FK
        bigint proveedor_id FK
        bigint almacen_id FK
        string guia_remision
        string estado "REGISTRADA, ANULADA"
        string estado_facturacion "PENDIENTE, PARCIAL, FACTURADA"
        bigint user_id FK
        string observacion
    }
    recepcion_detalles {
        bigint id PK
        bigint recepcion_id FK
        bigint orden_compra_detalle_id FK
        bigint producto_id FK
        bigint producto_presentacion_id FK
        bigint lote_id FK
        decimal cantidad "en la presentación"
        decimal bonificacion
        decimal factor
        decimal cantidad_unidades "(cantidad + bonificación) × factor"
        decimal costo_unitario "precio de la OC por unidad mínima, en moneda base"
        decimal cantidad_facturada "en la presentación"
    }
    transferencias {
        bigint id PK
        bigint serie_id FK
        string numero UK
        datetime fecha
        bigint almacen_origen_id FK
        bigint almacen_destino_id FK
        string estado "BORRADOR, EN_TRANSITO, RECIBIDA, ANULADA"
        bigint user_id FK
        bigint recibido_por FK "users"
        datetime recibido_at
    }
    transferencia_detalles {
        bigint id PK
        bigint transferencia_id FK
        bigint producto_id FK
        bigint lote_id FK
        decimal cantidad
        decimal cantidad_recibida
    }
    ajustes_inventario {
        bigint id PK
        bigint serie_id FK
        string numero UK
        datetime fecha
        bigint almacen_id FK
        string motivo "INVENTARIO_INICIAL, INVENTARIO_FISICO, MERMA, VENCIDO, ROTURA, MUESTRA_MEDICA, OTRO"
        string estado "BORRADOR, APROBADO, ANULADO"
        bigint user_id FK
        bigint aprobado_por FK "users"
    }
    ajuste_detalles {
        bigint id PK
        bigint ajuste_id FK
        bigint producto_id FK
        bigint lote_id FK
        decimal cantidad_sistema
        decimal cantidad_fisica
        decimal diferencia
        decimal costo_unitario
    }

    almacenes ||--o{ stock_lotes : ""
    lotes ||--o{ stock_lotes : ""
    almacenes ||--o{ kardex : ""
    lotes ||--o{ kardex : ""
    almacenes ||--o{ recepciones : ""
    recepciones ||--|{ recepcion_detalles : ""
    lotes ||--o{ recepcion_detalles : ""
    almacenes ||--o{ transferencias : "origen"
    almacenes ||--o{ transferencias : "destino"
    transferencias ||--|{ transferencia_detalles : ""
    lotes ||--o{ transferencia_detalles : ""
    almacenes ||--o{ ajustes_inventario : ""
    ajustes_inventario ||--|{ ajuste_detalles : ""
    lotes ||--o{ ajuste_detalles : ""
```

Reglas:

- `UNIQUE(producto_id, numero_lote)` en `lotes`; `UNIQUE(almacen_id, lote_id)` en `stock_lotes`.
- Stock disponible para vender = `cantidad - cantidad_reservada`, solo lotes `LIBERADO` y no vencidos, en almacenes con `permite_venta`.
- Una tarea programada diaria (`inventario:marcar-vencidos`, 00:10) marca como `VENCIDO` los lotes con `fecha_vencimiento < hoy`.
- **Recepción**: la nota de ingreso registra lo que llegó de una orden de compra; cada línea crea u obtiene el lote (los lotes nuevos entran `LIBERADO`), suma a `stock_lotes` e inserta `COMPRA` en el kardex al precio de la OC. Actualiza `orden_compra_detalles.cantidad_recibida`. No se anula si ya tiene algo facturado.
- **Transferencias**: `BORRADOR → EN_TRANSITO` (sale del origen, `TRANSF_SALIDA`) `→ RECIBIDA` (entra al destino, `TRANSF_ENTRADA`, al costo de salida). Si llega menos, la diferencia queda en `cantidad - cantidad_recibida`. Solo se transfieren lotes liberados, vigentes y con stock libre.
- **Ajustes**: se registran en `BORRADOR` y mueven stock al aprobarlos, siempre por un usuario distinto de quien los registró. Un ajuste aprobado no se anula: se corrige con otro.
- Los niveles `productos.stock_minimo` y `stock_maximo` se evalúan **por almacén**.

---

## 6. Terceros

```mermaid
erDiagram
    proveedores {
        bigint id PK
        string tipo_documento "RUC, DNI, CE"
        string numero_documento UK
        string razon_social
        string nombre_comercial
        string direccion
        string telefono
        string email
        bigint moneda_id FK
        int dias_credito
        boolean activo
        timestamp deleted_at
    }
    proveedor_contactos {
        bigint id PK
        bigint proveedor_id FK
        string nombre
        string cargo
        string telefono
        string email "recibe solicitudes de cotización"
        boolean principal
    }
    proveedor_productos {
        bigint id PK
        bigint proveedor_id FK
        bigint producto_id FK
        string codigo_proveedor
        decimal ultimo_precio
        date fecha_ultimo_precio
        boolean preferido
    }
    clientes {
        bigint id PK
        string tipo_documento "RUC, DNI, CE"
        string numero_documento UK
        string razon_social
        string tipo_cliente "FARMACIA, BOTICA, CLINICA, HOSPITAL, DISTRIBUIDOR, PUBLICO"
        string autorizacion_digemid
        string direccion_fiscal
        string ubigeo
        string telefono
        string email
        bigint lista_precio_id FK
        bigint vendedor_id FK "vendedor asignado"
        string condicion_pago "CONTADO, CREDITO"
        decimal limite_credito
        int dias_credito
        boolean bloqueado "por deuda vencida"
        boolean activo
        timestamp deleted_at
    }
    cliente_direcciones {
        bigint id PK
        bigint cliente_id FK
        string nombre "Local Miraflores"
        string direccion
        string ubigeo
        string contacto
        string telefono
        boolean principal
    }
    vendedores {
        bigint id PK
        bigint user_id FK "acceso al sistema (nullable)"
        string codigo UK
        string nombres
        string numero_documento
        string telefono
        decimal comision_porcentaje "comisión base"
        string base_comision "VENTA_NETA, COBRADO, UTILIDAD"
        decimal meta_mensual
        boolean activo
    }

    proveedores ||--o{ proveedor_contactos : ""
    proveedores ||--o{ proveedor_productos : ""
    clientes ||--o{ cliente_direcciones : ""
    vendedores ||--o{ clientes : "cartera"
```

Reglas:

- `UNIQUE(proveedor_id, producto_id)` en `proveedor_productos`; `ultimo_precio` se actualiza al registrar una compra.

---

## 7. Cotización a proveedores (comparativo producto por producto)

Flujo: se crea una **solicitud** con los productos y cantidades requeridas → se **invita** a varios
proveedores (se sugieren los de `proveedor_productos`) → cada proveedor registra su **cotización** con precio
por ítem → se muestra la matriz **producto × proveedor** resaltando el mejor precio efectivo → se marca el
ítem ganador (`seleccionado`) por producto → se generan las **órdenes de compra** agrupando los ganadores
por proveedor.

```mermaid
erDiagram
    solicitudes_cotizacion {
        bigint id PK
        bigint serie_id FK
        string numero UK "SC01-000001"
        date fecha
        date fecha_limite "plazo de respuesta"
        bigint almacen_id FK "destino"
        string estado "BORRADOR, ENVIADA, EN_EVALUACION, ADJUDICADA, CERRADA, ANULADA"
        bigint user_id FK
        string observacion
    }
    solicitud_cotizacion_detalles {
        bigint id PK
        bigint solicitud_id FK
        bigint producto_id FK
        bigint producto_presentacion_id FK
        decimal cantidad
        string especificaciones
    }
    solicitud_cotizacion_proveedores {
        bigint id PK
        bigint solicitud_id FK
        bigint proveedor_id FK
        bigint proveedor_contacto_id FK
        datetime enviado_at
        string token_respuesta "enlace para que el proveedor llene su oferta"
        string estado "PENDIENTE, RESPONDIO, NO_RESPONDIO"
    }
    cotizaciones_proveedor {
        bigint id PK
        bigint solicitud_id FK
        bigint proveedor_id FK
        string numero_proveedor "n° cotización del proveedor"
        date fecha
        date valida_hasta
        bigint moneda_id FK
        decimal tipo_cambio
        string condicion_pago "CONTADO, CREDITO_30..."
        int dias_entrega
        decimal subtotal
        decimal igv
        decimal total
        string archivo "PDF adjunto"
    }
    cotizacion_proveedor_detalles {
        bigint id PK
        bigint cotizacion_id FK
        bigint solicitud_detalle_id FK "ítem solicitado que se compara"
        bigint producto_id FK
        bigint producto_presentacion_id FK
        decimal cantidad_ofertada
        decimal precio_unitario
        decimal descuento_porcentaje
        decimal bonificacion "unidades sin costo"
        decimal precio_efectivo "por unidad mínima, en moneda base"
        date fecha_vencimiento_ofertada
        int dias_entrega
        boolean disponible
        boolean seleccionado "ganador del ítem"
        string motivo_seleccion "si no es el más barato"
    }

    solicitudes_cotizacion ||--|{ solicitud_cotizacion_detalles : ""
    solicitudes_cotizacion ||--|{ solicitud_cotizacion_proveedores : ""
    solicitudes_cotizacion ||--o{ cotizaciones_proveedor : ""
    cotizaciones_proveedor ||--|{ cotizacion_proveedor_detalles : ""
    solicitud_cotizacion_detalles ||--o{ cotizacion_proveedor_detalles : "comparativo"
```

Reglas:

- `UNIQUE(solicitud_id, proveedor_id)` en `cotizaciones_proveedor` y `solicitud_cotizacion_proveedores`.
- Solo un `seleccionado = true` por `solicitud_detalle_id`.
- `precio_efectivo = precio_unitario × (1 − desc%) × cantidad / (cantidad + bonificación) / factor × tipo_cambio`: así se comparan proveedores que cotizan en presentaciones, monedas y bonificaciones distintas.
- Elegir un ítem que no es el más barato exige `motivo_seleccion` (vencimiento más largo, menor tiempo de entrega, etc.).

---

## 8. Compras

```mermaid
erDiagram
    ordenes_compra {
        bigint id PK
        bigint serie_id FK
        string numero UK "OC01-000001"
        date fecha
        bigint proveedor_id FK
        bigint almacen_id FK
        bigint solicitud_cotizacion_id FK "nullable"
        bigint moneda_id FK
        decimal tipo_cambio
        string condicion_pago
        date fecha_entrega
        decimal subtotal
        decimal igv
        decimal total
        string estado "BORRADOR, APROBADA, PARCIAL, RECIBIDA, ANULADA"
        bigint user_id FK
        bigint aprobado_por FK "users"
    }
    orden_compra_detalles {
        bigint id PK
        bigint orden_compra_id FK
        bigint producto_id FK
        bigint producto_presentacion_id FK
        bigint cotizacion_detalle_id FK "nullable"
        decimal cantidad
        decimal cantidad_recibida
        decimal precio_unitario
        decimal descuento
        decimal subtotal
    }
    compras {
        bigint id PK
        bigint proveedor_id FK
        bigint almacen_id FK
        bigint orden_compra_id FK "nullable"
        string tipo_comprobante "FACTURA, BOLETA, NOTA_CREDITO, NOTA_DEBITO"
        string serie
        string numero
        bigint compra_referencia_id FK "documento que modifica la nota"
        date fecha_emision
        date fecha_vencimiento_pago
        bigint moneda_id FK
        decimal tipo_cambio
        decimal subtotal
        decimal igv
        decimal total
        decimal saldo "pendiente de pago"
        string estado "REGISTRADA, ANULADA"
        string estado_pago "PENDIENTE, PARCIAL, PAGADO"
        boolean ingresa_stock "true solo en compra directa sin orden"
        bigint user_id FK
    }
    compra_detalles {
        bigint id PK
        bigint compra_id FK
        bigint orden_compra_detalle_id FK "nullable (compras anteriores a la recepción)"
        bigint recepcion_detalle_id FK "nullable: línea de la nota de ingreso que se factura"
        bigint producto_id FK
        bigint producto_presentacion_id FK
        bigint lote_id FK
        string numero_lote
        date fecha_vencimiento
        decimal cantidad "en la presentación"
        decimal factor
        decimal cantidad_unidades "cantidad × factor"
        decimal bonificacion
        decimal precio_unitario
        decimal descuento
        decimal costo_unitario "por unidad mínima, con bonif., en moneda base"
        decimal subtotal
    }

    ordenes_compra ||--|{ orden_compra_detalles : ""
    ordenes_compra ||--o{ compras : ""
    compras ||--|{ compra_detalles : ""
    compras ||--o{ compras : "nota de crédito/débito"
    orden_compra_detalles ||--o{ recepcion_detalles : "recepción"
    recepcion_detalles ||--o{ compra_detalles : "facturación"
```

Reglas:

- `UNIQUE(proveedor_id, tipo_comprobante, serie, numero)` en `compras`.
- **Con orden de compra**: solo se factura lo que el almacén ya recibió (`recepcion_detalle_id` obligatorio). La factura no mueve stock: suma `recepcion_detalles.cantidad_facturada`, actualiza `recepciones.estado_facturacion` y, si el precio difiere del de la OC, inserta `AJUSTE_COSTO` en el kardex.
- **Compra directa** (sin orden, `ingresa_stock = true`): se crea/obtiene el `lote`, se incrementa `stock_lotes` y se inserta `COMPRA` en el kardex.
- En ambos casos se actualiza `proveedor_productos.ultimo_precio`. Anular revierte el ajuste de costo y libera lo facturado, o retira el stock si la compra lo ingresó.
- Una `NOTA_CREDITO` con detalle de productos genera `DEVOLUCION_PROVEEDOR` en el kardex.

---

## 9. Ventas

```mermaid
erDiagram
    pedidos_venta {
        bigint id PK
        bigint serie_id FK
        string numero UK
        datetime fecha
        bigint cliente_id FK
        bigint cliente_direccion_id FK "dirección de entrega"
        bigint vendedor_id FK
        bigint almacen_id FK
        bigint lista_precio_id FK
        string tipo "COTIZACION, PEDIDO"
        date valido_hasta
        decimal subtotal
        decimal igv
        decimal total
        string estado "BORRADOR, APROBADO, FACTURADO, VENCIDO, ANULADO"
        bigint user_id FK
    }
    pedido_venta_detalles {
        bigint id PK
        bigint pedido_id FK
        bigint producto_id FK
        bigint producto_presentacion_id FK
        decimal cantidad
        decimal precio_unitario
        decimal descuento
        decimal subtotal
    }
    ventas {
        bigint id PK
        bigint serie_id FK
        string tipo_comprobante "FACTURA, BOLETA, NOTA_CREDITO, NOTA_VENTA"
        string serie
        int numero
        bigint pedido_id FK "nullable"
        bigint venta_referencia_id FK "nota de crédito"
        string motivo_nota "SUNAT catálogo 09"
        bigint cliente_id FK
        bigint cliente_direccion_id FK
        bigint vendedor_id FK
        bigint almacen_id FK
        datetime fecha_emision
        date fecha_vencimiento
        string condicion_pago "CONTADO, CREDITO"
        bigint moneda_id FK
        decimal tipo_cambio
        decimal op_gravada
        decimal op_exonerada
        decimal op_inafecta
        decimal descuento
        decimal igv
        decimal total
        decimal saldo "pendiente de cobro"
        decimal costo_total "para utilidad"
        string estado "EMITIDA, ANULADA"
        string estado_pago "PENDIENTE, PARCIAL, PAGADO"
        bigint user_id FK
    }
    venta_detalles {
        bigint id PK
        bigint venta_id FK
        bigint producto_id FK
        bigint producto_presentacion_id FK
        bigint lote_id FK "asignado por FEFO"
        decimal cantidad "en la presentación"
        decimal factor
        decimal cantidad_unidades "cantidad × factor"
        decimal precio_unitario
        decimal descuento
        string tipo_afectacion_igv
        decimal costo_unitario "por unidad mínima"
        decimal subtotal
        decimal igv
        decimal total
    }

    pedidos_venta ||--|{ pedido_venta_detalles : ""
    pedidos_venta ||--o{ ventas : ""
    ventas ||--|{ venta_detalles : ""
    ventas ||--o{ ventas : "nota de crédito"
```

Reglas:

- `UNIQUE(tipo_comprobante, serie, numero)` en `ventas`.
- Aprobar un pedido reserva stock (`cantidad_reservada`); facturarlo o anularlo libera la reserva.
- Al emitir: se descuenta `stock_lotes` por **FEFO** (primero en vencer, primero en salir) entre lotes `LIBERADO`; un ítem puede partirse en varias líneas si toma más de un lote. Se inserta `VENTA` en `kardex`.
- Venta a crédito bloqueada si el cliente está `bloqueado` o supera su `limite_credito` (suma de `ventas.saldo`).
- Precio por debajo de `precio_minimo` de la lista requiere permiso `ventas.precio_bajo_minimo`.

---

## 10. Tesorería (cobros y pagos)

```mermaid
erDiagram
    metodos_pago {
        bigint id PK
        string nombre "EFECTIVO, TRANSFERENCIA, YAPE, PLIN, TARJETA, CHEQUE"
        boolean requiere_referencia
        boolean activo
    }
    cobros {
        bigint id PK
        bigint serie_id FK
        string numero UK
        date fecha
        bigint cliente_id FK
        bigint vendedor_id FK "quien cobró"
        bigint metodo_pago_id FK
        string referencia "n° operación"
        bigint moneda_id FK
        decimal tipo_cambio
        decimal monto
        string estado "REGISTRADO, ANULADO"
        bigint user_id FK
    }
    cobro_aplicaciones {
        bigint id PK
        bigint cobro_id FK
        bigint venta_id FK
        decimal monto
    }
    pagos {
        bigint id PK
        bigint serie_id FK
        string numero UK
        date fecha
        bigint proveedor_id FK
        bigint metodo_pago_id FK
        string referencia
        bigint moneda_id FK
        decimal tipo_cambio
        decimal monto
        string estado "REGISTRADO, ANULADO"
        bigint user_id FK
    }
    pago_aplicaciones {
        bigint id PK
        bigint pago_id FK
        bigint compra_id FK
        decimal monto
    }

    metodos_pago ||--o{ cobros : ""
    metodos_pago ||--o{ pagos : ""
    cobros ||--|{ cobro_aplicaciones : ""
    pagos ||--|{ pago_aplicaciones : ""
```

Reglas:

- Un cobro puede cancelar varias facturas y una factura recibir varios cobros. Aplicar o anular un cobro recalcula `ventas.saldo` y `estado_pago` (igual para pagos/compras).
- Las ventas al `CONTADO` generan su cobro automáticamente.

---

## 11. Comisiones

```mermaid
erDiagram
    reglas_comision {
        bigint id PK
        bigint vendedor_id FK "nullable = todos"
        bigint categoria_id FK "nullable"
        bigint laboratorio_id FK "nullable"
        bigint producto_id FK "nullable"
        decimal porcentaje
        int prioridad
        date vigente_desde
        date vigente_hasta
        boolean activo
    }
    comisiones {
        bigint id PK
        bigint vendedor_id FK
        bigint venta_id FK
        bigint venta_detalle_id FK "nullable si es por venta"
        bigint cobro_aplicacion_id FK "si la base es COBRADO"
        bigint regla_comision_id FK "nullable = % base del vendedor"
        decimal base_calculo
        decimal porcentaje
        decimal monto
        string estado "PENDIENTE, LIQUIDADA, ANULADA"
        bigint liquidacion_id FK "nullable"
    }
    liquidaciones_comision {
        bigint id PK
        string numero UK
        bigint vendedor_id FK
        date periodo_desde
        date periodo_hasta
        decimal total_ventas
        decimal total_comision
        decimal ajustes "bonos o descuentos"
        decimal total_pagar
        string estado "BORRADOR, APROBADA, PAGADA"
        date fecha_pago
        bigint user_id FK
    }

    reglas_comision ||--o{ comisiones : "aplicada"
    liquidaciones_comision ||--o{ comisiones : ""
```

Reglas:

- Se busca la regla vigente más específica (producto → laboratorio → categoría → vendedor, desempate por `prioridad`); si no hay, se usa `vendedores.comision_porcentaje`.
- Según `vendedores.base_comision`:
    - `VENTA_NETA`: la comisión nace al emitir la venta, sobre el valor sin IGV.
    - `COBRADO`: nace con cada `cobro_aplicaciones`, proporcional a lo cobrado.
    - `UTILIDAD`: sobre `(precio − costo_unitario) × cantidad`.
- Anular la venta (o una nota de crédito) anula o descuenta la comisión pendiente; si ya fue liquidada, se refleja como ajuste negativo en la siguiente liquidación.

---

## Índices y restricciones clave

| Tabla                     | Restricción                                                                                    |
| ------------------------- | ---------------------------------------------------------------------------------------------- |
| `empresa`                 | una sola fila (`id = 1`), `UNIQUE(ruc)`                                                        |
| `series`                  | `UNIQUE(tipo_documento, serie)`                                                                |
| `tipos_cambio`            | `UNIQUE(moneda_id, fecha)`                                                                     |
| `productos`               | `UNIQUE(codigo)`, índices en `nombre`, `principio_activo`                                      |
| `producto_presentaciones` | `UNIQUE(codigo_barras)`, `UNIQUE(producto_id, unidad_medida_id, factor)`                       |
| `lotes`                   | `UNIQUE(producto_id, numero_lote)`, índice `(fecha_vencimiento, estado)`                       |
| `stock_lotes`             | `UNIQUE(almacen_id, lote_id)`, `CHECK(cantidad >= 0)`, `CHECK(cantidad_reservada <= cantidad)` |
| `kardex`                  | índice `(producto_id, almacen_id, fecha, id)`, índice `(documento_type, documento_id)`         |
| `ordenes_compra`          | índice `(fecha, id)`                                                                           |
| `recepciones`             | `UNIQUE(numero)`, índice `(orden_compra_id, estado, estado_facturacion)`                       |
| `ventas`                  | `UNIQUE(tipo_comprobante, serie, numero)`, índice `(cliente_id, estado_pago)`                  |
| `compras`                 | `UNIQUE(proveedor_id, tipo_comprobante, serie, numero)`                                        |
| `cotizaciones_proveedor`  | `UNIQUE(solicitud_id, proveedor_id)`                                                           |
| `proveedor_productos`     | `UNIQUE(proveedor_id, producto_id)`                                                            |
| `lista_precio_detalles`   | `UNIQUE(lista_precio_id, producto_presentacion_id)`                                            |

## Notas de diseño

- **Kardex como fuente de verdad**: `stock_lotes` es un saldo materializado. Todo movimiento pasa por un único `InventarioService` que, en una transacción con `lockForUpdate` sobre `stock_lotes`, inserta en `kardex` y actualiza el saldo. Nunca se edita el kardex: anular genera un movimiento inverso (`ANULACION`).
- **Unidad mínima**: cantidades de stock y kardex siempre en unidad mínima; las presentaciones solo existen en documentos (se guarda `factor` en el detalle para que un cambio posterior en la presentación no altere el histórico).
- **Costeo**: costo promedio ponderado por producto-almacén (configurable en `empresa.metodo_costeo`); `venta_detalles.costo_unitario` congela el costo al momento de la venta para calcular utilidad y comisiones.
- **Datos de empresa en documentos**: los PDF (A4 y ticket 80 mm) toman logo, RUC, dirección, pie y cuentas bancarias de `empresa`. Al emitir un comprobante no se copian esos datos; si se requiere inmutabilidad legal, se guarda el PDF generado.
- **Alertas** (dashboard): stock bajo `stock_minimo`, lotes que vencen en `empresa.dias_alerta_vencimiento`, registros sanitarios por vencer, facturas por cobrar/pagar vencidas, tipo de cambio del día no registrado.
- **Auditoría**: los cambios de permisos se registran en el log de la aplicación. Una tabla `activity_log` para maestros sensibles queda para una versión posterior.
- **Fuera de alcance de esta versión**: facturación electrónica SUNAT (envío XML/CDR — se dejan listos `series.es_electronico`, `motivo_nota` y `tipo_afectacion_igv`), guías de remisión, caja chica, contabilidad.
