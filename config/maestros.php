<?php

// Acciones otorgables por pantalla. La gestión de accesos es exclusiva del administrador.
$crud = ['ver', 'crear', 'editar', 'eliminar'];
$tercero = [...$crud, 'exportar'];

return [
    'compras.requerimientos' => ['Requerimientos', [...$tercero, 'enviar', 'adjudicar', 'reabrir', 'anular']],
    'compras.cotizaciones' => ['Cotizaciones', $tercero],
    'compras.ordenes_compra' => ['Órdenes de compra', ['ver', 'generar', 'anular', 'exportar']],
    'compras.comprobantes' => ['Comprobantes', ['ver', 'crear', 'anular', 'exportar']],
    'compras.cuentas_pagar' => ['Cuentas por pagar', ['ver', 'pagar', 'pagar_varios', 'anular', 'exportar']],
    'ventas.cotizaciones' => ['Cotizaciones a clientes', ['ver', 'crear', 'editar', 'enviar', 'responder', 'convertir', 'anular', 'exportar']],
    'ventas.pedidos' => ['Pedidos de venta', ['ver', 'crear', 'editar', 'aprobar', 'anular', 'exportar']],
    'ventas.comprobantes' => ['Comprobantes de venta', ['ver', 'crear', 'anular', 'exportar']],
    'ventas.notas_credito' => ['Notas de crédito', ['ver', 'crear', 'anular', 'exportar']],
    'ventas.cuentas_cobrar' => ['Cuentas por cobrar', ['ver', 'cobrar', 'cobrar_varios', 'anular', 'exportar']],
    'ventas.comisiones' => ['Comisiones', ['ver', 'liquidar', 'aprobar', 'pagar', 'exportar']],
    'ventas.reglas_comision' => ['Reglas de comisión', $crud],
    'almacen.productos' => ['Productos', $tercero],
    'almacen.recepciones' => ['Recepciones', ['ver', 'crear', 'anular', 'exportar']],
    'almacen.kardex' => ['Kardex', ['ver', 'exportar']],
    'almacen.lotes' => ['Lotes', ['ver', 'estado', 'exportar']],
    'almacen.transferencias' => ['Transferencias', ['ver', 'crear', 'editar', 'despachar', 'recibir', 'anular', 'exportar']],
    'almacen.ajustes' => ['Ajustes', ['ver', 'crear', 'aprobar', 'anular', 'exportar']],
    'almacen.categorias' => ['Categorías', $crud],
    'almacen.laboratorios' => ['Laboratorios', $crud],
    'almacen.formas_farmaceuticas' => ['Formas farmacéuticas', $crud],
    'almacen.unidades_medida' => ['Unidades de medida', $crud],
    'almacen.listas_precio' => ['Listas de precios', $crud],
    'terceros.clientes' => ['Clientes', $tercero],
    'terceros.proveedores' => ['Proveedores', $tercero],
    'terceros.vendedores' => ['Vendedores', $tercero],
    'configuracion.empresa' => ['Empresa', ['ver', 'editar']],
    'configuracion.sucursales' => ['Sucursales', $crud],
    'configuracion.series' => ['Series', $crud],
    'configuracion.monedas' => ['Monedas', $crud],
    'configuracion.metodos_pago' => ['Métodos de pago', $crud],
];
