<?php

declare(strict_types=1);

namespace App\Models;

/**
 * Consultas de resumen para el panel, separadas por tema:
 *  - ventas: lo vendido en el periodo, comparado con el periodo anterior, por día, marca y ciudad;
 *  - cartera: cuánto dinero ya se cobró, cuánto está por cobrar (y hace cuánto) y cuánto se anuló;
 *  - inventario: existencias, alertas y el estado de cada marca;
 *  - trazabilidad: cuántos registros de actividad quedaron en el periodo y los más recientes.
 * Los pedidos cancelados no cuentan como venta.
 */
final class Reporte extends Model
{
    /** Periodos que se pueden consultar (días). */
    public const PERIODOS = [7, 30, 90];

    /** Estados de un pedido cuyo dinero ya entró (pago aprobado). */
    private const COBRADOS = "'pagado', 'enviado', 'entregado'";

    public function resumen(int $umbralStock, int $dias = 30): array
    {
        $conteos = $this->obtenerUno(
            "SELECT (SELECT COUNT(*) FROM productos WHERE activo = 1) AS productos,
                    (SELECT COUNT(*) FROM usuarios WHERE rol = 'cliente') AS clientes,
                    (SELECT COUNT(*) FROM mensajes_contacto WHERE leido = 0) AS mensajes_no_leidos,
                    (SELECT COUNT(*) FROM devoluciones WHERE estado IN ('solicitada', 'aprobada')) AS devoluciones_por_revisar"
        );

        $desde = date('Y-m-d', strtotime('-' . ($dias - 1) . ' days'));

        return [
            'periodo' => ['dias' => $dias, 'desde' => $desde, 'hasta' => date('Y-m-d')],
            'ventas' => $this->totalVentas(),
            'ventas_mes' => $this->totalVentas("AND creado_en >= DATE_FORMAT(CURDATE(), '%Y-%m-01')"),
            'ventas_periodo' => $this->totalVentas('AND creado_en >= :desde', ['desde' => $desde]),
            'ventas_periodo_anterior' => $this->totalVentas(
                'AND creado_en >= CURDATE() - INTERVAL :inicio DAY AND creado_en < CURDATE() - INTERVAL :fin DAY',
                ['inicio' => 2 * $dias - 1, 'fin' => $dias - 1]
            ),
            'pedidos_por_estado' => $this->pedidosPorEstado(),
            'ventas_por_dia' => $this->ventasPorDia($dias),
            'mas_vendidos' => $this->masVendidos($dias),
            'ventas_por_marca' => $this->ventasPorMarca($dias),
            'ventas_por_ciudad' => $this->ventasPorCiudad($dias),
            'ventas_detalle' => $this->ventasDetalle($desde),
            'cartera' => $this->cartera(),
            'inventario' => $this->inventario($umbralStock),
            'trazabilidad' => $this->resumenTrazabilidad($dias),
            'productos_activos' => (int) $conteos['productos'],
            'clientes' => (int) $conteos['clientes'],
            'mensajes_no_leidos' => (int) $conteos['mensajes_no_leidos'],
            'devoluciones_por_revisar' => (int) $conteos['devoluciones_por_revisar'],
        ];
    }

    // ------------------------------------------------------------------
    // Ventas
    // ------------------------------------------------------------------

    /** @return array{pedidos: int, total: float} Pedidos no cancelados que cumplen la condición extra. */
    private function totalVentas(string $condicion = '', array $parametros = []): array
    {
        $fila = $this->obtenerUno(
            "SELECT COUNT(*) AS pedidos, COALESCE(SUM(total), 0) AS total
               FROM pedidos WHERE estado <> 'cancelado' $condicion",
            $parametros
        );
        return ['pedidos' => (int) $fila['pedidos'], 'total' => (float) $fila['total']];
    }

    /** @return array<string, int> */
    private function pedidosPorEstado(): array
    {
        $porEstado = array_fill_keys(Pedido::ESTADOS, 0);
        foreach ($this->obtenerTodos('SELECT estado, COUNT(*) AS total FROM pedidos GROUP BY estado') as $fila) {
            $porEstado[$fila['estado']] = (int) $fila['total'];
        }
        return $porEstado;
    }

    /** Ventas por día; los días sin ventas se rellenan con 0 para que la gráfica sea continua. */
    private function ventasPorDia(int $dias): array
    {
        $porDia = [];
        for ($i = $dias - 1; $i >= 0; $i--) {
            $porDia[date('Y-m-d', strtotime("-$i days"))] = ['pedidos' => 0, 'total' => 0.0];
        }
        $filas = $this->obtenerTodos(
            "SELECT DATE(creado_en) AS dia, COUNT(*) AS pedidos, SUM(total) AS total
               FROM pedidos
              WHERE estado <> 'cancelado' AND creado_en >= CURDATE() - INTERVAL :dias DAY
              GROUP BY DATE(creado_en)",
            ['dias' => $dias - 1]
        );
        foreach ($filas as $fila) {
            if (isset($porDia[$fila['dia']])) {
                $porDia[$fila['dia']] = ['pedidos' => (int) $fila['pedidos'], 'total' => (float) $fila['total']];
            }
        }
        return array_map(
            static fn (string $dia, array $valor): array => ['dia' => $dia] + $valor,
            array_keys($porDia),
            $porDia
        );
    }

