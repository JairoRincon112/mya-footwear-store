<script setup>
// Gráfica de columnas (verticales), sencilla o apilada:
//  - sencilla: una serie, ej. pares vendidos por talla o ventas por día;
//  - apilada: varias series por columna, ej. actividad por día separada por área.
// Al pasar el mouse sale el detalle; «Ver tabla» muestra los mismos datos en números.
// Si es "clicable", tocar una columna emite "seleccionar" con su clave.
import { computed, ref } from 'vue'
import { COLOR_SERIE, formatoCompacto, maximoRedondo } from '@/utils/graficas'

const props = defineProps({
  datos: { type: Array, required: true }, // [{ clave, etiqueta, [serie.clave]: número, color? }]
  series: { type: Array, default: () => [{ clave: 'valor', texto: 'Valor', color: COLOR_SERIE }] },
  formato: { type: Function, default: (v) => v.toLocaleString('es-CO') },
  formatoEje: { type: Function, default: formatoCompacto },
  seleccionado: { type: [String, Number], default: '' },
  clicable: { type: Boolean, default: false },
  etiquetasCada: { type: Number, default: 1 }, // mostrar 1 de cada N etiquetas del eje
  alto: { type: Number, default: 200 },
})
const emit = defineEmits(['seleccionar'])

const vistaTabla = ref(false)
const activo = ref(null)

const totalDe = (dato) => props.series.reduce((suma, s) => suma + (dato[s.clave] ?? 0), 0)
const maximo = computed(() => maximoRedondo(Math.max(0, ...props.datos.map(totalDe))))
const guias = computed(() => [1, 0.5, 0].map((f) => ({ f, valor: maximo.value * f })))
const apilada = computed(() => props.series.length > 1)

/** Segmentos de una columna, de abajo hacia arriba. */
function segmentos(dato) {
  return props.series
    .map((s) => ({ ...s, valor: dato[s.clave] ?? 0, color: !apilada.value && dato.color ? dato.color : s.color }))
    .filter((s) => s.valor > 0)
}

/** En el eje se muestra 1 de cada N fechas y siempre la última (sin pegarla a la anterior). */
function mostrarEtiqueta(indice) {
  const ultima = props.datos.length - 1
  if (indice === ultima) return true
  return indice % props.etiquetasCada === 0 && ultima - indice >= props.etiquetasCada
}

function elegir(dato) {
  if (props.clicable) emit('seleccionar', props.seleccionado === dato.clave ? '' : dato.clave)
}
</script>

<template>
  <div class="grafica-columnas">
    <div class="cabecera">
      <ul v-if="apilada" class="leyenda">
        <li v-for="s in series" :key="s.clave"><span class="muestra" :style="{ background: s.color }"></span>{{ s.texto }}</li>
      </ul>
      <span v-else></span>
      <button type="button" class="boton boton-secundario boton-pequeno" :aria-pressed="vistaTabla" @click="vistaTabla = !vistaTabla">
        <i class="fa-solid" :class="vistaTabla ? 'fa-chart-column' : 'fa-table'"></i> {{ vistaTabla ? 'Ver gráfica' : 'Ver tabla' }}
      </button>
    </div>

    <div v-if="!vistaTabla" class="area" :style="{ gridTemplateRows: `${alto}px auto` }">
      <div class="eje-y" aria-hidden="true">
        <span v-for="g in guias" :key="g.f" :style="{ bottom: `${g.f * 100}%` }">{{ formatoEje(g.valor) }}</span>
      </div>
      <div class="plot">
        <div v-for="g in guias" :key="g.f" class="guia" :style="{ bottom: `${g.f * 100}%` }"></div>
        <div class="columnas" @mouseleave="activo = null">
          <component
            :is="clicable ? 'button' : 'div'"
            v-for="(dato, indice) in datos"
            :key="dato.clave"
            :type="clicable ? 'button' : undefined"
            class="columna"
            :class="{ apagada: seleccionado !== '' && seleccionado !== dato.clave, clicable }"
            :aria-label="`${dato.etiqueta}: ${formato(totalDe(dato))}`"
            :tabindex="clicable ? undefined : 0"
            @mouseenter="activo = indice"
            @focus="activo = indice"
            @blur="activo = null"
            @click="elegir(dato)"
          >
            <span class="pila" :style="{ height: `${(totalDe(dato) / maximo) * 100}%` }">
              <span
                v-for="s in segmentos(dato)"
                :key="s.clave"
                class="segmento"
                :style="{ flexGrow: s.valor, background: s.color }"
              ></span>
            </span>
            <span v-if="activo === indice" class="tooltip" :class="{ izquierda: indice > datos.length * 0.6 }" role="tooltip">
              <strong>{{ dato.etiqueta }}</strong>
              <template v-if="apilada">
                <span v-for="s in series" :key="s.clave" class="linea"><i class="muestra" :style="{ background: s.color }"></i>{{ s.texto }}: {{ formato(dato[s.clave] ?? 0) }}</span>
                <span class="linea total">Total: {{ formato(totalDe(dato)) }}</span>
              </template>
              <span v-else>{{ formato(totalDe(dato)) }}</span>
              <span v-if="dato.detalle" class="detalle">{{ dato.detalle }}</span>
            </span>
          </component>
        </div>
      </div>
      <div class="eje-x" :class="{ densa: etiquetasCada > 1 }" aria-hidden="true">
        <span v-for="(dato, indice) in datos" :key="dato.clave">{{ mostrarEtiqueta(indice) ? dato.etiqueta : '' }}</span>
      </div>
    </div>

    <div v-else class="tabla-contenedor tabla-datos">
      <table class="tabla">
        <thead>
          <tr>
            <th></th>
            <th v-for="s in series" :key="s.clave" class="numero">{{ s.texto }}</th>
            <th v-if="apilada" class="numero">Total</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="dato in datos" :key="dato.clave">
            <td>{{ dato.etiqueta }}</td>
            <td v-for="s in series" :key="s.clave" class="numero">{{ formato(dato[s.clave] ?? 0) }}</td>
            <td v-if="apilada" class="numero"><strong>{{ formato(totalDe(dato)) }}</strong></td>
          </tr>
        </tbody>
      </table>
    </div>
  </div>
