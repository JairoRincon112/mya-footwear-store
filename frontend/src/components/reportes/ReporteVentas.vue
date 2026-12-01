<script setup>
// Reportes › Ventas, como un tablero interactivo:
// al hacer clic en una marca, modelo, talla, color, ciudad o día, TODAS las gráficas
// y los indicadores se filtran por esa selección (ej. clic en Nike = qué modelos de Nike,
// en qué tallas, colores y ciudades se vendieron). Los filtros se ven arriba y se quitan con ✕.
// Los datos salen de "ventas_detalle" (cada par vendido del periodo) y se agrupan aquí.
import { computed, reactive, ref } from 'vue'
import EstadoPedido from '@/components/EstadoPedido.vue'
import GraficaBarras from '@/components/graficas/GraficaBarras.vue'
import GraficaColumnas from '@/components/graficas/GraficaColumnas.vue'
import GraficaDona from '@/components/graficas/GraficaDona.vue'
import { formatearPrecio } from '@/utils/formato'
import { COLOR_SERIE, agrupar, colorMarca, filtrar, totales } from '@/utils/graficas'
import { textoVariacion, variacion } from '@/utils/reportes'

const props = defineProps({
  resumen: { type: Object, required: true },
  periodoTexto: { type: String, required: true },
})

const NOMBRES_FILTRO = { marca: 'Marca', producto: 'Modelo', talla: 'Talla', color: 'Color', ciudad: 'Ciudad', dia: 'Día' }
const filtros = reactive({ marca: '', producto: '', talla: '', color: '', ciudad: '', dia: '' })
const medida = ref('unidades') // 'unidades' (pares) o 'ingresos' (dinero)

const filas = computed(() => props.resumen.ventas_detalle)
const hayFiltros = computed(() => Object.values(filtros).some((v) => v !== ''))
const marcas = computed(() => props.resumen.ventas_por_marca.map((m) => m.marca))

const formatoDia = new Intl.DateTimeFormat('es-CO', { day: 'numeric', month: 'short' })
const etiquetaDia = (dia) => formatoDia.format(new Date(`${dia}T12:00:00`))
const textoFiltro = (campo, valor) => (campo === 'dia' ? etiquetaDia(valor) : valor)

const formatoMedida = (v) => (medida.value === 'ingresos' ? formatearPrecio(v) : `${v.toLocaleString('es-CO')} ${v === 1 ? 'par' : 'pares'}`)
const nombreMedida = computed(() => (medida.value === 'ingresos' ? 'Dinero vendido' : 'Pares vendidos'))

/** "de Nike · talla 40" — para que el título de cada gráfica diga qué se está viendo. */
const contexto = computed(() => {
  const partes = Object.entries(filtros).filter(([, v]) => v !== '').map(([c, v]) => `${NOMBRES_FILTRO[c].toLowerCase()} ${textoFiltro(c, v)}`)
  return partes.length ? ` · ${partes.join(' · ')}` : ''
})

function poner(campo, valor) {
  filtros[campo] = valor
}

function limpiar() {
  Object.keys(filtros).forEach((campo) => { filtros[campo] = '' })
}

// ---- Indicadores (con todos los filtros) ----
const kpi = computed(() => totales(filtrar(filas.value, filtros)))
const cambio = computed(() => variacion(props.resumen.ventas_periodo.total, props.resumen.ventas_periodo_anterior.total))

// ---- Datos de cada gráfica (filtro cruzado: cada una ignora su propio filtro para seguir mostrando todo) ----
const grupos = (campo) => agrupar(filtrar(filas.value, filtros, campo), campo, medida.value)

const porMarca = computed(() => {
  const encontrados = new Map(grupos('marca').map((g) => [g.clave, g]))
  return marcas.value.map((marca) => {
    const g = encontrados.get(marca) ?? { unidades: 0, ingresos: 0, pedidos: 0 }
    return {
      clave: marca,
      etiqueta: marca,
      valor: g[medida.value],
      color: colorMarca(marca),
      detalle: medida.value === 'ingresos' ? `${g.unidades} pares · ${g.pedidos} pedidos` : `${formatearPrecio(g.ingresos)} · ${g.pedidos} pedidos`,
    }
  })
})

const porProducto = computed(() => grupos('producto').map((g) => ({
  clave: g.clave,
  etiqueta: g.clave,
  valor: g[medida.value],
  color: colorMarca(g.filas[0].marca),
  detalle: `${g.filas[0].marca} · ${medida.value === 'ingresos' ? `${g.unidades} pares` : formatearPrecio(g.ingresos)}`,
})))

