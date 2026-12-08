<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Ajusta la longitud máxima de columnas según el modelo de datos final:
 *   sucursales.nombre   VARCHAR(30)
 *   categorias.nombre   VARCHAR(20)
 *   productos.nombre    VARCHAR(30)
 *   metodos_pago.nombre VARCHAR(15)
 *   cajas.estado        VARCHAR(10)
 *   ventas.estado       VARCHAR(10)
 *
 * Solo aplica en PostgreSQL: SQLite no hace cumplir la longitud de VARCHAR y
 * reconstruir la tabla cajas perdería su CHECK y su índice parcial.
 * ALTER COLUMN ... TYPE conserva restricciones, índices y datos.
 */
return new class extends Migration
{
    /** [tabla, columna, nuevo máximo, máximo anterior] */
    private const COLUMNAS = [
        ['sucursales', 'nombre', 30, 50],
        ['categorias', 'nombre', 20, 30],
        ['productos', 'nombre', 30, 50],
        ['metodos_pago', 'nombre', 15, 30],
        ['cajas', 'estado', 10, 15],
        ['ventas', 'estado', 10, 15],
    ];

    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        $excedidos = [];
        foreach (self::COLUMNAS as [$tabla, $columna, $max]) {
            $cantidad = DB::table($tabla)->whereRaw("char_length({$columna}) > ?", [$max])->count();
            if ($cantidad > 0) {
                $excedidos[] = "{$tabla}.{$columna}: {$cantidad} fila(s) con más de {$max} caracteres";
            }
        }

        if ($excedidos !== []) {
            throw new RuntimeException(
                "No se pueden reducir las longitudes; corrija primero estos datos:\n- ".implode("\n- ", $excedidos)
            );
        }

        foreach (self::COLUMNAS as [$tabla, $columna, $max]) {
            DB::statement("ALTER TABLE {$tabla} ALTER COLUMN {$columna} TYPE VARCHAR({$max})");
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        foreach (self::COLUMNAS as [$tabla, $columna, , $anterior]) {
            DB::statement("ALTER TABLE {$tabla} ALTER COLUMN {$columna} TYPE VARCHAR({$anterior})");
        }
    }
};
