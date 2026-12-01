<script setup>
// Gráfica de barras horizontales para rankings (modelos, colores, ciudades...).
// Cada fila muestra su nombre y su valor en texto; el color de la barra puede indicar la marca.
// Si es "clicable", tocar una barra emite "seleccionar" (para filtrar el reporte).
import { computed } from 'vue'
import { COLOR_SERIE } from '@/utils/graficas'

const props = defineProps({
  items: { type: Array, required: true }, // [{ clave, etiqueta, valor, color?, detalle? }]
  formato: { type: Function, default: (v) => v.toLocaleString('es-CO') },
  seleccionado: { type: [String, Number], default: '' },
  clicable: { type: Boolean, default: false },
  limite: { type: Number, default: 10 },
})
const emit = defineEmits(['seleccionar'])

const visibles = computed(() => props.items.slice(0, props.limite))
const ocultos = computed(() => Math.max(0, props.items.length - props.limite))
const maximo = computed(() => Math.max(1, ...visibles.value.map((i) => i.valor)))

function elegir(clave) {
  if (props.clicable) emit('seleccionar', props.seleccionado === clave ? '' : clave)
}
</script>

<template>
  <div class="grafica-barras">
    <p v-if="!items.length" class="texto-secundario">Sin datos para mostrar.</p>
    <ul v-else>
      <li v-for="item in visibles" :key="item.clave" :class="{ apagado: seleccionado !== '' && seleccionado !== item.clave }">
        <component
          :is="clicable ? 'button' : 'div'"
          :type="clicable ? 'button' : undefined"
          class="fila"
          :aria-pressed="clicable ? seleccionado === item.clave : undefined"
          :title="clicable ? 'Clic para filtrar todo el reporte por este elemento' : undefined"
          @click="elegir(item.clave)"
        >
          <span class="nombre">{{ item.etiqueta }}<small v-if="item.detalle">{{ item.detalle }}</small></span>
          <span class="pista">
            <span class="barra" :style="{ width: `${(item.valor / maximo) * 100}%`, background: item.color ?? COLOR_SERIE }"></span>
          </span>
          <span class="valor">{{ formato(item.valor) }}</span>
        </component>
      </li>
    </ul>
    <p v-if="ocultos" class="texto-secundario mas">y {{ ocultos }} más con valores menores.</p>
  </div>
</template>

<style scoped>
ul {
  display: grid;
  gap: 2px;
}

.fila {
  display: grid;
  grid-template-columns: minmax(0, 1.2fr) minmax(0, 1fr) auto;
  gap: 12px;
  align-items: center;
  width: 100%;
  padding: 6px 8px;
  font: inherit;
  font-size: .9rem;
  text-align: left;
  color: #1d2430;
  background: none;
  border: 0;
  border-radius: 6px;
}

button.fila {
  cursor: pointer;
}

button.fila:hover,
button.fila[aria-pressed="true"] {
  background: #f5f6f8;
}

.nombre {
  display: grid;
  min-width: 0;
  font-weight: 600;
}

/* El nombre va en una línea; la descripción puede ocupar varias (nunca se corta ni se monta). */
.nombre {
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.nombre small {
  white-space: normal;
  line-height: 1.35;
}

/* La caja mide el ancho real de la tarjeta: si es angosta, la barra pasa debajo del nombre. */
.grafica-barras {
  container-type: inline-size;
}

small {
  font-size: .78rem;
  font-weight: 400;
  color: #5b616b;
}

.pista {
  height: 14px;
  background: #f1f2f4;
  border-radius: 4px;
}

.barra {
  display: block;
  height: 100%;
  min-width: 3px;
  border-radius: 4px;
  transition: width .3s;
}

.valor {
  min-width: 72px;
  text-align: right;
  font-weight: 600;
  font-variant-numeric: tabular-nums;
}

.apagado {
  opacity: .4;
}

.mas {
  margin-top: 6px;
  padding-left: 8px;
}

@container (max-width: 460px) {
  .fila {
    grid-template-columns: minmax(0, 1fr) auto;
  }

  .pista {
    grid-column: 1 / -1;
    grid-row: 2;
  }
}
</style>