const porTalla = computed(() => grupos('talla')
  .sort((a, b) => Number(a.clave) - Number(b.clave))
  .map((g) => ({ clave: g.clave, etiqueta: g.clave, valor: g[medida.value], detalle: `${g.pedidos} pedidos` })))

const porColor = computed(() => grupos('color').map((g) => ({ clave: g.clave, etiqueta: g.clave, valor: g[medida.value], detalle: `${g.pedidos} pedidos` })))
const porCiudad = computed(() => grupos('ciudad').map((g) => ({ clave: g.clave, etiqueta: g.clave, valor: g[medida.value], detalle: `${g.pedidos} pedidos` })))

const porDia = computed(() => {
  const valores = new Map(grupos('dia').map((g) => [g.clave, g]))
  return props.resumen.ventas_por_dia.map(({ dia }) => {
    const g = valores.get(dia)
    return { clave: dia, etiqueta: etiquetaDia(dia), valor: g ? g[medida.value] : 0, detalle: g ? `${g.pedidos} pedidos` : 'Sin ventas' }
  })
})
const etiquetasCada = computed(() => Math.max(1, Math.round(porDia.value.length / 6)))
const colorDia = computed(() => (filtros.marca ? colorMarca(filtros.marca) : COLOR_SERIE))

const maxEstado = computed(() => Math.max(1, ...Object.values(props.resumen.pedidos_por_estado)))
</script>

