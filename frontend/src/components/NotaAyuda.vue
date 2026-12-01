<script setup>
// Recuadro de ayuda: explica en lenguaje sencillo qué muestra una sección del panel.
defineProps({
  titulo: { type: String, default: '¿Qué muestra esta sección?' },
})
</script>

<template>
  <aside class="nota-ayuda">
    <i class="fa-solid fa-circle-info" aria-hidden="true"></i>
    <div>
      <strong>{{ titulo }}</strong>
      <p><slot /></p>
    </div>
  </aside>
</template>

<style scoped>
.nota-ayuda {
  display: grid;
  grid-template-columns: 20px minmax(0, 1fr);
  gap: 10px;
  margin-bottom: 16px;
  padding: 12px 14px;
  font-size: .9rem;
  line-height: 1.5;
  color: #3b2a1e;
  background: #fff8f2;
  border: 1px solid #f3dcc8;
  border-left: 4px solid #c9672e;
  border-radius: 8px;
}

.nota-ayuda i {
  margin-top: 3px;
  color: #a8521f;
}

.nota-ayuda strong {
  display: block;
  margin-bottom: 2px;
}
</style>
