<script setup>
// Gráfica de dona: qué parte del total aporta cada elemento (ej. ventas por marca).
// La leyenda muestra el nombre, el valor y el porcentaje (el color nunca va solo).
// Si es "clicable", al tocar una parte o su fila de la leyenda se emite "seleccionar".
import { computed, ref } from 'vue'

const props = defineProps({
  items: { type: Array, required: true }, // [{ clave, etiqueta, valor, color, detalle? }]
  formato: { type: Function, default: (v) => v.toLocaleString('es-CO') },
  centro: { type: String, default: 'Total' },
  seleccionado: { type: [String, Number], default: '' },
  clicable: { type: Boolean, default: false },
})
const emit = defineEmits(['seleccionar'])

const RADIO = 70
const CIRCUNFERENCIA = 2 * Math.PI * RADIO
const ESPACIO = 2 // px de separación entre partes

const activo = ref(null)
const total = computed(() => props.items.reduce((suma, i) => suma + i.valor, 0))

const partes = computed(() => {
  let acumulado = 0
  return props.items.filter((i) => i.valor > 0).map((item) => {
    const largo = (item.valor / total.value) * CIRCUNFERENCIA
    const parte = {
      ...item,
      porcentaje: Math.round((item.valor / total.value) * 1000) / 10,
      dash: `${Math.max(largo - ESPACIO, 0.5)} ${CIRCUNFERENCIA}`,
      offset: -acumulado,
    }
    acumulado += largo
    return parte
  })
})

const enfocado = computed(() => partes.value.find((p) => p.clave === (activo.value ?? props.seleccionado)))
/** Valor del centro: con textos largos la letra se achica para no tocar el anillo. */
const textoCentro = computed(() => props.formato(enfocado.value ? enfocado.value.valor : total.value))
const tamanoCentro = computed(() => (textoCentro.value.length > 9 ? 13 : 16))

const apagado = (clave) => (props.seleccionado !== '' && props.seleccionado !== clave)

function elegir(clave) {
  if (props.clicable) emit('seleccionar', props.seleccionado === clave ? '' : clave)
}
</script>

<template>
  <div class="dona-caja">
    <div class="dona">
      <p v-if="!total" class="texto-secundario">Sin datos para mostrar.</p>
      <template v-else>
        <svg viewBox="0 0 200 200" role="img" :aria-label="partes.map((p) => `${p.etiqueta}: ${formato(p.valor)} (${p.porcentaje} %)`).join('; ')">
          <g transform="rotate(-90 100 100)">
            <circle cx="100" cy="100" :r="RADIO" fill="none" stroke="#f1f1f1" stroke-width="28" />
            <circle
              v-for="parte in partes"
              :key="parte.clave"
              cx="100" cy="100" :r="RADIO"
              fill="none"
              :stroke="parte.color"
              :stroke-width="activo === parte.clave ? 34 : 28"
              :stroke-dasharray="parte.dash"
              :stroke-dashoffset="parte.offset"
              :opacity="apagado(parte.clave) ? 0.25 : 1"
              :class="{ clicable }"
              @mouseenter="activo = parte.clave"
              @mouseleave="activo = null"
              @click="elegir(parte.clave)"
            />
          </g>
          <text x="100" y="94" text-anchor="middle" class="centro-etiqueta">{{ enfocado ? enfocado.etiqueta : centro }}</text>
          <text x="100" y="116" text-anchor="middle" class="centro-valor" :font-size="tamanoCentro">{{ textoCentro }}</text>
        </svg>
  
        <ul class="leyenda">
          <li v-for="parte in partes" :key="parte.clave" :class="{ apagado: apagado(parte.clave) }">
            <component
              :is="clicable ? 'button' : 'div'"
              :type="clicable ? 'button' : undefined"
              class="fila"
              :aria-pressed="clicable ? seleccionado === parte.clave : undefined"
              @click="elegir(parte.clave)"
              @mouseenter="activo = parte.clave"
              @mouseleave="activo = null"
            >
              <span class="muestra" :style="{ background: parte.color }"></span>
              <span class="nombre">{{ parte.etiqueta }}</span>
              <span class="cifra">{{ formato(parte.valor) }} <small>· {{ parte.porcentaje.toLocaleString('es-CO') }} %</small></span>
              <small v-if="parte.detalle" class="detalle">{{ parte.detalle }}</small>
            </component>
          </li>
        </ul>
      </template>
    </div>
  </div>
</template>

<style scoped>
/* La caja mide el ancho real de la tarjeta: si es angosta, la leyenda pasa debajo de la dona
   (así los textos largos nunca se montan sobre los valores). */
.dona-caja {
  container-type: inline-size;
}

.dona {
  display: grid;
  grid-template-columns: minmax(140px, 180px) minmax(0, 1fr);
  gap: 18px;
  align-items: center;
}

svg {
  width: 100%;
  height: auto;
}

circle {
  transition: stroke-width .15s, opacity .15s;
}

circle.clicable {
  cursor: pointer;
}

.centro-etiqueta {
  font-size: 12px;
  fill: #5b616b;
}

.centro-valor {
  font-size: 16px; /* se reduce en textos largos (tamanoCentro) */
  font-weight: 700;
  fill: #1d2430;
}

.leyenda {
  display: grid;
  gap: 4px;
}

.fila {
  display: grid;
  grid-template-columns: 12px minmax(0, 1fr) auto;
  gap: 2px 10px;
  align-items: center;
  width: 100%;
  padding: 7px 8px;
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

.muestra {
  width: 12px;
  height: 12px;
  border-radius: 3px;
}

.nombre {
  min-width: 0;
  font-weight: 600;
}

.cifra {
  text-align: right;
  white-space: nowrap;
  font-weight: 600;
  font-variant-numeric: tabular-nums;
}

/* La descripción va en su propia línea, debajo del nombre y del valor */
.detalle {
  grid-column: 2 / -1;
  line-height: 1.35;
}

small {
  font-size: .78rem;
  font-weight: 400;
  color: #5b616b;
}

.apagado {
  opacity: .45;
}

@container (max-width: 480px) {
  .dona {
    grid-template-columns: minmax(0, 1fr);
    justify-items: center;
  }

  svg {
    max-width: 190px;
  }

  .leyenda {
    width: 100%;
  }
}
</style>