    private function masVendidos(int $dias): array
    {
        return array_map(static fn (array $fila): array => [
            'nombre' => $fila['nombre'],
            'slug' => $fila['slug'],
            'marca' => $fila['marca'],
            'unidades' => (int) $fila['unidades'],
            'ingresos' => (float) $fila['ingresos'],
        ], $this->obtenerTodos(
            "SELECT p.nombre, p.slug, m.nombre AS marca, SUM(d.cantidad) AS unidades, SUM(d.subtotal) AS ingresos
               FROM pedido_detalle d
               JOIN pedidos pe ON pe.id = d.pedido_id AND pe.estado <> 'cancelado'
               JOIN variantes v ON v.id = d.variante_id
               JOIN productos p ON p.id = v.producto_id
               JOIN marcas m ON m.id = p.marca_id
              WHERE pe.creado_en >= CURDATE() - INTERVAL :dias DAY
              GROUP BY p.id, p.nombre, p.slug, m.nombre
              ORDER BY unidades DESC, ingresos DESC
              LIMIT 5",
            ['dias' => $dias - 1]
        ));
    }

    private function ventasPorMarca(int $dias): array
    {
        return array_map(static fn (array $fila): array => [
            'marca' => $fila['marca'],
            'pedidos' => (int) $fila['pedidos'],
            'unidades' => (int) $fila['unidades'],
            'ingresos' => (float) $fila['ingresos'],
        ], $this->obtenerTodos(
            "SELECT m.nombre AS marca,
                    COALESCE(x.pedidos, 0) AS pedidos,
                    COALESCE(x.unidades, 0) AS unidades,
                    COALESCE(x.ingresos, 0) AS ingresos
               FROM marcas m
               LEFT JOIN (
                    SELECT p.marca_id, COUNT(DISTINCT pe.id) AS pedidos,
                           SUM(d.cantidad) AS unidades, SUM(d.subtotal) AS ingresos
                      FROM pedido_detalle d
                      JOIN pedidos pe ON pe.id = d.pedido_id
                      JOIN variantes v ON v.id = d.variante_id
                      JOIN productos p ON p.id = v.producto_id
                     WHERE pe.estado <> 'cancelado' AND pe.creado_en >= CURDATE() - INTERVAL :dias DAY
                     GROUP BY p.marca_id
               ) x ON x.marca_id = m.id
              ORDER BY ingresos DESC, m.nombre",
            ['dias' => $dias - 1]
        ));
    }

    /**
     * Cada par vendido en el periodo con su marca, producto, talla, color y ciudad, para que el
     * panel cruce los datos (ej. «qué modelos de Nike se vendieron en Cúcuta»).
     * El valor de cada línea ya descuenta su parte del cupón, así la suma coincide con el total de los pedidos.
     */
    private function ventasDetalle(string $desde): array
    {
        return array_map(fn (array $fila): array => [
            'pedido' => (int) $fila['pedido'],
            'dia' => $fila['dia'],
            'marca' => $fila['marca'],
            'producto' => $fila['producto'],
            'slug' => $fila['slug'],
            'talla' => self::formatearTalla($fila['talla']),
            'color' => $fila['color'],
            'ciudad' => $fila['ciudad'],
            'unidades' => (int) $fila['unidades'],
            'ingresos' => round((float) $fila['ingresos'], 2),
        ], $this->obtenerTodos(
            "SELECT pe.id AS pedido, DATE(pe.creado_en) AS dia, m.nombre AS marca, p.nombre AS producto, p.slug,
                    t.valor AS talla, c.nombre AS color, pe.ciudad, d.cantidad AS unidades,
                    d.subtotal * pe.total / NULLIF(pe.subtotal, 0) AS ingresos
               FROM pedido_detalle d
               JOIN pedidos pe ON pe.id = d.pedido_id
               JOIN variantes v ON v.id = d.variante_id
               JOIN productos p ON p.id = v.producto_id
               JOIN marcas m ON m.id = p.marca_id
               JOIN tallas t ON t.id = v.talla_id
               JOIN colores c ON c.id = v.color_id
              WHERE pe.estado <> 'cancelado' AND pe.creado_en >= :desde
              ORDER BY pe.creado_en",
            ['desde' => $desde]
        ));
    }

