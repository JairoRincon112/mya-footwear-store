<script setup>
// Reportes › Trazabilidad: gráficas de la actividad (por área, por día y por persona)
// y el historial detallado con filtros. Las gráficas también filtran el historial:
// clic en un área, en un día o en una persona y la tabla muestra solo eso.
// Los estilos son los de ReportesAdmin (.reportes).
import { computed, onMounted } from 'vue'
import BitacoraTrazabilidad from '@/components/BitacoraTrazabilidad.vue'
import PaginacionListado from '@/components/PaginacionListado.vue'
import GraficaBarras from '@/components/graficas/GraficaBarras.vue'
import GraficaColumnas from '@/components/graficas/GraficaColumnas.vue'
import GraficaDona from '@/components/graficas/GraficaDona.vue'
import { useListadoPanel } from '@/composables/useListadoPanel'
import adminService from '@/services/adminService'
import { CATEGORIAS_TRAZA } from '@/utils/reportes'

const props = defineProps({
  resumen: { type: Object, required: true },
  periodoTexto: { type: String, required: true },
})

const traza = useListadoPanel((f) => adminService.trazabilidad(f), { categoria: '', desde: '', hasta: '' })
const trazaFiltros = traza.filtros
onMounted(traza.cargar)

const ROLES = { admin: 'Administrador', vendedor: 'Vendedor', cliente: 'Cliente' }
const registros = (v) => `${v.toLocaleString('es-CO')} ${v === 1 ? 'registro' : 'registros'}`
const formatoDia = new Intl.DateTimeFormat('es-CO', { day: 'numeric', month: 'short' })

const porArea = computed(() => Object.entries(CATEGORIAS_TRAZA).map(([clave, info]) => ({
  clave, etiqueta: info.texto, valor: props.resumen.trazabilidad.por_categoria[clave], color: info.color,
})))

const series = Object.entries(CATEGORIAS_TRAZA).map(([clave, info]) => ({ clave, texto: info.texto, color: info.color }))
const porDia = computed(() => props.resumen.trazabilidad.por_dia.map((d) => ({
  ...d, clave: d.dia, etiqueta: formatoDia.format(new Date(`${d.dia}T12:00:00`)),
})))
const etiquetasCada = computed(() => Math.max(1, Math.round(porDia.value.length / 6)))

const porUsuario = computed(() => props.resumen.trazabilidad.por_usuario.map((u) => ({
  clave: u.usuario, etiqueta: u.usuario, valor: u.total, detalle: ROLES[u.rol] ?? '',
})))

/** El día elegido en la gráfica se aplica como "desde" y "hasta" del historial. */
const diaElegido = computed(() => (trazaFiltros.desde && trazaFiltros.desde === trazaFiltros.hasta ? trazaFiltros.desde : ''))
function elegirDia(dia) {
  trazaFiltros.desde = dia
  trazaFiltros.hasta = dia
}
</script>

<template>
  <div class="dos-columnas">
    <div class="panel-tarjeta">
      <h3>Actividad por área · {{ periodoTexto }}</h3>
      <p class="subtitulo">En qué parte de la tienda hubo más movimiento. Clic en un área para ver solo sus registros abajo.</p>
      <GraficaDona :items="porArea" :formato="registros" centro="Total registros" :seleccionado="trazaFiltros.categoria" clicable @seleccionar="trazaFiltros.categoria = $event" />
    </div>

    <div class="panel-tarjeta">
      <h3>Quién registró más actividad</h3>
      <p class="subtitulo">Personas con más cambios en el periodo (los clientes cuentan sus compras y solicitudes). Clic para ver lo que hizo.</p>
      <GraficaBarras :items="porUsuario" :formato="registros" :seleccionado="trazaFiltros.q" :limite="8" clicable @seleccionar="trazaFiltros.q = $event" />
    </div>
  </div>

  <div class="panel-tarjeta">
    <h3>Actividad por día · {{ periodoTexto }}</h3>
    <p class="subtitulo">Cada columna es un día, dividida por área. Clic en un día para ver en el historial todo lo que pasó ese día.</p>
    <GraficaColumnas :datos="porDia" :series="series" :formato="registros" :etiquetas-cada="etiquetasCada" :seleccionado="diaElegido" clicable @seleccionar="elegirDia" />
  </div>

  <div class="panel-tarjeta">
    <h3>Historial de actividad</h3>
    <p class="subtitulo">
      Cada fila responde cuatro preguntas: <strong>cuándo</strong> pasó, <strong>qué</strong> pasó, <strong>quién</strong> lo hizo y con <strong>qué pedido</strong>.
      Escribe un número de pedido (ej. 12) para ver todo lo que le ha pasado a ese pedido, de principio a fin.
    </p>

    <div class="filtros-traza">
      <label class="campo-filtro buscar">
        <span>Buscar</span>
        <input v-model="trazaFiltros.q" type="search" placeholder="N.º de pedido, producto o persona">
      </label>
      <label class="campo-filtro">
        <span>Área</span>
        <select v-model="trazaFiltros.categoria">
          <option value="">Todas</option>
          <option v-for="(info, clave) in CATEGORIAS_TRAZA" :key="clave" :value="clave">{{ info.texto }}</option>
        </select>
      </label>
      <label class="campo-filtro">
        <span>Desde</span>
        <input v-model="trazaFiltros.desde" type="date">
      </label>
      <label class="campo-filtro">
        <span>Hasta</span>
        <input v-model="trazaFiltros.hasta" type="date">
      </label>
    </div>

    <p v-if="traza.error.value" class="alerta alerta-error">{{ traza.error.value }}</p>
    <p v-else-if="traza.cargando.value" class="cargando"><i class="fa-solid fa-spinner fa-spin"></i>Cargando historial...</p>
    <p v-else-if="!traza.resultado.value.items.length" class="texto-secundario">No hay registros con esos filtros.</p>
    <template v-else>
      <BitacoraTrazabilidad :eventos="traza.resultado.value.items" />
      <PaginacionListado :pagina="trazaFiltros.pagina" :paginas="traza.resultado.value.paginas" :total="traza.resultado.value.total" @cambiar="traza.irAPagina" />
    </template>
  </div>
</template>
