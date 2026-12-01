<?php

declare(strict_types=1);

namespace App\Models;

/**
 * Bitácora de trazabilidad: reúne en una sola línea de tiempo lo que ya registran
 * las tablas del sistema, para saber QUÉ pasó, CUÁNDO, QUIÉN lo hizo y con qué pedido:
 *
 *  - pedido:     creación del pedido (cliente) y su último cambio de estado (personal o pago en línea);
 *  - pago:       cada intento de pago con Wompi y su resultado;
 *  - inventario: cada entrada, venta, ajuste o devolución de unidades (movimientos_inventario);
 *  - devolucion: la solicitud del cliente y la respuesta del personal.
 *
 * No se guarda nada nuevo: es una consulta de lectura sobre los registros existentes.
 */
final class Trazabilidad extends Model
{
    public const CATEGORIAS = ['pedido', 'pago', 'inventario', 'devolucion'];

    /**
     * @param array{categoria?: ?string, q?: ?string, desde?: ?string, hasta?: ?string} $filtros
     * @return array{items: list<array<string, mixed>>, total: int}
     */
    public function listar(array $filtros, int $pagina, int $porPagina): array
    {
        [$where, $parametros] = $this->condiciones($filtros);

        $total = (int) $this->obtenerUno(
            "SELECT COUNT(*) AS total FROM ({$this->eventos()}) t $where",
            $parametros
        )['total'];
        $filas = $this->obtenerTodos(
            "SELECT * FROM ({$this->eventos()}) t $where
              ORDER BY t.fecha DESC, t.paso DESC, t.orden DESC
              LIMIT :limite OFFSET :desplazamiento",
            $parametros + ['limite' => $porPagina, 'desplazamiento' => ($pagina - 1) * $porPagina]
        );

        return ['items' => array_map($this->formatear(...), $filas), 'total' => $total];
    }

    /** @return array<string, int> Registros de cada categoría desde la fecha dada. */
    public function contarPorCategoria(string $desde): array
    {
        $conteo = array_fill_keys(self::CATEGORIAS, 0);
        $filas = $this->obtenerTodos(
            "SELECT t.categoria, COUNT(*) AS total FROM ({$this->eventos()}) t
              WHERE t.fecha >= :desde GROUP BY t.categoria",
            ['desde' => $desde]
        );
        foreach ($filas as $fila) {
            $conteo[$fila['categoria']] = (int) $fila['total'];
        }
        return $conteo;
    }

    /**
     * Registros por día y categoría (los días sin actividad van en 0, para una gráfica continua).
     *
     * @return list<array<string, int|string>>
     */
    public function contarPorDia(string $desde, int $dias): array
    {
        $porDia = [];
        for ($i = $dias - 1; $i >= 0; $i--) {
            $porDia[date('Y-m-d', strtotime("-$i days"))] = array_fill_keys(self::CATEGORIAS, 0);
        }
        $filas = $this->obtenerTodos(
            "SELECT DATE(t.fecha) AS dia, t.categoria, COUNT(*) AS total FROM ({$this->eventos()}) t
              WHERE t.fecha >= :desde GROUP BY DATE(t.fecha), t.categoria",
            ['desde' => $desde]
        );
        foreach ($filas as $fila) {
            if (isset($porDia[$fila['dia']])) {
                $porDia[$fila['dia']][$fila['categoria']] = (int) $fila['total'];
            }
        }
        return array_map(
            static fn (string $dia, array $conteo): array => ['dia' => $dia] + $conteo,
            array_keys($porDia),
            $porDia
        );
    }

    /** @return list<array{usuario: string, rol: ?string, total: int}> Quién registró más actividad. */
    public function contarPorUsuario(string $desde): array
    {
        return array_map(static fn (array $fila): array => [
            'usuario' => $fila['usuario'],
            'rol' => $fila['rol'],
            'total' => (int) $fila['total'],
        ], $this->obtenerTodos(
            "SELECT t.usuario, MAX(t.rol) AS rol, COUNT(*) AS total FROM ({$this->eventos()}) t
              WHERE t.fecha >= :desde AND t.usuario IS NOT NULL
              GROUP BY t.usuario ORDER BY total DESC LIMIT 8",
            ['desde' => $desde]
        ));
    }

    /** @return array{0: string, 1: array<string, mixed>} */
    private function condiciones(array $filtros): array
    {
        $condiciones = [];
        $parametros = [];
        if (in_array($filtros['categoria'] ?? null, self::CATEGORIAS, true)) {
            $condiciones[] = 't.categoria = :categoria';
            $parametros['categoria'] = $filtros['categoria'];
        }
        if (!empty($filtros['desde'])) {
            $condiciones[] = 't.fecha >= :desde';
            $parametros['desde'] = $filtros['desde'];
        }
        if (!empty($filtros['hasta'])) {
            $condiciones[] = 't.fecha < :hasta + INTERVAL 1 DAY';
            $parametros['hasta'] = $filtros['hasta'];
        }
        if (!empty($filtros['q'])) {
            [$condiciones[], $busqueda] = $this->busqueda($filtros['q']);
            $parametros += $busqueda;
        }

        return [$condiciones === [] ? '' : 'WHERE ' . implode(' AND ', $condiciones), $parametros];
    }

