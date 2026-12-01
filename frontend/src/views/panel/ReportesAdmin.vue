<script setup>
// Reportes del panel, separados en cuatro secciones (pestañas):
//   Ventas · Cartera · Inventario · Trazabilidad
// Cada sección empieza con una explicación en lenguaje sencillo y cada número dice qué significa.
// La sección abierta queda en la URL (?seccion=cartera) para poder compartir el enlace.
// Cada sección es un componente de components/reportes; los estilos de todas están en assets/css/reportes.css.
import { computed, onMounted, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import NotaAyuda from '@/components/NotaAyuda.vue'
import ReporteCartera from '@/components/reportes/ReporteCartera.vue'
import ReporteInventario from '@/components/reportes/ReporteInventario.vue'
import ReporteTrazabilidad from '@/components/reportes/ReporteTrazabilidad.vue'
import ReporteVentas from '@/components/reportes/ReporteVentas.vue'
import adminService from '@/services/adminService'
import '@/assets/css/reportes.css'
import { SECCIONES_REPORTE } from '@/utils/reportes'

const route = useRoute()
const router = useRouter()

const PERIODOS = [
  { dias: 7, texto: 'Últimos 7 días' },
  { dias: 30, texto: 'Últimos 30 días' },
  { dias: 90, texto: 'Últimos 90 días' },
]
const COMPONENTES = { ventas: ReporteVentas, cartera: ReporteCartera, inventario: ReporteInventario, trazabilidad: ReporteTrazabilidad }

const seccion = ref(route.query.seccion in SECCIONES_REPORTE ? route.query.seccion : 'ventas')
const dias = ref(30)
const resumen = ref(null)
const cargando = ref(true)
const error = ref('')

async function cargarResumen() {
  cargando.value = true
  error.value = ''
  try {
    resumen.value = await adminService.resumen(dias.value)
  } catch (e) {
    error.value = e.message
  } finally {
    cargando.value = false
  }
}

function abrir(clave) {
  seccion.value = clave
  router.replace({ query: { ...route.query, seccion: clave } })
}

const periodoTexto = computed(() => PERIODOS.find((p) => p.dias === dias.value).texto.toLowerCase())

watch(dias, cargarResumen)
onMounted(cargarResumen)

function imprimir() {
  window.print()
}
</script>

<template>
  <section class="reportes">
    <div class="panel-encabezado">
      <div>
        <h2>Reportes</h2>
        <p class="texto-secundario">Elige una sección. Las ventas y la trazabilidad se calculan sobre el periodo elegido.</p>
      </div>
      <div class="acciones-encabezado">
        <label class="periodo">
          <span>Periodo</span>
          <select v-model.number="dias" aria-label="Periodo del reporte">
            <option v-for="p in PERIODOS" :key="p.dias" :value="p.dias">{{ p.texto }}</option>
          </select>
        </label>
        <button type="button" class="boton boton-secundario" @click="imprimir"><i class="fa-solid fa-print"></i> Imprimir o guardar PDF</button>
      </div>
    </div>

    <div class="pestanas" role="tablist" aria-label="Secciones del reporte">
      <button
        v-for="(info, clave) in SECCIONES_REPORTE"
        :id="`tab-${clave}`"
        :key="clave"
        type="button"
        role="tab"
        :aria-selected="seccion === clave"
        :aria-controls="`panel-${clave}`"
        :class="{ activa: seccion === clave }"
        @click="abrir(clave)"
      >
        <i class="fa-solid" :class="info.icono" aria-hidden="true"></i> {{ info.texto }}
      </button>
    </div>

    <p v-if="error" class="alerta alerta-error">{{ error }}</p>
    <p v-else-if="!resumen" class="cargando"><i class="fa-solid fa-spinner fa-spin"></i>Cargando reportes...</p>

    <div v-else :id="`panel-${seccion}`" role="tabpanel" :aria-labelledby="`tab-${seccion}`" :class="{ recargando: cargando }">
      <NotaAyuda>{{ SECCIONES_REPORTE[seccion].ayuda }}</NotaAyuda>
      <component :is="COMPONENTES[seccion]" :resumen="resumen" :periodo-texto="periodoTexto" />
    </div>
  </section>
</template>
