<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Ventas: ciclo comercial cotización → pedido (reserva) → comprobante.
 * Agrega moneda, condición y seguimiento a pedidos_venta; atención y enlace de origen a sus líneas;
 * enlaces por línea en venta_detalles (línea de pedido facturada y línea original de una nota de crédito);
 * y el detalle de reservas por lote para liberar exactamente lo retenido.
 * Datos: asigna la moneda base a los documentos existentes, mapea los estados antiguos de las cotizaciones,
 * reparte por FEFO las reservas ya existentes de los pedidos aprobados y, si ya hay sucursales, crea la serie global CV01.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pedidos_venta', function (Blueprint $table) {
            $table->foreignId('moneda_id')->nullable()->after('lista_precio_id')->constrained('monedas')->restrictOnDelete();
            $table->decimal('tipo_cambio', 10, 4)->default(1)->after('moneda_id');
            $table->string('condicion_pago', 10)->default('CONTADO')->after('tipo_cambio');
            $table->unsignedSmallInteger('dias_credito')->default(0)->after('condicion_pago');
            $table->decimal('descuento', 14, 2)->default(0)->after('subtotal');
            $table->foreignId('origen_id')->nullable()->after('tipo')->constrained('pedidos_venta')->nullOnDelete();
            $table->timestamp('enviado_at')->nullable();
            $table->timestamp('respondido_at')->nullable();
            $table->string('motivo_rechazo')->nullable();
            $table->string('motivo_anulacion')->nullable();
            $table->foreignId('aprobado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('aprobado_at')->nullable();

            $table->index(['tipo', 'estado', 'fecha']);
            $table->index(['cliente_id', 'tipo']);
        });

        Schema::table('pedido_venta_detalles', function (Blueprint $table) {
            $table->foreignId('origen_detalle_id')->nullable()->after('pedido_id')->constrained('pedido_venta_detalles')->nullOnDelete();
            $table->decimal('factor', 14, 3)->default(1)->after('cantidad');
            $table->decimal('cantidad_atendida', 14, 3)->default(0)->after('factor');
            $table->string('tipo_afectacion_igv', 2)->default('10')->after('descuento');
            $table->decimal('igv', 14, 2)->default(0)->after('subtotal');
            $table->decimal('total', 14, 2)->default(0)->after('igv');
        });

        // Trazabilidad por línea: qué línea de pedido factura y qué línea original modifica una nota de crédito
        Schema::table('venta_detalles', function (Blueprint $table) {
            $table->foreignId('pedido_detalle_id')->nullable()->after('venta_id')->constrained('pedido_venta_detalles')->nullOnDelete();
            $table->foreignId('venta_detalle_referencia_id')->nullable()->after('pedido_detalle_id')->constrained('venta_detalles')->restrictOnDelete();
        });

        Schema::create('pedido_venta_reservas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pedido_detalle_id')->constrained('pedido_venta_detalles')->cascadeOnDelete();
            $table->foreignId('almacen_id')->constrained('almacenes')->restrictOnDelete();
            $table->foreignId('lote_id')->constrained('lotes')->restrictOnDelete();
            $table->decimal('cantidad_unidades', 14, 3);    // pendiente de facturar, en unidad mínima
            $table->timestamps();

            $table->unique(['pedido_detalle_id', 'lote_id'], 'pedido_reserva_lote_unique');
            $table->index(['almacen_id', 'lote_id']);
        });

        $this->completarDatos();
    }

    public function down(): void
    {
        Schema::dropIfExists('pedido_venta_reservas');

        Schema::table('venta_detalles', function (Blueprint $table) {
            $table->dropConstrainedForeignId('venta_detalle_referencia_id');
            $table->dropConstrainedForeignId('pedido_detalle_id');
        });

        Schema::table('pedido_venta_detalles', function (Blueprint $table) {
            $table->dropConstrainedForeignId('origen_detalle_id');
            $table->dropColumn(['factor', 'cantidad_atendida', 'tipo_afectacion_igv', 'igv', 'total']);
        });

        // Estados nuevos sin equivalente vuelven al catálogo anterior
        DB::table('pedidos_venta')->where('tipo', 'COTIZACION')->whereIn('estado', ['ENVIADA', 'RECHAZADA'])->update(['estado' => 'BORRADOR']);
        DB::table('pedidos_venta')->where('tipo', 'COTIZACION')->where('estado', 'ACEPTADA')->update(['estado' => 'APROBADO']);
        DB::table('pedidos_venta')->where('tipo', 'COTIZACION')->where('estado', 'CONVERTIDA')->update(['estado' => 'FACTURADO']);
        DB::table('pedidos_venta')->where('tipo', 'COTIZACION')->where('estado', 'VENCIDA')->update(['estado' => 'VENCIDO']);
        DB::table('pedidos_venta')->where('tipo', 'COTIZACION')->where('estado', 'ANULADA')->update(['estado' => 'ANULADO']);
        DB::table('pedidos_venta')->where('tipo', 'PEDIDO')->where('estado', 'PARCIAL')->update(['estado' => 'APROBADO']);

        Schema::table('pedidos_venta', function (Blueprint $table) {
            $table->dropIndex(['tipo', 'estado', 'fecha']);
            $table->dropIndex(['cliente_id', 'tipo']);
            $table->dropConstrainedForeignId('moneda_id');
            $table->dropConstrainedForeignId('origen_id');
            $table->dropConstrainedForeignId('aprobado_por');
            $table->dropColumn(['tipo_cambio', 'condicion_pago', 'dias_credito', 'descuento', 'enviado_at', 'respondido_at', 'motivo_rechazo', 'motivo_anulacion', 'aprobado_at']);
        });

        DB::table('series')->where('tipo_documento', 'COTIZACION_VENTA')->whereNull('almacen_id')->whereIn('serie', ['CV01', 'CVG1'])->where('correlativo', 0)->delete();
    }

    private function completarDatos(): void
    {
        $base = DB::table('monedas')->where('es_base', true)->value('id')
            ?? DB::table('monedas')->where('activo', true)->orderBy('id')->value('id');
        if ($base) {
            DB::table('pedidos_venta')->whereNull('moneda_id')->update(['moneda_id' => $base]);
        }

        // Estados comerciales de la cotización
        foreach (['APROBADO' => 'ACEPTADA', 'FACTURADO' => 'CONVERTIDA', 'VENCIDO' => 'VENCIDA', 'ANULADO' => 'ANULADA'] as $antes => $ahora) {
            DB::table('pedidos_venta')->where('tipo', 'COTIZACION')->where('estado', $antes)->update(['estado' => $ahora]);
        }

        // Factor, total e IGV de las líneas existentes (precio con IGV; subtotal = base imponible)
        DB::table('pedido_venta_detalles')
            ->join('producto_presentaciones', 'producto_presentaciones.id', '=', 'pedido_venta_detalles.producto_presentacion_id')
            ->join('productos', 'productos.id', '=', 'pedido_venta_detalles.producto_id')
            ->select('pedido_venta_detalles.id', 'pedido_venta_detalles.cantidad', 'pedido_venta_detalles.precio_unitario', 'pedido_venta_detalles.descuento', 'pedido_venta_detalles.subtotal', 'producto_presentaciones.factor', 'productos.tipo_afectacion_igv')
            ->orderBy('pedido_venta_detalles.id')
            ->chunk(500, function ($filas) {
                foreach ($filas as $f) {
                    $total = round((float) $f->cantidad * (float) $f->precio_unitario - (float) $f->descuento, 2);
                    DB::table('pedido_venta_detalles')->where('id', $f->id)->update([
                        'factor' => $f->factor,
                        'tipo_afectacion_igv' => $f->tipo_afectacion_igv ?? '10',
                        'total' => $total,
                        'igv' => round($total - (float) $f->subtotal, 2),
                    ]);
                }
            });

        // Pedidos facturados: todo atendido
        DB::table('pedido_venta_detalles')
            ->whereIn('pedido_id', DB::table('pedidos_venta')->where('tipo', 'PEDIDO')->where('estado', 'FACTURADO')->select('id'))
            ->update(['cantidad_atendida' => DB::raw('cantidad')]);

        $this->repartirReservasExistentes();

        // Instalaciones con sucursales ya configuradas: serie global para numerar cotizaciones (en una base nueva la crea el seeder)
        if (DB::table('almacenes')->exists() && ! DB::table('series')->where('tipo_documento', 'COTIZACION_VENTA')->exists()) {
            DB::table('series')->insert([
                'almacen_id' => null,
                'tipo_documento' => 'COTIZACION_VENTA',
                'serie' => DB::table('series')->where('serie', 'CV01')->exists() ? 'CVG1' : 'CV01',
                'correlativo' => 0,
                'es_electronico' => false,
                'activo' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    /**
     * Los pedidos aprobados anteriores reservaron stock sin registrar qué lote. Se reparte la reserva ya existente
     * de cada almacén por FEFO entre sus líneas, sin superar lo reservado en cada lote.
     */
    private function repartirReservasExistentes(): void
    {
        $lineas = DB::table('pedido_venta_detalles')
            ->join('pedidos_venta', 'pedidos_venta.id', '=', 'pedido_venta_detalles.pedido_id')
            ->where('pedidos_venta.tipo', 'PEDIDO')
            ->where('pedidos_venta.estado', 'APROBADO')
            ->orderBy('pedidos_venta.fecha')->orderBy('pedido_venta_detalles.id')
            ->get(['pedido_venta_detalles.id', 'pedido_venta_detalles.producto_id', 'pedido_venta_detalles.cantidad', 'pedido_venta_detalles.factor', 'pedidos_venta.almacen_id']);

        $disponible = [];
        foreach ($lineas as $l) {
            $clave = $l->almacen_id.'-'.$l->producto_id;
            $disponible[$clave] ??= DB::table('stock_lotes')
                ->join('lotes', 'lotes.id', '=', 'stock_lotes.lote_id')
                ->where('stock_lotes.almacen_id', $l->almacen_id)
                ->where('stock_lotes.producto_id', $l->producto_id)
                ->where('stock_lotes.cantidad_reservada', '>', 0)
                ->orderBy('lotes.fecha_vencimiento')->orderBy('lotes.id')
                ->pluck('stock_lotes.cantidad_reservada', 'stock_lotes.lote_id')
                ->map(fn ($v) => (float) $v)
                ->all();

            $falta = (float) $l->cantidad * (float) $l->factor;
            foreach ($disponible[$clave] as $lote => $libre) {
                if ($falta <= 0.0005) {
                    break;
                }
                $toma = min($libre, $falta);
                if ($toma <= 0.0005) {
                    continue;
                }
                DB::table('pedido_venta_reservas')->insert([
                    'pedido_detalle_id' => $l->id,
                    'almacen_id' => $l->almacen_id,
                    'lote_id' => $lote,
                    'cantidad_unidades' => round($toma, 3),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                $disponible[$clave][$lote] = $libre - $toma;
                $falta -= $toma;
            }
        }
    }
};
