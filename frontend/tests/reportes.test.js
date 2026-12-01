// Reportes del panel: cálculos de variación y porcentaje, y textos de la trazabilidad.
import { describe, expect, it } from 'vitest'
import { porcentaje, quienLoHizo, textoAccion, textoVariacion, variacion } from '@/utils/reportes'

describe('utils/reportes', () => {
  it('calcula la variación frente al periodo anterior', () => {
    expect(variacion(150, 100)).toBe(50)
    expect(variacion(50, 100)).toBe(-50)
    expect(variacion(100, 0)).toBeNull() // sin periodo anterior no hay con qué comparar
  })

  it('explica la variación en una frase', () => {
    expect(textoVariacion(12.5)).toBe('Las ventas subieron 12,5 % frente al periodo anterior.')
    expect(textoVariacion(-8)).toBe('Las ventas bajaron 8 % frente al periodo anterior.')
    expect(textoVariacion(null)).toContain('No hay ventas del periodo anterior')
  })

  it('calcula porcentajes sin dividir entre cero', () => {
    expect(porcentaje(1, 3)).toBe(33.3)
    expect(porcentaje(5, 0)).toBe(0)
  })

  it('describe qué pasó en cada registro de trazabilidad', () => {
    expect(textoAccion({ categoria: 'inventario', accion: 'venta' })).toBe('Salida por venta')
    expect(textoAccion({ categoria: 'pedido', accion: 'enviado' })).toBe('Despachó el pedido (en tránsito)')
    expect(textoAccion({ categoria: 'devolucion', accion: 'rechazada' })).toBe('Rechazó la devolución')
  })

  it('dice quién hizo cada cambio, aunque no haya una persona', () => {
    expect(quienLoHizo({ usuario: 'Ana', rol: 'vendedor', categoria: 'pedido' })).toEqual({ nombre: 'Ana', rol: 'Vendedor' })
    expect(quienLoHizo({ usuario: null, categoria: 'pago', accion: 'aprobado' }).nombre).toBe('Pasarela Wompi')
    expect(quienLoHizo({ usuario: null, categoria: 'pedido', accion: 'pagado' }).nombre).toBe('Pago en línea')
  })
})
