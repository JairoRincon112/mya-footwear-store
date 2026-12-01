// Colores y agrupaciones de las gráficas de Reportes.
//
// Colores de identidad (marcas y áreas de trazabilidad): orden fijo, nunca rotado.
// Paleta validada para daltonismo (diferencia ΔE ≥ 9 entre vecinos); como dos de estos
// colores tienen poco contraste sobre blanco, las gráficas siempre muestran su valor en texto.
export const COLORES_CATEGORIA = ['#2a78d6', '#eb6834', '#1baf7a', '#eda100']

/** Color de cada marca: el mismo en todas las gráficas, aunque se filtre. */
export const COLORES_MARCA = { Adidas: COLORES_CATEGORIA[0], Nike: COLORES_CATEGORIA[1], Puma: COLORES_CATEGORIA[2] }
export const colorMarca = (marca) => COLORES_MARCA[marca] ?? '#8a8f98'

/** Color de una sola serie sin identidad (ej. pares por talla). */
export const COLOR_SERIE = '#3f5b7d'

/** Colores de estado (bien / atención / grave / neutro), solo para estados, nunca para series. */
export const COLORES_ESTADO = { bien: '#1e8e3e', atencion: '#e0a100', grave: '#c62828', neutro: '#9e9e9e' }

/**
 * Agrupa filas de venta por un campo y suma pares, dinero y pedidos distintos.
 * Devuelve [{ clave, unidades, ingresos, pedidos, filas }] ordenado por la medida indicada.
 */
export function agrupar(filas, campo, medida = 'ingresos') {
  const grupos = new Map()
  for (const fila of filas) {
    const clave = fila[campo]
    if (!grupos.has(clave)) grupos.set(clave, { clave, unidades: 0, ingresos: 0, pedidos: new Set(), filas: [] })
    const grupo = grupos.get(clave)
    grupo.unidades += fila.unidades
    grupo.ingresos += fila.ingresos
    grupo.pedidos.add(fila.pedido)
    grupo.filas.push(fila)
  }
  return [...grupos.values()]
    .map((g) => ({ ...g, pedidos: g.pedidos.size }))
    .sort((a, b) => b[medida] - a[medida])
}

/** Totales de un conjunto de filas de venta. */
export function totales(filas) {
  const pedidos = new Set(filas.map((f) => f.pedido)).size
  const ingresos = filas.reduce((suma, f) => suma + f.ingresos, 0)
  return {
    pedidos,
    ingresos,
    unidades: filas.reduce((suma, f) => suma + f.unidades, 0),
    ticket: pedidos ? ingresos / pedidos : 0,
  }
}

/** Filas que cumplen todos los filtros activos, menos el del campo indicado (filtro cruzado). */
export function filtrar(filas, filtros, excepto = null) {
  const activos = Object.entries(filtros).filter(([campo, valor]) => campo !== excepto && valor !== '')
  return filas.filter((fila) => activos.every(([campo, valor]) => String(fila[campo]) === String(valor)))
}

/** Máximo "redondo" para un eje: 1, 2 o 5 × 10^n por encima del valor. */
export function maximoRedondo(valor) {
  if (valor <= 0) return 1
  const potencia = 10 ** Math.floor(Math.log10(valor))
  return [1, 2, 5, 10].find((m) => m * potencia >= valor) * potencia
}

const compacto = new Intl.NumberFormat('es-CO', { notation: 'compact', maximumFractionDigits: 1 })
export const formatoCompacto = (valor) => compacto.format(valor)
