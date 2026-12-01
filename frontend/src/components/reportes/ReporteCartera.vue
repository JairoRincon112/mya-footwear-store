<script setup>
// Reportes › Cartera: cobrado, por cobrar (y hace cuánto), anulado, pagos y devoluciones.
// Los colores son de ESTADO (verde = bien, amarillo = atención, rojo = grave, gris = anulado),
// nunca de marca, y siempre van con su nombre y valor en texto.
// Los estilos son los de ReportesAdmin (.reportes).
import { computed } from 'vue'
import GraficaBarras from '@/components/graficas/GraficaBarras.vue'
import GraficaColumnas from '@/components/graficas/GraficaColumnas.vue'
import GraficaDona from '@/components/graficas/GraficaDona.vue'
import { formatearFecha, formatearPrecio } from '@/utils/formato'
import { COLORES_ESTADO } from '@/utils/graficas'
import { ANTIGUEDAD_CARTERA, ESTADOS_PAGO } from '@/utils/reportes'

const props = defineProps({
  resumen: { type: Object, required: true },
})

const COLOR_SEMAFORO = { 'sem-verde': COLORES_ESTADO.bien, 'sem-amarillo': COLORES_ESTADO.atencion, 'sem-rojo': COLORES_ESTADO.grave, 'sem-neutro': COLORES_ESTADO.neutro }

const cartera = computed(() => props.resumen.cartera)

const composicion = computed(() => [
  { clave: 'cobrado', etiqueta: 'Cobrado', valor: cartera.value.cobrado.total, color: COLORES_ESTADO.bien, detalle: `${cartera.value.cobrado.pedidos} pedidos pagados, en tránsito o entregados` },
  { clave: 'por-cobrar', etiqueta: 'Por cobrar', valor: cartera.value.por_cobrar.total, color: COLORES_ESTADO.atencion, detalle: `${cartera.value.por_cobrar.pedidos} pedidos que el cliente aún no paga` },
  { clave: 'anulado', etiqueta: 'Anulado', valor: cartera.value.cancelado.total, color: COLORES_ESTADO.neutro, detalle: `${cartera.value.cancelado.pedidos} pedidos cancelados` },
])

const antiguedad = computed(() => Object.entries(ANTIGUEDAD_CARTERA).map(([clave, info]) => ({
  clave,
  etiqueta: info.texto,
  valor: cartera.value.antiguedad[clave].total,
  color: COLOR_SEMAFORO[info.semaforo],
  detalle: `${cartera.value.antiguedad[clave].pedidos} pedidos`,
})))

const pagos = computed(() => cartera.value.pagos.map((pago) => ({
  clave: pago.estado,
  etiqueta: ESTADOS_PAGO[pago.estado]?.texto ?? pago.estado,
  valor: pago.intentos,
  color: COLOR_SEMAFORO[ESTADOS_PAGO[pago.estado]?.semaforo] ?? COLORES_ESTADO.neutro,
  detalle: `${ESTADOS_PAGO[pago.estado]?.ayuda ?? ''} (${formatearPrecio(pago.monto)})`,
})))
const intentos = computed(() => cartera.value.pagos.reduce((suma, p) => suma + p.intentos, 0))

const formatoIntentos = (v) => `${v} ${v === 1 ? 'intento' : 'intentos'}`
</script>

<template>
  <div class="kpis">
    <div v-for="parte in composicion" :key="parte.clave" class="panel-tarjeta kpi">
      <span class="texto-secundario"><i class="cuadro" :style="{ background: parte.color }"></i> {{ parte.etiqueta }}</span>
      <strong>{{ formatearPrecio(parte.valor) }}</strong>
      <span class="texto-secundario">{{ parte.detalle }}</span>
    </div>
    <div class="panel-tarjeta kpi">
      <span class="texto-secundario">Porcentaje cobrado</span>
      <strong>{{ cartera.porcentaje_cobrado.toLocaleString('es-CO') }} %</strong>
      <span class="texto-secundario">de lo vendido ya entró a la tienda (sin contar lo anulado)</span>
    </div>
  </div>

  <div class="dos-columnas">
    <div class="panel-tarjeta">
      <h3>Composición de la cartera</h3>
      <p class="subtitulo">De todo el dinero de los pedidos registrados, cuánto se cobró, cuánto falta y cuánto se anuló.</p>
      <GraficaDona :items="composicion" :formato="formatearPrecio" centro="Total pedidos" />
    </div>

    <div class="panel-tarjeta">
      <h3>¿Hace cuánto está por cobrar?</h3>
      <p class="subtitulo">El dinero sin pagar, según los días que lleva esperando. Lo rojo probablemente ya no se pagará.</p>
      <GraficaColumnas :datos="antiguedad" :series="[{ clave: 'valor', texto: 'Por cobrar', color: COLORES_ESTADO.atencion }]" :formato="formatearPrecio" :alto="170" />
      <ul class="consejos">
        <li v-for="(info, clave) in ANTIGUEDAD_CARTERA" :key="clave"><strong>{{ info.texto }}:</strong> {{ info.ayuda }}</li>
      </ul>
    </div>

    <div class="panel-tarjeta">
      <h3>Intentos de pago en línea (Wompi)</h3>
      <p class="subtitulo">Cada vez que un cliente intenta pagar queda un registro: {{ intentos }} intentos en total.</p>
      <GraficaBarras :items="pagos" :formato="formatoIntentos" />
    </div>

    <div class="panel-tarjeta">
      <h3>Devoluciones</h3>
      <p class="subtitulo">Dinero y unidades que regresan a la tienda por devoluciones.</p>
      <ul class="datos">
        <li><span>Devoluciones en proceso</span><strong>{{ cartera.devoluciones.en_proceso }}</strong></li>
        <li><span>Pares recibidos de vuelta</span><strong>{{ cartera.devoluciones.unidades_recibidas }}</strong></li>
        <li><span>Valor de lo devuelto</span><strong>{{ formatearPrecio(cartera.devoluciones.valor_recibido) }}</strong></li>
      </ul>
      <RouterLink :to="{ name: 'panel-devoluciones' }" class="ver-mas">Ir a devoluciones <i class="fa-solid fa-arrow-right"></i></RouterLink>
    </div>
  </div>

  <div class="panel-tarjeta">
    <h3>Pedidos sin pagar más antiguos</h3>
    <p class="subtitulo">Empieza por estos: son los que más tiempo llevan esperando. Clic en el número para abrir el pedido.</p>
    <p v-if="!cartera.pendientes.length" class="texto-secundario">No hay pedidos por cobrar. ¡Todo al día!</p>
    <div v-else class="tabla-contenedor">
      <table class="tabla">
        <thead>
          <tr><th>Pedido</th><th>Cliente</th><th>Ciudad</th><th>Fecha</th><th class="numero">Valor</th><th class="numero">Días esperando</th></tr>
        </thead>
        <tbody>
          <tr v-for="pedido in cartera.pendientes" :key="pedido.id">
            <td><RouterLink :to="{ name: 'panel-pedido', params: { id: pedido.id } }" class="enlace">#{{ pedido.id }}</RouterLink></td>
            <td>{{ pedido.cliente }}</td>
            <td>{{ pedido.ciudad }}</td>
            <td>{{ formatearFecha(pedido.creado_en) }}</td>
            <td class="numero">{{ formatearPrecio(pedido.total) }}</td>
            <td class="numero"><strong :class="{ rojo: pedido.dias > 7 }">{{ pedido.dias }}</strong></td>
          </tr>
        </tbody>
      </table>
    </div>
  </div>
</template>