<template>
  <!-- Barra de filtros, como un tablero de Power BI -->
  <div class="panel-tarjeta filtros-reporte">
    <div class="fila-filtros">
      <div class="grupo-filtro" role="group" aria-label="Medir en">
        <span class="rotulo">Medir en</span>
        <button type="button" :class="{ activo: medida === 'unidades' }" :aria-pressed="medida === 'unidades'" @click="medida = 'unidades'"><i class="fa-solid fa-shoe-prints"></i> Pares</button>
        <button type="button" :class="{ activo: medida === 'ingresos' }" :aria-pressed="medida === 'ingresos'" @click="medida = 'ingresos'"><i class="fa-solid fa-sack-dollar"></i> Dinero</button>
      </div>
      <div class="grupo-filtro" role="group" aria-label="Filtrar por marca">
        <span class="rotulo">Marca</span>
        <button type="button" :class="{ activo: filtros.marca === '' }" :aria-pressed="filtros.marca === ''" @click="poner('marca', '')">Todas</button>
        <button v-for="marca in marcas" :key="marca" type="button" :class="{ activo: filtros.marca === marca }" :aria-pressed="filtros.marca === marca" @click="poner('marca', filtros.marca === marca ? '' : marca)">
          <span class="punto" :style="{ background: colorMarca(marca) }"></span>{{ marca }}
        </button>
      </div>
    </div>
    <div class="fila-filtros activos">
      <template v-if="hayFiltros">
        <span class="rotulo">Filtrando por:</span>
        <template v-for="(valor, campo) in filtros" :key="campo">
          <button v-if="valor !== ''" type="button" class="chip" :aria-label="`Quitar filtro ${NOMBRES_FILTRO[campo]}`" @click="poner(campo, '')">
            {{ NOMBRES_FILTRO[campo] }}: <strong>{{ textoFiltro(campo, valor) }}</strong> <i class="fa-solid fa-xmark"></i>
          </button>
        </template>
        <button type="button" class="limpiar" @click="limpiar"><i class="fa-solid fa-filter-circle-xmark"></i> Quitar todos</button>
      </template>
      <p v-else class="texto-secundario"><i class="fa-solid fa-hand-pointer"></i> Haz clic en cualquier marca, barra o columna para filtrar todo el reporte por ese elemento.</p>
    </div>
  </div>

  <div class="kpis">
    <div class="panel-tarjeta kpi">
      <span class="texto-secundario">Dinero vendido{{ contexto }}</span>
      <strong>{{ formatearPrecio(kpi.ingresos) }}</strong>
      <span v-if="!hayFiltros" class="variacion" :class="{ sube: cambio > 0, baja: cambio < 0 }">
        <i v-if="cambio" class="fa-solid" :class="cambio > 0 ? 'fa-arrow-trend-up' : 'fa-arrow-trend-down'"></i>
        {{ textoVariacion(cambio) }}
      </span>
      <span v-else class="texto-secundario">{{ periodoTexto }}, con los filtros elegidos</span>
    </div>
    <div class="panel-tarjeta kpi">
      <span class="texto-secundario">Pares vendidos</span>
      <strong>{{ kpi.unidades.toLocaleString('es-CO') }}</strong>
      <span class="texto-secundario">zapatos que salieron de la tienda</span>
    </div>
    <div class="panel-tarjeta kpi">
      <span class="texto-secundario">Pedidos</span>
      <strong>{{ kpi.pedidos }}</strong>
      <span class="texto-secundario">compras distintas (sin cancelados)</span>
    </div>
    <div class="panel-tarjeta kpi">
      <span class="texto-secundario">Valor promedio por pedido</span>
      <strong>{{ formatearPrecio(kpi.ticket) }}</strong>
      <span class="texto-secundario">dinero vendido ÷ pedidos</span>
    </div>
  </div>

  <div class="dos-columnas">
    <div class="panel-tarjeta">
      <h3>{{ nombreMedida }} por marca</h3>
      <p class="subtitulo">Qué parte de las ventas aporta cada marca. Clic en una marca para ver solo sus ventas.</p>
      <GraficaDona :items="porMarca" :formato="formatoMedida" :centro="medida === 'ingresos' ? 'Total vendido' : 'Total pares'" :seleccionado="filtros.marca" clicable @seleccionar="poner('marca', $event)" />
    </div>

    <div class="panel-tarjeta">
      <h3>{{ nombreMedida }} por día{{ contexto }}</h3>
      <p class="subtitulo">Cada columna es un día del periodo. Clic en un día para ver qué se vendió ese día.</p>
      <GraficaColumnas
        :datos="porDia"
        :series="[{ clave: 'valor', texto: nombreMedida, color: colorDia }]"
        :formato="formatoMedida"
        :etiquetas-cada="etiquetasCada"
        :seleccionado="filtros.dia"
        clicable
        @seleccionar="poner('dia', $event)"
      />
    </div>

    <div class="panel-tarjeta">
      <h3>Modelos vendidos{{ contexto }}</h3>
      <p class="subtitulo">Los modelos ordenados de más a menos vendido; el color indica la marca.</p>
      <GraficaBarras :items="porProducto" :formato="formatoMedida" :seleccionado="filtros.producto" :limite="8" clicable @seleccionar="poner('producto', $event)" />
    </div>

    <div class="panel-tarjeta">
      <h3>{{ nombreMedida }} por talla{{ contexto }}</h3>
      <p class="subtitulo">Qué tallas se venden más: útil para saber cuáles pedir al proveedor.</p>
      <GraficaColumnas
        :datos="porTalla"
        :series="[{ clave: 'valor', texto: nombreMedida, color: COLOR_SERIE }]"
        :formato="formatoMedida"
        :seleccionado="filtros.talla"
        clicable
        @seleccionar="poner('talla', $event)"
      />
    </div>

    <div class="panel-tarjeta">
      <h3>{{ nombreMedida }} por color{{ contexto }}</h3>
      <p class="subtitulo">Los colores preferidos por los clientes.</p>
      <GraficaBarras :items="porColor" :formato="formatoMedida" :seleccionado="filtros.color" :limite="8" clicable @seleccionar="poner('color', $event)" />
    </div>

    <div class="panel-tarjeta">
      <h3>{{ nombreMedida }} por ciudad{{ contexto }}</h3>
      <p class="subtitulo">A qué ciudades se enviaron los pedidos.</p>
      <GraficaBarras :items="porCiudad" :formato="formatoMedida" :seleccionado="filtros.ciudad" :limite="8" clicable @seleccionar="poner('ciudad', $event)" />
    </div>
  </div>

  <div class="panel-tarjeta">
    <h3>Pedidos por estado</h3>
    <p class="subtitulo">En qué paso está cada pedido de la tienda (todos los pedidos, no se filtra).</p>
    <ul class="barras-h estados">
      <li v-for="(cantidad, estado) in resumen.pedidos_por_estado" :key="estado">
        <EstadoPedido :estado="estado" />
        <div class="pista"><div class="relleno" :style="{ width: `${(cantidad / maxEstado) * 100}%` }"></div></div>
        <span class="valor"><strong>{{ cantidad }}</strong></span>
      </li>
    </ul>
  </div>
</template>