    private function ventasPorCiudad(int $dias): array
    {
        return array_map(static fn (array $fila): array => [
            'ciudad' => $fila['ciudad'],
            'pedidos' => (int) $fila['pedidos'],
            'total' => (float) $fila['total'],
        ], $this->obtenerTodos(
            "SELECT ciudad, COUNT(*) AS pedidos, SUM(total) AS total
               FROM pedidos
              WHERE estado <> 'cancelado' AND creado_en >= CURDATE() - INTERVAL :dias DAY
              GROUP BY ciudad
              ORDER BY total DESC
              LIMIT 6",
            ['dias' => $dias - 1]
        ));
    }

    // ------------------------------------------------------------------
    // Cartera: estado del dinero de los pedidos (foto de hoy, no depende del periodo)
    // ------------------------------------------------------------------

    private function cartera(): array
    {
        $grupos = $this->obtenerUno(
            "SELECT SUM(estado IN (" . self::COBRADOS . ")) AS cobrados,
                    COALESCE(SUM(CASE WHEN estado IN (" . self::COBRADOS . ") THEN total END), 0) AS valor_cobrado,
                    SUM(estado = 'pendiente') AS por_cobrar,
                    COALESCE(SUM(CASE WHEN estado = 'pendiente' THEN total END), 0) AS valor_por_cobrar,
                    SUM(estado = 'cancelado') AS cancelados,
                    COALESCE(SUM(CASE WHEN estado = 'cancelado' THEN total END), 0) AS valor_cancelado
               FROM pedidos"
        );

        $edades = $this->obtenerTodos(
            "SELECT CASE WHEN DATEDIFF(CURDATE(), creado_en) <= 2 THEN 'reciente'
                         WHEN DATEDIFF(CURDATE(), creado_en) <= 7 THEN 'semana'
                         ELSE 'vencida' END AS rango,
                    COUNT(*) AS pedidos, SUM(total) AS total
               FROM pedidos WHERE estado = 'pendiente'
              GROUP BY rango"
        );
        $antiguedad = array_fill_keys(['reciente', 'semana', 'vencida'], ['pedidos' => 0, 'total' => 0.0]);
        foreach ($edades as $fila) {
            $antiguedad[$fila['rango']] = ['pedidos' => (int) $fila['pedidos'], 'total' => (float) $fila['total']];
        }

        $pagos = array_map(static fn (array $fila): array => [
            'estado' => $fila['estado'],
            'intentos' => (int) $fila['intentos'],
            'monto' => (int) $fila['centavos'] / 100,
        ], $this->obtenerTodos(
            "SELECT estado, COUNT(*) AS intentos, SUM(monto_centavos) AS centavos
               FROM pagos GROUP BY estado ORDER BY FIELD(estado, 'aprobado', 'pendiente', 'rechazado', 'error', 'anulado')"
        ));

        $devoluciones = $this->obtenerUno(
            "SELECT SUM(dv.estado IN ('solicitada', 'aprobada')) AS en_proceso,
                    COALESCE(SUM(CASE WHEN dv.estado = 'recibida' THEN dv.cantidad END), 0) AS unidades_recibidas,
                    COALESCE(SUM(CASE WHEN dv.estado = 'recibida' THEN dv.cantidad * d.precio_unitario END), 0) AS valor_recibido
               FROM devoluciones dv
               JOIN pedido_detalle d ON d.id = dv.detalle_id"
        );

        $pendientes = array_map(static fn (array $fila): array => [
            'id' => (int) $fila['id'],
            'cliente' => $fila['cliente'],
            'ciudad' => $fila['ciudad'],
            'total' => (float) $fila['total'],
            'creado_en' => $fila['creado_en'],
            'dias' => (int) $fila['dias'],
        ], $this->obtenerTodos(
            "SELECT pe.id, pe.nombre_contacto AS cliente, pe.ciudad, pe.total, pe.creado_en,
                    DATEDIFF(CURDATE(), pe.creado_en) AS dias
               FROM pedidos pe WHERE pe.estado = 'pendiente'
              ORDER BY pe.creado_en ASC
              LIMIT 5"
        ));

        $cobrado = (float) $grupos['valor_cobrado'];
        $porCobrar = (float) $grupos['valor_por_cobrar'];

        return [
            'cobrado' => ['pedidos' => (int) $grupos['cobrados'], 'total' => $cobrado],
            'por_cobrar' => ['pedidos' => (int) $grupos['por_cobrar'], 'total' => $porCobrar],
            'cancelado' => ['pedidos' => (int) $grupos['cancelados'], 'total' => (float) $grupos['valor_cancelado']],
            'porcentaje_cobrado' => $cobrado + $porCobrar > 0 ? round($cobrado * 100 / ($cobrado + $porCobrar), 1) : 0.0,
            'antiguedad' => $antiguedad,
            'pagos' => $pagos,
            'devoluciones' => [
                'en_proceso' => (int) $devoluciones['en_proceso'],
                'unidades_recibidas' => (int) $devoluciones['unidades_recibidas'],
                'valor_recibido' => (float) $devoluciones['valor_recibido'],
            ],
            'pendientes' => $pendientes,
        ];
    }

