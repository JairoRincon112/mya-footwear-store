// Gráficas de Reportes: agrupar ventas, filtros cruzados y colores fijos por marca.
import { describe, expect, it } from 'vitest'
import { agrupar, colorMarca, filtrar, maximoRedondo, totales } from '@/utils/graficas'

const VENTAS = [
  { pedido: 1, marca: 'Nike', producto: 'Air Max', talla: '40', unidades: 2, ingresos: 600000 },
  { pedido: 1, marca: 'Adidas', producto: 'Samba', talla: '41', unidades: 1, ingresos: 400000 },
  { pedido: 2, marca: 'Nike', producto: 'Dunk', talla: '40', unidades: 1, ingresos: 500000 },
]

describe('utils/graficas', () => {
  it('agrupa por marca sumando pares, dinero y pedidos distintos', () => {
    const [nike, adidas] = agrupar(VENTAS, 'marca')
    expect(nike).toMatchObject({ clave: 'Nike', unidades: 3, ingresos: 1100000, pedidos: 2 })
    expect(adidas).toMatchObject({ clave: 'Adidas', unidades: 1, pedidos: 1 })
  })

  it('filtra por varios campos y puede ignorar uno (filtro cruzado)', () => {
    const filtros = { marca: 'Nike', talla: '40', producto: '' }
    expect(filtrar(VENTAS, filtros)).toHaveLength(2)
    // La gráfica de marcas ignora su propio filtro: sigue mostrando todas las marcas de la talla 40
    expect(filtrar(VENTAS, filtros, 'marca').map((f) => f.marca)).toEqual(['Nike', 'Nike'])
  })

  it('calcula los totales del tablero', () => {
    expect(totales(VENTAS)).toEqual({ pedidos: 2, ingresos: 1500000, unidades: 4, ticket: 750000 })
    expect(totales([]).ticket).toBe(0)
  })

  it('cada marca conserva su color aunque cambie el orden', () => {
    expect(colorMarca('Nike')).toBe(colorMarca('Nike'))
    expect(colorMarca('Nike')).not.toBe(colorMarca('Adidas'))
    expect(colorMarca('Otra')).toBe('#8a8f98')
  })

  it('redondea el máximo del eje', () => {
    expect(maximoRedondo(37)).toBe(50)
    expect(maximoRedondo(160)).toBe(200)
    expect(maximoRedondo(0)).toBe(1)
  })
})
