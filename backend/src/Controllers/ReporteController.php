<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Models\Reporte;
use App\Models\Trazabilidad;

/**
 * Reportes del panel: resumen por secciones (ventas, cartera, inventario y trazabilidad)
 * y la bitácora de trazabilidad con filtros.
 */
final class ReporteController extends Controller
{
    /** GET /api/reportes/resumen?dias=30 (7, 30 o 90) */
    public function resumen(Request $request): void
    {
        $dias = (int) ($request->query('dias') ?? 30);
        if (!in_array($dias, Reporte::PERIODOS, true)) {
            $dias = 30;
        }
        Response::ok((new Reporte())->resumen(InventarioController::UMBRAL_BAJO_STOCK, $dias));
    }

    /** GET /api/reportes/trazabilidad?categoria=&q=&desde=&hasta=&pagina= */
    public function trazabilidad(Request $request): void
    {
        $pagina = max(1, (int) ($request->query('pagina') ?? 1));
        $porPagina = min(50, max(1, (int) ($request->query('por_pagina') ?? 20)));
        $fecha = static function (?string $valor): ?string {
            return $valor !== null && preg_match('/^\d{4}-\d{2}-\d{2}$/', $valor) === 1 ? $valor : null;
        };

        $resultado = (new Trazabilidad())->listar([
            'categoria' => $request->query('categoria'),
            'q' => trim((string) $request->query('q')) ?: null,
            'desde' => $fecha($request->query('desde')),
            'hasta' => $fecha($request->query('hasta')),
        ], $pagina, $porPagina);

        Response::ok($resultado + [
            'pagina' => $pagina,
            'por_pagina' => $porPagina,
            'paginas' => (int) ceil($resultado['total'] / $porPagina),
        ]);
    }
}