    // ------------------------------------------------------------------
    // Inventario
    // ------------------------------------------------------------------

    private function inventario(int $umbralStock): array
    {
        $porMarca = array_map(static fn (array $fila): array => [
            'marca' => $fila['marca'],
            'productos' => (int) $fila['productos'],
            'variantes' => (int) $fila['variantes'],
            'unidades' => (int) $fila['unidades'],
            'bajo_stock' => (int) $fila['bajo_stock'],
            'agotadas' => (int) $fila['agotadas'],
            'valor' => (float) $fila['valor'],
        ], $this->obtenerTodos(
            'SELECT m.nombre AS marca,
                    COUNT(DISTINCT p.id) AS productos,
                    COUNT(v.id) AS variantes,
                    COALESCE(SUM(v.stock), 0) AS unidades,
                    COALESCE(SUM(v.stock <= :umbral AND v.stock > 0), 0) AS bajo_stock,
                    COALESCE(SUM(v.stock = 0), 0) AS agotadas,
                    COALESCE(SUM(v.stock * p.precio), 0) AS valor
               FROM marcas m
               JOIN productos p ON p.marca_id = m.id AND p.activo = 1
               JOIN variantes v ON v.producto_id = p.id AND v.activo = 1
              GROUP BY m.id, m.nombre
              ORDER BY m.nombre',
            ['umbral' => $umbralStock]
        ));

        $suma = static fn (string $campo): int|float => array_sum(array_column($porMarca, $campo));

        return [
            'bajo_stock' => (int) $suma('bajo_stock'),
            'agotadas' => (int) $suma('agotadas'),
            'unidades' => (int) $suma('unidades'),
            'variantes' => (int) $suma('variantes'),
            'valor' => (float) $suma('valor'),
            'umbral' => $umbralStock,
            'por_marca' => $porMarca,
            'por_producto' => $this->inventarioPorProducto($umbralStock),
        ];
    }

    /** Existencias de cada producto activo (para la gráfica que se filtra por marca). */
    private function inventarioPorProducto(int $umbralStock): array
    {
        return array_map(static fn (array $fila): array => [
            'marca' => $fila['marca'],
            'producto' => $fila['producto'],
            'slug' => $fila['slug'],
            'unidades' => (int) $fila['unidades'],
            'variantes' => (int) $fila['variantes'],
            'bajo_stock' => (int) $fila['bajo_stock'],
            'agotadas' => (int) $fila['agotadas'],
        ], $this->obtenerTodos(
            'SELECT m.nombre AS marca, p.nombre AS producto, p.slug,
                    COALESCE(SUM(v.stock), 0) AS unidades,
                    COUNT(v.id) AS variantes,
                    COALESCE(SUM(v.stock <= :umbral AND v.stock > 0), 0) AS bajo_stock,
                    COALESCE(SUM(v.stock = 0), 0) AS agotadas
               FROM productos p
               JOIN marcas m ON m.id = p.marca_id
               JOIN variantes v ON v.producto_id = p.id AND v.activo = 1
              WHERE p.activo = 1
              GROUP BY p.id, m.nombre, p.nombre, p.slug
              ORDER BY unidades DESC',
            ['umbral' => $umbralStock]
        ));
    }

    // ------------------------------------------------------------------
    // Trazabilidad
    // ------------------------------------------------------------------

    private function resumenTrazabilidad(int $dias): array
    {
        $movimientos = array_fill_keys(['entrada', 'venta', 'ajuste', 'devolucion'], ['registros' => 0, 'unidades' => 0]);
        $filas = $this->obtenerTodos(
            'SELECT tipo, COUNT(*) AS registros, SUM(ABS(cantidad)) AS unidades
               FROM movimientos_inventario
              WHERE creado_en >= CURDATE() - INTERVAL :dias DAY
              GROUP BY tipo',
            ['dias' => $dias - 1]
        );
        foreach ($filas as $fila) {
            $movimientos[$fila['tipo']] = ['registros' => (int) $fila['registros'], 'unidades' => (int) $fila['unidades']];
        }

        $trazabilidad = new Trazabilidad();
        $desde = date('Y-m-d', strtotime('-' . ($dias - 1) . ' days'));
        return [
            'movimientos' => $movimientos,
            'por_categoria' => $trazabilidad->contarPorCategoria($desde),
            'por_dia' => $trazabilidad->contarPorDia($desde, $dias),
            'por_usuario' => $trazabilidad->contarPorUsuario($desde),
            'recientes' => $trazabilidad->listar([], 1, 6)['items'],
        ];
    }
}
