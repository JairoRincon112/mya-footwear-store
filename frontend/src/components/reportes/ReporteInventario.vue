<script setup>
// Reportes › Inventario: existencias, valor y alertas de reposición.
// Clic en una marca (dona o botones) filtra las demás gráficas y la tabla por esa marca.
// Los estilos son los de ReportesAdmin (.reportes).
import { computed, ref } from 'vue'
import GraficaBarras from '@/components/graficas/GraficaBarras.vue'
import GraficaColumnas from '@/components/graficas/GraficaColumnas.vue'
import GraficaDona from '@/components/graficas/GraficaDona.vue'
import { formatearPrecio } from '@/utils/formato'
import { COLORES_ESTADO, colorMarca } from '@/utils/graficas'

const props = defineProps({
  resumen: { type: Object, required: true },
})

const marca = ref('')
const inventario = computed(() => props.resumen.inventario)
const pares = (v) => `${v.toLocaleString('es-CO')} pares`
const tallas = (v) => `${v} ${v === 1 ? 'talla/color' : 'tallas/colores'}`

const marcasVisibles = computed(() => inventario.value.por_marca.filter((m) => !marca.value || m.marca === marca.value))
const kpi = computed(() => {
  const suma = (campo) => marcasVisibles.value.reduce((total, m) => total + m[campo], 0)
  return { unidades: suma('unidades'), valor: suma('valor'), variantes: suma('variantes'), bajo: suma('bajo_stock'), agotadas: suma('agotadas') }
})

const porMarca = computed(() => inventario.value.por_marca.map((m) => ({
  clave: m.marca,
  etiqueta: m.marca,
  valor: m.unidades,
  color: colorMarca(m.marca),
  detalle: `${m.productos} productos · ${formatearPrecio(m.valor)}`,
})))

/** Estado de las combinaciones talla/color de cada marca: con stock, por agotarse y agotadas. */
const estadoPorMarca = computed(() => marcasVisibles.value.map((m) => ({
  clave: m.marca,
  etiqueta: m.marca,
  bien: m.variantes - m.bajo_stock - m.agotadas,
  bajo: m.bajo_stock,
  agotado: m.agotadas,
})))
const SERIES_ESTADO = [
  { clave: 'bien', texto: 'Con stock', color: COLORES_ESTADO.bien },
  { clave: 'bajo', texto: `Por agotarse (≤ ${props.resumen.inventario.umbral})`, color: COLORES_ESTADO.atencion },
  { clave: 'agotado', texto: 'Agotado', color: COLORES_ESTADO.grave },
]

const porProducto = computed(() => inventario.value.por_producto
  .filter((p) => !marca.value || p.marca === marca.value)
  .map((p) => ({
    clave: p.slug,
    etiqueta: p.producto,
    valor: p.unidades,
    color: colorMarca(p.marca),
    detalle: `${p.marca}${p.agotadas ? ` · ${p.agotadas} agotadas` : ''}${p.bajo_stock ? ` · ${p.bajo_stock} por agotarse` : ''}`,
  })))

const porReponer = computed(() => inventario.value.por_producto
  .filter((p) => (!marca.value || p.marca === marca.value) && (p.agotadas + p.bajo_stock) > 0)
  .map((p) => ({ clave: p.slug, etiqueta: p.producto, valor: p.agotadas + p.bajo_stock, color: colorMarca(p.marca), detalle: `${p.agotadas} agotadas · ${p.bajo_stock} por agotarse` }))
  .sort((a, b) => b.valor - a.valor))
</script>

<template>
  <div class="panel-tarjeta filtros-reporte">
    <div class="fila-filtros">
      <div class="grupo-filtro" role="group" aria-label="Filtrar por marca">
        <span class="rotulo">Marca</span>
        <button type="button" :class="{ activo: marca === '' }" :aria-pressed="marca === ''" @click="marca = ''">Todas</button>
        <button v-for="m in inventario.por_marca" :key="m.marca" type="button" :class="{ activo: marca === m.marca }" :aria-pressed="marca === m.marca" @click="marca = marca === m.marca ? '' : m.marca">
          <span class="punto" :style="{ background: colorMarca(m.marca) }"></span>{{ m.marca }}
        </button>
      </div>
      <p class="texto-secundario"><i class="fa-solid fa-hand-pointer"></i> También puedes hacer clic en una marca de la dona.</p>
    </div>
  </div>

  <div class="kpis">
    <div class="panel-tarjeta kpi">
      <span class="texto-secundario">Pares disponibles{{ marca ? ` · ${marca}` : '' }}</span>
      <strong>{{ kpi.unidades.toLocaleString('es-CO') }}</strong>
      <span class="texto-secundario">en {{ kpi.variantes }} combinaciones de talla y color</span>
    </div>
    <div class="panel-tarjeta kpi">
      <span class="texto-secundario">Valor del inventario</span>
      <strong>{{ formatearPrecio(kpi.valor) }}</strong>
      <span class="texto-secundario">si se vendiera todo a precio normal</span>
    </div>
    <div class="panel-tarjeta kpi">
      <span class="texto-secundario">Por agotarse</span>
      <strong>{{ kpi.bajo }}</strong>
      <span class="texto-secundario">tallas o colores con {{ inventario.umbral }} unidades o menos</span>
    </div>
    <div class="panel-tarjeta kpi">
      <span class="texto-secundario">Agotados</span>
      <strong :class="{ rojo: kpi.agotadas }">{{ kpi.agotadas }}</strong>
      <span class="texto-secundario">tallas o colores sin unidades</span>
    </div>
  </div>

  <div class="dos-columnas">
    <div class="panel-tarjeta">
      <h3>Pares disponibles por marca</h3>
      <p class="subtitulo">Cómo se reparte el inventario entre las marcas. Clic en una marca para filtrar.</p>
      <GraficaDona :items="porMarca" :formato="pares" centro="Total pares" :seleccionado="marca" clicable @seleccionar="marca = $event" />
    </div>

    <div class="panel-tarjeta">
      <h3>Estado de las tallas y colores{{ marca ? ` · ${marca}` : '' }}</h3>
      <p class="subtitulo">Cada columna es una marca: verde con stock, amarillo por agotarse y rojo agotado.</p>
      <GraficaColumnas :datos="estadoPorMarca" :series="SERIES_ESTADO" :formato="tallas" :alto="190" />
    </div>

    <div class="panel-tarjeta">
      <h3>Pares disponibles por modelo{{ marca ? ` · ${marca}` : '' }}</h3>
      <p class="subtitulo">Los modelos con más unidades en bodega; el color indica la marca.</p>
      <GraficaBarras :items="porProducto" :formato="pares" :limite="10" />
    </div>

    <div class="panel-tarjeta">
      <h3>Modelos que necesitan reposición{{ marca ? ` · ${marca}` : '' }}</h3>
      <p class="subtitulo">Cuántas tallas o colores de cada modelo están agotados o por agotarse.</p>
      <GraficaBarras :items="porReponer" :formato="tallas" :limite="10" />
      <RouterLink :to="{ name: 'panel-inventario', query: { bajo_stock: '1' } }" class="ver-mas">Ver las tallas por reponer <i class="fa-solid fa-arrow-right"></i></RouterLink>
    </div>
  </div>
</template>
