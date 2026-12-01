<script setup>
// Línea de tiempo de la trazabilidad: cada fila responde QUÉ pasó, CUÁNDO, QUIÉN lo hizo
// y con QUÉ pedido. La usan el Resumen (últimos registros) y Reportes › Trazabilidad.
import { CATEGORIAS_TRAZA, quienLoHizo, textoAccion } from '@/utils/reportes'
import { formatearFecha, formatearPrecio } from '@/utils/formato'

defineProps({
  eventos: { type: Array, required: true },
  compacta: { type: Boolean, default: false }, // sin la columna de detalle
})

const categoria = (evento) => CATEGORIAS_TRAZA[evento.categoria] ?? { texto: evento.categoria, icono: 'fa-circle', color: '#8a8f98' }

const unidades = (n) => `${n} ${n === 1 ? 'unidad' : 'unidades'}`

/** Unidades del registro: en inventario dice si entraron o salieron y cuántas quedaron. */
function textoCantidad(evento) {
  if (evento.cantidad === null) return ''
  if (evento.categoria !== 'inventario') return unidades(evento.cantidad)
  return `${evento.cantidad > 0 ? 'Entraron' : 'Salieron'} ${unidades(Math.abs(evento.cantidad))}; quedaron ${evento.stock}`
}

/** El dato extra cambia de sentido según el área: medio de pago, cupón usado o motivo. */
const PREFIJO_DETALLE = { pago: (d) => `Medio: ${d}`, pedido: (d) => `Cupón ${d}` }
function textoExtra(evento) {
  if (!evento.detalle) return ''
  return (PREFIJO_DETALLE[evento.categoria] ?? ((d) => `«${d}»`))(evento.detalle)
}

/** Detalle en palabras: unidades que entraron o salieron, stock que quedó, valor y motivo. */
function detalle(evento) {
  const valor = evento.monto === null ? '' : `Valor ${formatearPrecio(evento.monto)}`
  return [textoCantidad(evento), valor, textoExtra(evento)].filter(Boolean).join(' · ')
}
</script>

<template>
  <div class="tabla-contenedor">
    <table class="tabla bitacora">
      <thead>
        <tr>
          <th>Cuándo</th>
          <th>Área</th>
          <th>Qué pasó</th>
          <th v-if="!compacta">Detalle</th>
          <th>Quién</th>
          <th>Pedido</th>
        </tr>
      </thead>
      <tbody>
        <tr v-for="(evento, indice) in eventos" :key="`${evento.categoria}-${evento.fecha}-${indice}`">
          <td class="fecha">{{ formatearFecha(evento.fecha) }}</td>
          <td class="area-celda">
            <span class="area" :style="{ '--color': categoria(evento).color }">
              <i class="fa-solid" :class="categoria(evento).icono" aria-hidden="true"></i>
              {{ categoria(evento).texto }}
            </span>
          </td>
          <td class="que">
            <strong>{{ textoAccion(evento) }}</strong>
            <span class="texto-secundario">{{ evento.descripcion }}</span>
          </td>
          <td v-if="!compacta" class="detalle">{{ detalle(evento) || '—' }}</td>
          <td class="quien">
            <span>{{ quienLoHizo(evento).nombre }}</span>
            <span class="texto-secundario">{{ quienLoHizo(evento).rol }}</span>
          </td>
          <td class="pedido-celda">
            <RouterLink v-if="evento.pedido_id" :to="{ name: 'panel-pedido', params: { id: evento.pedido_id } }" class="pedido">#{{ evento.pedido_id }}</RouterLink>
            <span v-else class="texto-secundario">—</span>
          </td>
        </tr>
      </tbody>
    </table>
  </div>
</template>

<style scoped>
.bitacora td {
  vertical-align: top;
}

.fecha {
  white-space: nowrap;
  font-size: .85rem;
  font-variant-numeric: tabular-nums;
}

.area {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  padding: 2px 10px;
  font-size: .78rem;
  font-weight: 600;
  white-space: nowrap;
  color: #1d2430; /* el texto va en tinta normal; el color de área está en el borde y el ícono */
  background: #fff;
  border: 1.5px solid var(--color);
  border-radius: 20px;
}

.area i {
  color: var(--color);
  filter: brightness(.8);
}

.que,
.quien {
  display: table-cell;
}

.que strong,
.que span,
.quien span {
  display: block;
}

.que {
  min-width: 220px;
}

.detalle {
  min-width: 180px;
  font-size: .86rem;
  color: #3d434d;
}

.quien {
  white-space: nowrap;
}

.pedido {
  font-weight: 600;
  color: #a8521f;
}

.pedido:hover {
  text-decoration: underline;
}

/* Celulares: cada registro se muestra como una tarjeta (sin deslizar la tabla de lado):
   fecha y área arriba, qué pasó y el detalle en el medio, quién y el pedido abajo. */
@media (max-width: 700px) {
  .bitacora thead {
    display: none;
  }

  .bitacora,
  .bitacora tbody {
    display: block;
  }

  .bitacora tr {
    display: grid;
    grid-template-columns: minmax(0, 1fr) auto;
    gap: 6px 10px;
    padding: 12px 2px;
    border-bottom: 1px solid #e6e6e6;
  }

  .bitacora td {
    display: block;
    min-width: 0;
    padding: 0;
    border: 0;
  }

  .fecha {
    align-self: center;
    font-size: .8rem;
    color: #5b616b;
  }

  .area-celda {
    justify-self: end;
  }

  .que,
  .detalle {
    grid-column: 1 / -1;
    min-width: 0;
  }

  .detalle {
    font-size: .82rem;
  }

  .bitacora td.quien {
    display: flex;
    flex-wrap: wrap;
    align-items: baseline;
    gap: 0 6px;
    white-space: normal;
    font-size: .85rem;
  }

  .quien span {
    display: inline;
  }

  .pedido-celda {
    align-self: center;
    text-align: right;
  }
}
</style>
