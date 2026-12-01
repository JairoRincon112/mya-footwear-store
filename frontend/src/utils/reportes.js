// Cálculos y textos de los reportes del panel, escritos para que los entienda
// cualquier persona del equipo (no hace falta saber de software).
import { COLORES_CATEGORIA } from '@/utils/graficas'

/** Variación porcentual entre dos valores; null si no hay con qué comparar. */
export function variacion(actual, anterior) {
  if (!anterior) return null
  return Math.round(((actual - anterior) / anterior) * 1000) / 10
}

/** Qué parte del total es un valor, en porcentaje con un decimal (0 si el total es 0). */
export function porcentaje(parte, total) {
  if (!total) return 0
  return Math.round((parte / total) * 1000) / 10
}

/** Frase que compara con el periodo anterior: "Las ventas subieron 12,5 % frente al periodo anterior." */
export function textoVariacion(valor) {
  if (valor === null) return 'No hay ventas del periodo anterior para comparar.'
  if (valor === 0) return 'Las ventas quedaron igual que en el periodo anterior.'
  const numero = Math.abs(valor).toLocaleString('es-CO')
  return `Las ventas ${valor > 0 ? 'subieron' : 'bajaron'} ${numero} % frente al periodo anterior.`
}

/** Las secciones de los reportes, con su explicación en lenguaje sencillo. */
export const SECCIONES_REPORTE = {
  ventas: {
    texto: 'Ventas',
    icono: 'fa-chart-line',
    ayuda: 'Cuánto vendió la tienda en el periodo elegido, qué días, qué marcas, en qué ciudades y cuáles fueron los productos más vendidos. No incluye pedidos cancelados.',
  },
  cartera: {
    texto: 'Cartera',
    icono: 'fa-wallet',
    ayuda: 'El estado del dinero de los pedidos: lo que ya se cobró (pago aprobado), lo que está por cobrar (pedidos creados que aún no se pagan) y lo que se anuló (pedidos cancelados). Es una foto de hoy, no depende del periodo.',
  },
  inventario: {
    texto: 'Inventario',
    icono: 'fa-boxes-stacked',
    ayuda: 'Cuántos pares hay disponibles de cada marca, cuánto valen a precio de venta y cuántas tallas o colores están por agotarse o ya se agotaron.',
  },
  trazabilidad: {
    texto: 'Trazabilidad',
    icono: 'fa-route',
    ayuda: 'El historial de todo lo que pasa en la tienda: quién hizo cada cosa, cuándo y con qué pedido. Sirve para responder preguntas como «¿quién cambió este pedido?» o «¿por qué bajó el stock de esta talla?».',
  },
}

/** Rangos de antigüedad de lo que está por cobrar (claves que envía la API). */
export const ANTIGUEDAD_CARTERA = {
  reciente: { texto: 'De 0 a 2 días', ayuda: 'Normal: el cliente acaba de comprar y puede estar pagando.', semaforo: 'sem-verde' },
  semana: { texto: 'De 3 a 7 días', ayuda: 'Conviene escribirle al cliente para recordarle el pago.', semaforo: 'sem-amarillo' },
  vencida: { texto: 'Más de 7 días', ayuda: 'Probablemente no se pagará: revisar y cancelar para liberar las unidades.', semaforo: 'sem-rojo' },
}

/** Estados de un intento de pago con Wompi. */
export const ESTADOS_PAGO = {
  aprobado: { texto: 'Aprobado', ayuda: 'El banco aprobó el pago y el dinero entró.', semaforo: 'sem-verde' },
  pendiente: { texto: 'Sin terminar', ayuda: 'El cliente abrió el pago pero no lo completó.', semaforo: 'sem-amarillo' },
  rechazado: { texto: 'Rechazado', ayuda: 'El banco no aprobó el pago (fondos, datos o seguridad).', semaforo: 'sem-rojo' },
  error: { texto: 'Con error', ayuda: 'Falló la comunicación con la pasarela; el cliente puede reintentar.', semaforo: 'sem-rojo' },
  anulado: { texto: 'Anulado', ayuda: 'El pago se anuló en la pasarela.', semaforo: 'sem-neutro' },
}

/** Las cuatro fuentes de la trazabilidad, cada una con su color fijo en gráficas y etiquetas. */
export const CATEGORIAS_TRAZA = {
  pedido: { texto: 'Pedidos', icono: 'fa-receipt', color: COLORES_CATEGORIA[0] },
  pago: { texto: 'Pagos', icono: 'fa-credit-card', color: COLORES_CATEGORIA[1] },
  inventario: { texto: 'Inventario', icono: 'fa-boxes-stacked', color: COLORES_CATEGORIA[2] },
  devolucion: { texto: 'Devoluciones', icono: 'fa-rotate-left', color: COLORES_CATEGORIA[3] },
}

const ACCIONES = {
  pedido: {
    creado: 'Creó el pedido',
    pendiente: 'Dejó el pedido pendiente de pago',
    pagado: 'Marcó el pedido como pagado',
    enviado: 'Despachó el pedido (en tránsito)',
    entregado: 'Marcó el pedido como entregado',
    cancelado: 'Canceló el pedido',
  },
  pago: {
    aprobado: 'Pago aprobado',
    pendiente: 'Pago iniciado sin terminar',
    rechazado: 'Pago rechazado',
    error: 'Pago con error',
    anulado: 'Pago anulado',
  },
  inventario: {
    entrada: 'Entrada de mercancía',
    venta: 'Salida por venta',
    ajuste: 'Ajuste manual de stock',
    devolucion: 'Reingreso de unidades',
  },
  devolucion: {
    solicitada: 'Solicitó una devolución',
    aprobada: 'Aprobó la devolución',
    rechazada: 'Rechazó la devolución',
    recibida: 'Recibió el producto devuelto',
  },
}

/** Frase corta de lo que pasó: "Canceló el pedido", "Salida por venta"... */
export function textoAccion(evento) {
  return ACCIONES[evento.categoria]?.[evento.accion] ?? evento.accion
}

const ROLES = { admin: 'Administrador', vendedor: 'Vendedor', cliente: 'Cliente' }

/** Quién lo hizo, con su rol. Si no hay persona, explica qué parte del sistema fue. */
export function quienLoHizo(evento) {
  if (evento.usuario) return { nombre: evento.usuario, rol: ROLES[evento.rol] ?? '' }
  if (evento.categoria === 'pago') return { nombre: 'Pasarela Wompi', rol: 'Automático' }
  if (evento.categoria === 'pedido' && evento.accion === 'pagado') return { nombre: 'Pago en línea', rol: 'Automático' }
  return { nombre: 'Sistema o cliente', rol: 'Sin vendedor asignado' }
}