    /**
     * Un número (con o sin #) busca por pedido; cualquier otro texto busca en la descripción,
     * el usuario y el detalle.
     *
     * @return array{0: string, 1: array<string, mixed>}
     */
    private function busqueda(string $texto): array
    {
        $numero = ltrim($texto, '#');
        if (ctype_digit($numero)) {
            return ['t.pedido_id = :pedido', ['pedido' => (int) $numero]];
        }
        $patron = '%' . addcslashes($texto, '%_\\') . '%';
        return [
            '(t.descripcion LIKE :texto OR t.usuario LIKE :texto_usuario OR t.detalle LIKE :texto_detalle)',
            ['texto' => $patron, 'texto_usuario' => $patron, 'texto_detalle' => $patron],
        ];
    }

    /**
     * Une los registros de cada tabla con las mismas columnas:
     * fecha, paso y orden (desempate: qué pasó primero en el mismo segundo), categoria,
     * accion, descripcion, detalle, cantidad, stock, monto, usuario, rol y pedido_id.
     */
    private function eventos(): string
    {
        return "
            SELECT pe.creado_en AS fecha, 0 AS paso, pe.id AS orden, 'pedido' AS categoria, 'creado' AS accion,
                   CONCAT('Pedido #', pe.id, ' · ', pe.ciudad) AS descripcion,
                   pe.cupon_codigo AS detalle, NULL AS cantidad, NULL AS stock, pe.total AS monto,
                   cl.nombre AS usuario, 'cliente' AS rol, pe.id AS pedido_id
              FROM pedidos pe JOIN usuarios cl ON cl.id = pe.cliente_id
            UNION ALL
            SELECT pe.actualizado_en, 2, pe.id, 'pedido', pe.estado,
                   CONCAT('Pedido #', pe.id, ' · ', pe.ciudad),
                   NULL, NULL, NULL, pe.total,
                   ve.nombre, ve.rol, pe.id
              FROM pedidos pe LEFT JOIN usuarios ve ON ve.id = pe.vendedor_id
             WHERE pe.actualizado_en IS NOT NULL
            UNION ALL
            SELECT COALESCE(pg.actualizado_en, pg.creado_en), 1, pg.id, 'pago', pg.estado,
                   CONCAT('Pago del pedido #', pg.pedido_id, ' · ref. ', pg.referencia),
                   pg.metodo, NULL, NULL, pg.monto_centavos / 100,
                   NULL, 'pasarela', pg.pedido_id
              FROM pagos pg
            UNION ALL
            SELECT m.creado_en, IF(m.tipo = 'venta', 1, 3), m.id, 'inventario', m.tipo,
                   CONCAT(p.nombre, ' · ', c.nombre, ' · talla ',
                          TRIM(TRAILING '.' FROM TRIM(TRAILING '0' FROM t.valor))),
                   m.motivo, m.cantidad, m.stock_resultante, NULL,
                   u.nombre, u.rol, m.pedido_id
              FROM movimientos_inventario m
              JOIN variantes v ON v.id = m.variante_id
              JOIN productos p ON p.id = v.producto_id
              JOIN colores c ON c.id = v.color_id
              JOIN tallas t ON t.id = v.talla_id
              LEFT JOIN usuarios u ON u.id = m.usuario_id
            UNION ALL
            SELECT dv.creado_en, 0, dv.id, 'devolucion', 'solicitada',
                   CONCAT('Devolución #', dv.id, ' del pedido #', dv.pedido_id, ' · ', d.descripcion),
                   dv.descripcion, dv.cantidad, NULL, NULL,
                   cl.nombre, 'cliente', dv.pedido_id
              FROM devoluciones dv
              JOIN pedido_detalle d ON d.id = dv.detalle_id
              JOIN usuarios cl ON cl.id = dv.cliente_id
            UNION ALL
            SELECT COALESCE(dv.actualizado_en, dv.creado_en), 2, dv.id, 'devolucion', dv.estado,
                   CONCAT('Devolución #', dv.id, ' del pedido #', dv.pedido_id, ' · ', d.descripcion),
                   dv.respuesta, dv.cantidad, NULL, NULL,
                   ge.nombre, ge.rol, dv.pedido_id
              FROM devoluciones dv
              JOIN pedido_detalle d ON d.id = dv.detalle_id
              JOIN usuarios ge ON ge.id = dv.gestionado_por
             WHERE dv.estado <> 'solicitada'";
    }

    /** @param array<string, mixed> $fila */
    private function formatear(array $fila): array
    {
        return [
            'fecha' => $fila['fecha'],
            'categoria' => $fila['categoria'],
            'accion' => $fila['accion'],
            'descripcion' => $fila['descripcion'],
            'detalle' => $fila['detalle'],
            'cantidad' => $fila['cantidad'] === null ? null : (int) $fila['cantidad'],
            'stock' => $fila['stock'] === null ? null : (int) $fila['stock'],
            'monto' => $fila['monto'] === null ? null : (float) $fila['monto'],
            'usuario' => $fila['usuario'],
            'rol' => $fila['rol'],
            'pedido_id' => $fila['pedido_id'] === null ? null : (int) $fila['pedido_id'],
        ];
    }
}
