# Zenix — Diagrama de Base de Datos

Sistema de gestión para empresa de compra y venta de productos farmacéuticos.
Stack: Laravel 13 + Inertia + Vue 3. Motor sugerido: MySQL 8 / PostgreSQL.

## Módulos

| Módulo | Tablas |
|---|---|
| Seguridad | `users`, `roles`, `permissions` (spatie/laravel-permission) |
| Maestros | `categorias`, `laboratorios`, `unidades_medida`, `formas_farmaceuticas`, `productos` |
| Almacenes e inventario | `almacenes`, `lotes`, `stock_lotes`, `kardex`, `transferencias`, `transferencia_detalles`, `ajustes_inventario`, `ajuste_detalles` |
| Terceros | `proveedores`, `clientes`, `vendedores` |
| Cotización a proveedores | `solicitudes_cotizacion`, `solicitud_cotizacion_detalles`, `solicitud_cotizacion_proveedores`, `cotizaciones_proveedor`, `cotizacion_proveedor_detalles` |
| Compras | `ordenes_compra`, `orden_compra_detalles`, `compras`, `compra_detalles` |
| Ventas | `series_comprobante`, `ventas`, `venta_detalles` |
| Comisiones | `reglas_comision`, `comisiones`, `liquidaciones_comision` |

---

## 1. Vista general (relaciones)

```mermaid
erDiagram
    users ||--o| vendedores : "es"
    vendedores ||--o{ ventas : "realiza"
    vendedores ||--o{ comisiones : "gana"
    vendedores ||--o{ liquidaciones_comision : "recibe"

    categorias ||--o{ productos : "clasifica"
    laboratorios ||--o{ productos : "fabrica"
    unidades_medida ||--o{ productos : "mide"
    formas_farmaceuticas ||--o{ productos : "presenta"

    productos ||--o{ lotes : "tiene"
    almacenes ||--o{ stock_lotes : "guarda"
    lotes ||--o{ stock_lotes : "stock en"
    productos ||--o{ kardex : "movimientos"
    lotes ||--o{ kardex : "movimientos"
    almacenes ||--o{ kardex : "movimientos"

    solicitudes_cotizacion ||--|{ solicitud_cotizacion_detalles : "pide"
    solicitudes_cotizacion ||--|{ solicitud_cotizacion_proveedores : "invita"
    proveedores ||--o{ solicitud_cotizacion_proveedores : "invitado"
    solicitudes_cotizacion ||--o{ cotizaciones_proveedor : "recibe"
    proveedores ||--o{ cotizaciones_proveedor : "responde"
    cotizaciones_proveedor ||--|{ cotizacion_proveedor_detalles : "ofrece"
    solicitud_cotizacion_detalles ||--o{ cotizacion_proveedor_detalles : "se compara"

    proveedores ||--o{ ordenes_compra : "recibe"
    cotizaciones_proveedor ||--o{ ordenes_compra : "origina"
    ordenes_compra ||--|{ orden_compra_detalles : "contiene"
    ordenes_compra ||--o{ compras : "se recibe en"
    proveedores ||--o{ compras : "factura"
    almacenes ||--o{ compras : "ingresa a"
    compras ||--|{ compra_detalles : "contiene"
    lotes ||--o{ compra_detalles : "ingresa"

    clientes ||--o{ ventas : "compra"
    almacenes ||--o{ ventas : "despacha"
    series_comprobante ||--o{ ventas : "numera"
    ventas ||--|{ venta_detalles : "contiene"
    lotes ||--o{ venta_detalles : "sale"
    ventas ||--o{ comisiones : "genera"
    liquidaciones_comision ||--o{ comisiones : "agrupa"

    almacenes ||--o{ transferencias : "origen/destino"
    transferencias ||--|{ transferencia_detalles : "contiene"
    almacenes ||--o{ ajustes_inventario : "ajusta"
    ajustes_inventario ||--|{ ajuste_detalles : "contiene"
```

---