</template>

<style scoped>
.cabecera {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: 10px;
  margin-bottom: 12px;
}

.leyenda {
  display: flex;
  flex-wrap: wrap;
  gap: 6px 14px;
  font-size: .85rem;
}

.leyenda li {
  display: inline-flex;
  align-items: center;
  gap: 6px;
}

.muestra {
  display: inline-block;
  width: 11px;
  height: 11px;
  border-radius: 3px;
}

.area {
  display: grid;
  grid-template-columns: 48px minmax(0, 1fr);
}

.eje-y {
  position: relative;
}

.eje-y span {
  position: absolute;
  right: 8px;
  transform: translateY(50%);
  font-size: .74rem;
  color: #5b616b;
  font-variant-numeric: tabular-nums;
}

.plot {
  position: relative;
}

.guia {
  position: absolute;
  left: 0;
  right: 0;
  border-top: 1px solid #ececec;
}

.columnas {
  position: absolute;
  inset: 0;
  display: flex;
  align-items: flex-end;
  gap: 3px;
}

.columna {
  position: relative;
  display: flex;
  flex: 1;
  align-items: flex-end;
  justify-content: center;
  height: 100%;
  padding: 0;
  font: inherit;
  background: none;
  border: 0;
  outline: none;
}

.columna.clicable {
  cursor: pointer;
}

.columna:hover,
.columna:focus-visible {
  background: #f7f8fa;
}

.pila {
  display: flex;
  flex-direction: column-reverse;
  gap: 2px;
  width: 100%;
  max-width: 56px;
  min-height: 0;
  transition: height .3s;
}

.segmento {
  flex-basis: 0;
  min-height: 2px;
}

/* Solo el extremo superior de la columna va redondeado */
.segmento:last-child {
  border-radius: 4px 4px 0 0;
}

.apagada .pila {
  opacity: .3;
}

.tooltip {
  position: absolute;
  bottom: 100%;
  left: 50%;
  z-index: 3;
  display: grid;
  gap: 2px;
  min-width: 140px;
  padding: 8px 10px;
  font-size: .8rem;
  text-align: left;
  white-space: nowrap;
  color: #1d2430;
  background: #fff;
  border: 1px solid #e0e0e0;
  border-radius: 8px;
  box-shadow: 0 4px 14px rgba(0, 0, 0, .12);
  pointer-events: none;
}

.tooltip.izquierda {
  left: auto;
  right: 50%;
}

.linea {
  display: flex;
  align-items: center;
  gap: 6px;
}

.total {
  margin-top: 2px;
  font-weight: 700;
}

.detalle {
  color: #5b616b;
}

.eje-x {
  grid-column: 2;
  display: flex;
  gap: 3px;
  overflow: hidden; /* las fechas de los extremos no se salen de la tarjeta */
  padding-top: 6px;
  border-top: 1px solid #cfcfcf;
}

.eje-x.densa span:first-child {
  text-align: left;
}

/* La última fecha se alinea a la derecha y, si no cabe, crece hacia la izquierda */
.eje-x.densa span:last-child {
  display: flex;
  justify-content: flex-end;
}

.eje-x span {
  flex: 1 1 0;
  min-width: 0;
  overflow: visible;
  font-size: .74rem;
  text-align: center;
  white-space: nowrap;
  color: #5b616b;
}

.tabla-datos {
  max-height: 320px;
  overflow-y: auto;
}
</style>
