<?php

declare(strict_types=1);

namespace Tests\Integracion;

/**
 * Reportes del panel: resumen por secciones (ventas, cartera, inventario, trazabilidad)
 * y bitácora de trazabilidad con filtros. Solo el personal puede verlos.
 */
final class ReportesTest extends ApiTestCase
{
    public function testUnClienteNoPuedeVerLosReportes(): void
    {
        $respuesta = self::peticion('GET', '/api/reportes/trazabilidad', self::tokenDe('cliente'));

        self::assertSame(403, $respuesta['estado']);
    }

    public function testElResumenTraeLasCuatroSeccionesYUsaElPeriodoPedido(): void
    {
        $respuesta = self::peticion('GET', '/api/reportes/resumen?dias=7', self::tokenDe('admin'));
        $datos = $respuesta['cuerpo']['data'];

        self::assertSame(200, $respuesta['estado']);
        self::assertSame(7, $datos['periodo']['dias']);
        self::assertCount(7, $datos['ventas_por_dia']);
        self::assertArrayHasKey('cartera', $datos);
        self::assertArrayHasKey('por_marca', $datos['inventario']);
        self::assertArrayHasKey('por_categoria', $datos['trazabilidad']);

        // Lo cobrado + lo por cobrar + lo anulado suma todos los pedidos.
        $cartera = $datos['cartera'];
        $pedidos = array_sum($datos['pedidos_por_estado']);
        self::assertSame($pedidos, $cartera['cobrado']['pedidos'] + $cartera['por_cobrar']['pedidos'] + $cartera['cancelado']['pedidos']);
    }

    public function testElDetalleDeVentasSumaLoMismoQueLasVentasDelPeriodo(): void
    {
        $datos = self::peticion('GET', '/api/reportes/resumen?dias=90', self::tokenDe('admin'))['cuerpo']['data'];

        $suma = array_sum(array_column($datos['ventas_detalle'], 'ingresos'));
        $pedidos = count(array_unique(array_column($datos['ventas_detalle'], 'pedido')));

        self::assertEqualsWithDelta($datos['ventas_periodo']['total'], $suma, 1.0);
        self::assertSame($datos['ventas_periodo']['pedidos'], $pedidos);
        self::assertCount(count($datos['ventas_por_dia']), $datos['trazabilidad']['por_dia']);
    }

    public function testUnPeriodoNoPermitidoUsaTreintaDias(): void
    {
        $respuesta = self::peticion('GET', '/api/reportes/resumen?dias=999', self::tokenDe('vendedor'));

        self::assertSame(30, $respuesta['cuerpo']['data']['periodo']['dias']);
    }

    public function testLaTrazabilidadFiltraPorAreaYPorPedido(): void
    {
        $token = self::tokenDe('admin');

        $inventario = self::peticion('GET', '/api/reportes/trazabilidad?categoria=inventario&por_pagina=5', $token)['cuerpo']['data'];
        self::assertNotEmpty($inventario['items']);
        foreach ($inventario['items'] as $evento) {
            self::assertSame('inventario', $evento['categoria']);
        }

        $pedido = $inventario['items'][0]['pedido_id'] ?? null;
        if ($pedido !== null) {
            $historia = self::peticion('GET', "/api/reportes/trazabilidad?q=%23$pedido", $token)['cuerpo']['data'];
            self::assertNotEmpty($historia['items']);
            foreach ($historia['items'] as $evento) {
                self::assertSame($pedido, $evento['pedido_id']);
            }
        }
    }
}
