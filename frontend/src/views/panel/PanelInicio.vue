<script setup>
// Resumen del panel: el estado de la tienda en una sola pantalla, dividido en
// tareas del día y cuatro bloques (ventas, cartera, inventario y trazabilidad).
// Cada número va con una frase que explica qué significa y qué hacer con él.
import { computed, onMounted, ref } from 'vue'
import BitacoraTrazabilidad from '@/components/BitacoraTrazabilidad.vue'
import adminService from '@/services/adminService'
import { useAuthStore } from '@/stores/auth'
import { formatearPrecio } from '@/utils/formato'
import { CATEGORIAS_TRAZA, SECCIONES_REPORTE, porcentaje, textoVariacion, variacion } from '@/utils/reportes'

const auth = useAuthStore()
const resumen = ref(null)
const error = ref('')

const hoy = new Intl.DateTimeFormat('es-CO', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' }).format(new Date())
const mes = new Intl.DateTimeFormat('es-CO', { month: 'long' }).format(new Date())

onMounted(async () => {
  try {
    resumen.value = await adminService.resumen(30)
  } catch (e) {
    error.value = e.message
  }
})

const plural = (n, uno, varios) => `${n} ${n === 1 ? uno : varios}`

/** Tareas del día con color de semáforo: verde = al día, amarillo = revisar, rojo = urgente. */
const tareas = computed(() => {
  const r = resumen.value
  if (!r) return []
  const vencidas = r.cartera.antiguedad.vencida.pedidos
  return [
    {
      icono: 'fa-clock',
      cantidad: r.pedidos_por_estado.pendiente,
      texto: `${plural(r.pedidos_por_estado.pendiente, 'pedido espera', 'pedidos esperan')} el pago del cliente`,
      ayuda: vencidas ? `${plural(vencidas, 'lleva', 'llevan')} más de 7 días: escríbele al cliente o cancélalo para liberar las unidades.` : 'Todavía están dentro del tiempo normal de pago.',
      semaforo: vencidas ? 'sem-rojo' : 'sem-amarillo',
      ruta: { name: 'panel-pedidos', query: { estado: 'pendiente' } },
      boton: 'Ver pedidos',
    },
    {
      icono: 'fa-truck-fast',
      cantidad: r.pedidos_por_estado.pagado,
      texto: `${plural(r.pedidos_por_estado.pagado, 'pedido pagado está', 'pedidos pagados están')} por despachar`,
      ayuda: 'El cliente ya pagó: hay que empacar y enviar.',
      semaforo: 'sem-azul',
      ruta: { name: 'panel-pedidos', query: { estado: 'pagado' } },
      boton: 'Ver pedidos',
    },
    {
      icono: 'fa-triangle-exclamation',
      cantidad: r.inventario.agotadas + r.inventario.bajo_stock,
      texto: `${plural(r.inventario.agotadas, 'talla o color agotado', 'tallas o colores agotados')} y ${r.inventario.bajo_stock} por agotarse`,
      ayuda: `«Por agotarse» = quedan ${r.inventario.umbral} unidades o menos. Conviene pedir más al proveedor.`,
      semaforo: r.inventario.agotadas ? 'sem-rojo' : 'sem-amarillo',
      ruta: { name: 'panel-inventario', query: { bajo_stock: '1' } },
      boton: 'Ver inventario',
    },
    {
      icono: 'fa-rotate-left',
      cantidad: r.devoluciones_por_revisar,
      texto: `${plural(r.devoluciones_por_revisar, 'devolución', 'devoluciones')} por atender`,
      ayuda: 'Solicitudes nuevas para aprobar o rechazar, o aprobadas esperando el producto.',
      semaforo: 'sem-amarillo',
      ruta: { name: 'panel-devoluciones' },
      boton: 'Ver devoluciones',
    },
    {
      icono: 'fa-envelope',
      cantidad: r.mensajes_no_leidos,
      texto: `${plural(r.mensajes_no_leidos, 'mensaje', 'mensajes')} de contacto sin leer`,
      ayuda: 'Preguntas que llegaron desde la página de Contacto.',
      semaforo: 'sem-azul',
      ruta: { name: 'panel-mensajes' },
      boton: 'Ver mensajes',
    },
  ].map((t) => (t.cantidad === 0 ? { ...t, semaforo: 'sem-verde', ayuda: 'Al día: no hay nada pendiente.' } : t))
})

const ventas = computed(() => {
  const r = resumen.value
  return {
    ticket: r.ventas_mes.pedidos ? r.ventas_mes.total / r.ventas_mes.pedidos : 0,
    cambio: textoVariacion(variacion(r.ventas_periodo.total, r.ventas_periodo_anterior.total)),
    marca: r.ventas_por_marca.find((m) => m.ingresos > 0),
  }
})

const cartera = computed(() => {
  const c = resumen.value.cartera
  const total = c.cobrado.total + c.por_cobrar.total + c.cancelado.total
  return {
    ...c,
    partes: [
      { clave: 'cobrado', texto: 'Cobrado', valor: c.cobrado.total, ancho: porcentaje(c.cobrado.total, total) },
      { clave: 'por-cobrar', texto: 'Por cobrar', valor: c.por_cobrar.total, ancho: porcentaje(c.por_cobrar.total, total) },
      { clave: 'anulado', texto: 'Anulado', valor: c.cancelado.total, ancho: porcentaje(c.cancelado.total, total) },
    ],
  }
})

const totalTraza = computed(() => Object.values(resumen.value.trazabilidad.por_categoria).reduce((a, b) => a + b, 0))
</script>

<template>
  <section class="resumen">
    <div class="panel-encabezado">
      <div>
        <h2>Hola, {{ auth.usuario?.nombre }}</h2>
        <p class="texto-secundario">Así está la tienda hoy, {{ hoy }}.</p>
      </div>
      <RouterLink :to="{ name: 'panel-reportes' }" class="boton boton-secundario"><i class="fa-solid fa-chart-column"></i> Reportes completos</RouterLink>
    </div>

    <p v-if="error" class="alerta alerta-error">{{ error }}</p>
    <p v-else-if="!resumen" class="cargando"><i class="fa-solid fa-spinner fa-spin"></i>Cargando resumen...</p>

    <template v-else>
      <details class="guia panel-tarjeta">
        <summary><i class="fa-solid fa-book-open"></i> ¿Cómo leer este resumen?</summary>
        <div class="guia-cuerpo">
          <p>La pantalla está dividida en tres partes:</p>
          <ol>
            <li><strong>Tareas de hoy:</strong> lo que alguien del equipo debe atender. Cada tarea tiene un botón que lleva a la pantalla donde se resuelve.</li>
            <li><strong>La tienda por secciones:</strong> cuatro bloques con los números clave de ventas, cartera (el dinero), inventario y trazabilidad (el historial).</li>
            <li><strong>Actividad reciente:</strong> los últimos movimientos registrados, con quién los hizo.</li>
          </ol>
          <p class="leyenda">
            Colores:
            <span class="punto sem-verde"></span> al día
            <span class="punto sem-amarillo"></span> revisar pronto
            <span class="punto sem-azul"></span> trabajo normal por hacer
            <span class="punto sem-rojo"></span> atender ya
          </p>
        </div>
      </details>

      <!-- 1. Tareas de hoy -->
      <div class="panel-tarjeta">
        <h3><span class="numero-paso">1</span> Tareas de hoy</h3>
        <ul class="tareas">
          <li v-for="tarea in tareas" :key="tarea.icono" :class="tarea.semaforo">
            <span class="tarea-icono"><i class="fa-solid" :class="tarea.icono" aria-hidden="true"></i></span>
            <div>
              <strong>{{ tarea.texto }}</strong>
              <span class="texto-secundario">{{ tarea.ayuda }}</span>
            </div>
            <RouterLink :to="tarea.ruta" class="boton boton-secundario boton-pequeno">{{ tarea.boton }}</RouterLink>
          </li>
        </ul>
      </div>

      <!-- 2. La tienda por secciones -->
      <h3 class="titulo-bloque"><span class="numero-paso">2</span> La tienda por secciones</h3>
      <div class="segmentos">
        <!-- Ventas -->
        <article class="panel-tarjeta segmento">
          <header><i class="fa-solid" :class="SECCIONES_REPORTE.ventas.icono"></i> Ventas</header>
          <p class="etiqueta-dato">Vendido en {{ mes }}</p>
          <strong class="cifra">{{ formatearPrecio(resumen.ventas_mes.total) }}</strong>
          <ul class="datos">
            <li><span>Pedidos del mes</span><strong>{{ resumen.ventas_mes.pedidos }}</strong></li>
            <li><span>Valor promedio por pedido</span><strong>{{ formatearPrecio(ventas.ticket) }}</strong></li>
            <li v-if="ventas.marca"><span>Marca que más vende (30 días)</span><strong>{{ ventas.marca.marca }}</strong></li>
          </ul>
          <p class="explicacion">En los últimos 30 días se vendieron {{ formatearPrecio(resumen.ventas_periodo.total) }}. {{ ventas.cambio }}</p>
          <RouterLink :to="{ name: 'panel-reportes', query: { seccion: 'ventas' } }" class="ver-mas">Ver reporte de ventas <i class="fa-solid fa-arrow-right"></i></RouterLink>
        </article>

        <!-- Cartera -->
        <article class="panel-tarjeta segmento">
          <header><i class="fa-solid" :class="SECCIONES_REPORTE.cartera.icono"></i> Cartera</header>
          <p class="etiqueta-dato">Dinero por cobrar</p>
          <strong class="cifra">{{ formatearPrecio(cartera.por_cobrar.total) }}</strong>
          <div class="barra-cartera" role="img" :aria-label="`Cobrado ${formatearPrecio(cartera.cobrado.total)}, por cobrar ${formatearPrecio(cartera.por_cobrar.total)}, anulado ${formatearPrecio(cartera.cancelado.total)}`">
            <span v-for="parte in cartera.partes" :key="parte.clave" :class="parte.clave" :style="{ width: `${parte.ancho}%` }"></span>
          </div>
          <ul class="datos">
            <li v-for="parte in cartera.partes" :key="parte.clave"><span><i class="cuadro" :class="parte.clave"></i>{{ parte.texto }}</span><strong>{{ formatearPrecio(parte.valor) }}</strong></li>
          </ul>
          <p class="explicacion">
            Se ha cobrado el {{ cartera.porcentaje_cobrado.toLocaleString('es-CO') }} % de lo vendido.
            {{ plural(cartera.por_cobrar.pedidos, 'pedido sigue', 'pedidos siguen') }} sin pagar<template v-if="cartera.antiguedad.vencida.pedidos">, {{ cartera.antiguedad.vencida.pedidos }} con más de 7 días</template>.
          </p>
          <RouterLink :to="{ name: 'panel-reportes', query: { seccion: 'cartera' } }" class="ver-mas">Ver reporte de cartera <i class="fa-solid fa-arrow-right"></i></RouterLink>
        </article>

        <!-- Inventario -->
        <article class="panel-tarjeta segmento">
          <header><i class="fa-solid" :class="SECCIONES_REPORTE.inventario.icono"></i> Inventario</header>
          <p class="etiqueta-dato">Pares disponibles</p>
          <strong class="cifra">{{ resumen.inventario.unidades.toLocaleString('es-CO') }}</strong>
          <ul class="datos">
            <li><span>Valor a precio de venta</span><strong>{{ formatearPrecio(resumen.inventario.valor) }}</strong></li>
            <li><span>Productos en la tienda</span><strong>{{ resumen.productos_activos }}</strong></li>
            <li><span>Tallas o colores agotados</span><strong :class="{ alerta: resumen.inventario.agotadas }">{{ resumen.inventario.agotadas }}</strong></li>
            <li><span>Por agotarse (≤ {{ resumen.inventario.umbral }} und.)</span><strong>{{ resumen.inventario.bajo_stock }}</strong></li>
          </ul>
          <RouterLink :to="{ name: 'panel-reportes', query: { seccion: 'inventario' } }" class="ver-mas">Ver reporte de inventario <i class="fa-solid fa-arrow-right"></i></RouterLink>
        </article>

        <!-- Trazabilidad -->
        <article class="panel-tarjeta segmento">
          <header><i class="fa-solid" :class="SECCIONES_REPORTE.trazabilidad.icono"></i> Trazabilidad</header>
          <p class="etiqueta-dato">Registros de los últimos 30 días</p>
          <strong class="cifra">{{ totalTraza.toLocaleString('es-CO') }}</strong>
          <ul class="datos">
            <li v-for="(cantidad, clave) in resumen.trazabilidad.por_categoria" :key="clave">
              <span><i class="fa-solid" :class="CATEGORIAS_TRAZA[clave].icono"></i> {{ CATEGORIAS_TRAZA[clave].texto }}</span><strong>{{ cantidad }}</strong>
            </li>
          </ul>
          <p class="explicacion">Cada cambio queda guardado con la fecha, la persona que lo hizo y el pedido relacionado.</p>
          <RouterLink :to="{ name: 'panel-reportes', query: { seccion: 'trazabilidad' } }" class="ver-mas">Ver historial completo <i class="fa-solid fa-arrow-right"></i></RouterLink>
        </article>
      </div>

      <!-- 3. Actividad reciente -->
      <div class="panel-tarjeta">
        <h3><span class="numero-paso">3</span> Actividad reciente</h3>
        <p v-if="!resumen.trazabilidad.recientes.length" class="texto-secundario">Aún no hay actividad registrada.</p>
        <BitacoraTrazabilidad v-else :eventos="resumen.trazabilidad.recientes" compacta />
      </div>

      <div class="panel-tarjeta">
        <h3>Accesos rápidos</h3>
        <div class="accesos">
          <RouterLink :to="{ name: 'panel-pedidos' }" class="boton boton-secundario"><i class="fa-solid fa-receipt"></i> Pedidos</RouterLink>
          <RouterLink :to="{ name: 'panel-productos' }" class="boton boton-secundario"><i class="fa-solid fa-shoe-prints"></i> Productos</RouterLink>
          <RouterLink :to="{ name: 'panel-inventario' }" class="boton boton-secundario"><i class="fa-solid fa-boxes-stacked"></i> Inventario</RouterLink>
          <RouterLink v-if="auth.esAdmin" :to="{ name: 'panel-producto-nuevo' }" class="boton"><i class="fa-solid fa-plus"></i> Nuevo producto</RouterLink>
        </div>
      </div>
    </template>
  </section>
</template>

<style scoped>
.panel-encabezado p {
  margin-top: 2px;
  font-size: .92rem;
}

/* ---------- Guía ---------- */
.guia summary {
  display: flex;
  align-items: center;
  gap: 10px;
  font-weight: 600;
  color: #a8521f;
  cursor: pointer;
}

.guia-cuerpo {
  display: grid;
  gap: 8px;
  margin-top: 12px;
  font-size: .92rem;
  line-height: 1.55;
}

.guia-cuerpo ol {
  display: grid;
  gap: 4px;
  padding-left: 20px;
  list-style: decimal;
}

.leyenda {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 6px 10px;
}

.punto {
  display: inline-block;
  width: 12px;
  height: 12px;
  background: var(--color);
  border-radius: 50%;
}

.numero-paso {
  display: inline-grid;
  place-items: center;
  width: 26px;
  height: 26px;
  margin-right: 6px;
  font-size: .85rem;
  color: #fff;
  background: #1d2430;
  border-radius: 50%;
}

.titulo-bloque {
  margin: 6px 0 12px;
  font-size: 1.1rem;
}

/* ---------- Tareas ---------- */
.tareas {
  display: grid;
  gap: 8px;
}

.tareas li {
  display: grid;
  grid-template-columns: 38px minmax(0, 1fr) auto;
  gap: 12px;
  align-items: center;
  padding: 10px 12px;
  background: var(--fondo);
  border-left: 4px solid var(--color);
  border-radius: 8px;
}

.tareas li div {
  display: grid;
  gap: 2px;
}

.tarea-icono {
  display: grid;
  place-items: center;
  width: 38px;
  height: 38px;
  color: #fff;
  background: var(--color);
  border-radius: 50%;
}

/* ---------- Segmentos ---------- */
.segmentos {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 16px;
  margin-bottom: 16px;
}

@media (max-width: 900px) {
  .segmentos {
    grid-template-columns: minmax(0, 1fr);
  }
}

.segmento {
  display: flex;
  flex-direction: column;
  gap: 8px;
  margin-bottom: 0;
}

.segmento header {
  display: flex;
  align-items: center;
  gap: 8px;
  padding-bottom: 10px;
  font-weight: 700;
  border-bottom: 1px solid #eee;
}

.segmento header i {
  display: grid;
  place-items: center;
  width: 30px;
  height: 30px;
  color: #a8521f;
  background: #fff3eb;
  border-radius: 8px;
}

.etiqueta-dato {
  font-size: .85rem;
  color: var(--texto-secundario);
}

.cifra {
  font-size: 1.7rem;
  line-height: 1.1;
  font-variant-numeric: tabular-nums;
}

.datos {
  display: grid;
  gap: 6px;
  font-size: .88rem;
}

.datos li {
  display: flex;
  justify-content: space-between;
  gap: 10px;
  padding-bottom: 6px;
  border-bottom: 1px dashed #ececec;
}

.datos li span {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  color: #3d434d;
}

.datos strong {
  font-variant-numeric: tabular-nums;
}

.datos strong.alerta {
  color: #c62828;
}

.explicacion {
  font-size: .86rem;
  line-height: 1.5;
  color: #3d434d;
}

.ver-mas {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  margin-top: auto;
  padding-top: 6px;
  font-size: .9rem;
  font-weight: 600;
  color: #a8521f;
}

.ver-mas:hover {
  text-decoration: underline;
}

/* Barra de cartera: cobrado / por cobrar / anulado */
.barra-cartera {
  display: flex;
  height: 12px;
  overflow: hidden;
  background: #f1f1f1;
  border-radius: 6px;
}

.cobrado { background: #1e8e3e; }
.por-cobrar { background: #e0a100; }
.anulado { background: #c9c9c9; }

.cuadro {
  display: inline-block;
  width: 10px;
  height: 10px;
  border-radius: 2px;
}

.accesos {
  display: flex;
  flex-wrap: wrap;
  gap: 10px;
}

@media (max-width: 600px) {
  .tareas li {
    grid-template-columns: 38px minmax(0, 1fr);
  }

  .tareas li .boton {
    grid-column: 2;
    justify-self: start;
  }
}
</style>