## 2. Maestros de productos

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
        string codigo "NIU, CAJ, FRA, BLI"
        string nombre
    }
    formas_farmaceuticas {
        bigint id PK
        string nombre "tableta, jarabe, inyectable..."
    }
    productos {
        bigint id PK
        string codigo UK
        string codigo_barras
        string nombre
        string principio_activo
        string concentracion "500 mg"
        bigint categoria_id FK
        bigint laboratorio_id FK
        bigint unidad_medida_id FK
        bigint forma_farmaceutica_id FK
        int unidades_por_presentacion "ej. caja x 100"
        string registro_sanitario "DIGEMID"
        boolean requiere_receta
        boolean controlado
        boolean afecto_igv
        decimal precio_venta
        decimal precio_minimo
        decimal stock_minimo
        decimal costo_promedio
        boolean activo
        timestamps created_updated
        timestamp deleted_at
    }

    categorias ||--o{ categorias : "padre"
    categorias ||--o{ productos : ""
    laboratorios ||--o{ productos : ""
    unidades_medida ||--o{ productos : ""
    formas_farmaceuticas ||--o{ productos : ""
```

---

## 3. Almacenes, lotes y kardex

```mermaid
erDiagram
    almacenes {
        bigint id PK
        string codigo UK
        string nombre
        string direccion
        bigint responsable_id FK "users"
        boolean es_principal
        boolean activo
    }
    lotes {
        bigint id PK
        bigint producto_id FK
        string numero_lote
        date fecha_fabricacion
        date fecha_vencimiento
        bigint proveedor_id FK "primer ingreso"
        timestamps created_updated
    }
    stock_lotes {
        bigint id PK
        bigint almacen_id FK
        bigint lote_id FK
        bigint producto_id FK "desnormalizado para consultas"
        decimal cantidad
        decimal cantidad_reservada
        decimal costo_unitario
    }
    kardex {
        bigint id PK
        datetime fecha
        bigint almacen_id FK
        bigint producto_id FK
        bigint lote_id FK
        string tipo_movimiento "COMPRA, VENTA, TRANSF_ENTRADA, TRANSF_SALIDA, AJUSTE_ENTRADA, AJUSTE_SALIDA, DEVOLUCION_CLIENTE, DEVOLUCION_PROVEEDOR, INVENTARIO_INICIAL"
        string documento_type "morph: compras, ventas, transferencias..."
        bigint documento_id
        string documento_ref "F001-000123"
        decimal cantidad_entrada
        decimal cantidad_salida
        decimal saldo_cantidad "saldo producto-almacén"
        decimal costo_unitario
        decimal costo_total
        decimal saldo_valorizado
        bigint user_id FK
        string observacion
    }
    transferencias {
        bigint id PK
        string numero UK
        datetime fecha
        bigint almacen_origen_id FK
        bigint almacen_destino_id FK
        string estado "BORRADOR, EN_TRANSITO, RECIBIDA, ANULADA"
        bigint user_id FK
        string observacion
    }
    transferencia_detalles {
        bigint id PK
        bigint transferencia_id FK
        bigint producto_id FK
        bigint lote_id FK
        decimal cantidad
    }
    ajustes_inventario {
        bigint id PK
        string numero UK
        datetime fecha
        bigint almacen_id FK
        string motivo "INVENTARIO, MERMA, VENCIDO, ROTURA, OTRO"
        string estado "BORRADOR, APROBADO, ANULADO"
        bigint user_id FK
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
    almacenes ||--o{ transferencias : "origen"
    almacenes ||--o{ transferencias : "destino"
    transferencias ||--|{ transferencia_detalles : ""
    lotes ||--o{ transferencia_detalles : ""
    almacenes ||--o{ ajustes_inventario : ""
    ajustes_inventario ||--|{ ajuste_detalles : ""
    lotes ||--o{ ajuste_detalles : ""
```

---

## 4. Terceros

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
        string contacto
        int dias_credito
        boolean activo
        timestamp deleted_at
    }
    clientes {
        bigint id PK
        string tipo_documento "RUC, DNI, CE"
        string numero_documento UK
        string razon_social
        string tipo_cliente "FARMACIA, BOTICA, CLINICA, HOSPITAL, DISTRIBUIDOR, PUBLICO"
        string direccion
        string ubigeo
        string telefono
        string email
        decimal limite_credito
        int dias_credito
        bigint vendedor_id FK "vendedor asignado"
        boolean activo
        timestamp deleted_at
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
    users {
        bigint id PK
        string name
        string email UK
        string password
    }

    users ||--o| vendedores : ""
    vendedores ||--o{ clientes : "cartera"
```

---

## 5. Cotización a proveedores (comparativo producto por producto)

Flujo: se crea una **solicitud** con los productos y cantidades requeridas → se **invita** a varios
proveedores → cada proveedor registra su **cotización** con precio por ítem → se muestra la matriz
**producto × proveedor** → se marca el ítem ganador (`seleccionado`) por producto → se generan las
**órdenes de compra** agrupando los ítems ganadores por proveedor.

```mermaid
erDiagram
    solicitudes_cotizacion {
        bigint id PK
        string numero UK "SC-2026-0001"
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
        decimal cantidad
        string especificaciones
    }
    solicitud_cotizacion_proveedores {
        bigint id PK
        bigint solicitud_id FK
        bigint proveedor_id FK
        datetime enviado_at
        string estado "PENDIENTE, RESPONDIO, NO_RESPONDIO"
    }
    cotizaciones_proveedor {
        bigint id PK
        bigint solicitud_id FK
        bigint proveedor_id FK
        string numero_proveedor "n° cotización del proveedor"
        date fecha
        date valida_hasta
        string moneda "PEN, USD"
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
        decimal cantidad_ofertada
        decimal precio_unitario
        decimal descuento
        decimal bonificacion "unidades sin costo"
        decimal precio_efectivo "precio neto tras desc./bonif. en PEN"
        date fecha_vencimiento_ofertada
        int dias_entrega
        boolean disponible
        boolean seleccionado "ganador del ítem"
        string observacion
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
- `precio_efectivo` normalizado a soles para que el comparativo sea justo entre monedas, descuentos y bonificaciones.

---

## 6. Compras

```mermaid
erDiagram
    ordenes_compra {
        bigint id PK
        string numero UK "OC-2026-0001"
        date fecha
        bigint proveedor_id FK
        bigint almacen_id FK
        bigint cotizacion_proveedor_id FK "nullable"
        string moneda
        decimal tipo_cambio
        string condicion_pago
        date fecha_entrega
        decimal subtotal
        decimal igv
        decimal total
        string estado "BORRADOR, APROBADA, PARCIAL, RECIBIDA, ANULADA"
        bigint user_id FK
    }
    orden_compra_detalles {
        bigint id PK
        bigint orden_compra_id FK
        bigint producto_id FK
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
        string tipo_comprobante "FACTURA, BOLETA, GUIA"
        string serie
        string numero
        date fecha_emision
        date fecha_vencimiento_pago
        string moneda
        decimal tipo_cambio
        decimal subtotal
        decimal igv
        decimal total
        string estado "REGISTRADA, ANULADA"
        bigint user_id FK
    }
    compra_detalles {
        bigint id PK
        bigint compra_id FK
        bigint producto_id FK
        bigint lote_id FK
        string numero_lote
        date fecha_vencimiento
        decimal cantidad
        decimal bonificacion
        decimal precio_unitario
        decimal descuento
        decimal costo_unitario "costo real con bonif. en PEN"
        decimal subtotal
    }

    ordenes_compra ||--|{ orden_compra_detalles : ""
    ordenes_compra ||--o{ compras : ""
    compras ||--|{ compra_detalles : ""
```

Reglas:
- `UNIQUE(proveedor_id, tipo_comprobante, serie, numero)` en `compras`.
- Al registrar la compra: se crea/obtiene el `lote` (`UNIQUE(producto_id, numero_lote)`), se incrementa `stock_lotes` y se inserta un registro `COMPRA` en `kardex`.

---

## 7. Ventas y comisiones

```mermaid
erDiagram
    series_comprobante {
        bigint id PK
        string tipo_comprobante "FACTURA, BOLETA, NOTA_CREDITO, NOTA_VENTA"
        string serie "F001, B001"
        int correlativo
        bigint almacen_id FK
        boolean activo
    }
    ventas {
        bigint id PK
        bigint cliente_id FK
        bigint vendedor_id FK
        bigint almacen_id FK
        bigint serie_id FK
        string tipo_comprobante
        string serie
        int numero
        datetime fecha_emision
        date fecha_vencimiento
        string condicion_pago "CONTADO, CREDITO"
        string moneda
        decimal subtotal
        decimal descuento
        decimal igv
        decimal total
        decimal costo_total "para utilidad"
        string estado "EMITIDA, PAGADA, ANULADA"
        bigint venta_referencia_id FK "notas de crédito"
        bigint user_id FK
    }
    venta_detalles {
        bigint id PK
        bigint venta_id FK
        bigint producto_id FK
        bigint lote_id FK "asignado por FEFO"
        decimal cantidad
        decimal precio_unitario
        decimal descuento
        decimal costo_unitario
        decimal subtotal
        decimal igv
        decimal total
    }
    reglas_comision {
        bigint id PK
        bigint vendedor_id FK "nullable = todos"
        bigint categoria_id FK "nullable"
        bigint producto_id FK "nullable"
        decimal porcentaje
        date vigente_desde
        date vigente_hasta
        boolean activo
    }
    comisiones {
        bigint id PK
        bigint vendedor_id FK
        bigint venta_id FK
        bigint venta_detalle_id FK "nullable si es por venta"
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
        string estado "BORRADOR, APROBADA, PAGADA"
        date fecha_pago
        bigint user_id FK
    }

    series_comprobante ||--o{ ventas : ""
    ventas ||--|{ venta_detalles : ""
    ventas ||--o{ ventas : "nota de crédito"
    ventas ||--o{ comisiones : ""
    venta_detalles ||--o{ comisiones : ""
    reglas_comision }o--o| vendedores : ""
    vendedores ||--o{ comisiones : ""
    liquidaciones_comision ||--o{ comisiones : ""
```

Reglas:
- `UNIQUE(tipo_comprobante, serie, numero)` en `ventas`.
- Al emitir: se descuenta `stock_lotes` eligiendo lotes por **FEFO** (primero en vencer, primero en salir) y omitiendo lotes vencidos; un ítem puede partirse en varias líneas si toma más de un lote. Se inserta `VENTA` en `kardex`.
- Comisión: se busca la regla más específica (producto → categoría → vendedor) y si no hay se usa `vendedores.comision_porcentaje`. Anular la venta anula la comisión pendiente.

---

## Índices y restricciones clave

| Tabla | Restricción |
|---|---|
| `productos` | `UNIQUE(codigo)`, índice en `nombre`, `principio_activo`, `codigo_barras` |
| `lotes` | `UNIQUE(producto_id, numero_lote)`, índice en `fecha_vencimiento` |
| `stock_lotes` | `UNIQUE(almacen_id, lote_id)`, `CHECK(cantidad >= 0)` |
| `kardex` | índice `(producto_id, almacen_id, fecha)`, índice `(documento_type, documento_id)` |
| `ventas` | `UNIQUE(tipo_comprobante, serie, numero)` |
| `compras` | `UNIQUE(proveedor_id, tipo_comprobante, serie, numero)` |
| `cotizaciones_proveedor` | `UNIQUE(solicitud_id, proveedor_id)` |

## Notas de diseño

- **Kardex como fuente de verdad**: `stock_lotes` es un saldo materializado; cualquier movimiento se hace en una transacción que inserta en `kardex` y actualiza `stock_lotes` (servicio `InventarioService`). Nunca se edita el kardex: las anulaciones generan un movimiento inverso.
- **Costeo**: costo promedio ponderado por producto-almacén (`kardex.saldo_valorizado / saldo_cantidad`).
- **Alertas**: productos bajo `stock_minimo` y lotes próximos a vencer (ej. 90 días) se consultan desde `stock_lotes` + `lotes`.
- **Auditoría**: todas las tablas transaccionales llevan `user_id`, `created_at`, `updated_at`; los maestros usan `SoftDeletes`.
- **Pendiente / fuera de alcance de esta versión**: cuentas por cobrar y por pagar (cobros, pagos, letras), facturación electrónica SUNAT, devoluciones a proveedor detalladas, listas de precios por tipo de cliente.
