<template>
  <v-card class="pa-4 mb-4">
    <div class="d-flex align-center mb-3">
      <v-icon icon="mdi-map-marker-path" color="primary" class="mr-2" /><span class="font-weight-medium">{{ title }}</span>
      <v-spacer />
      <v-btn size="small" variant="text" @click="emit('hide')">Ocultar</v-btn>
    </div>
    <v-row dense>
      <v-col v-for="(g, k) in steps" :key="g.title" cols="12" sm="6" :lg="12 / Math.min(4, steps.length)">
        <div class="guide-step h-100" :class="{ 'guide-next': k === next, 'guide-done': g.done }">
          <div class="d-flex align-center mb-1">
            <span class="guide-dot"><v-icon v-if="g.done" icon="mdi-check" size="14" /><template v-else>{{ k + 1 }}</template></span>
            <span class="font-weight-medium">{{ g.title }}</span>
          </div>
          <div class="text-caption text-medium-emphasis mb-2">{{ g.text }}</div>
          <v-btn v-if="g.action && k === next" size="small" color="primary" variant="flat" :loading="g.loading" @click="g.action">{{ g.actionLabel }}</v-btn>
          <div v-else-if="g.status" class="text-caption" :class="g.done ? 'text-success' : ''">{{ g.status }}</div>
        </div>
      </v-col>
    </v-row>
  </v-card>
</template>

<script setup>
import { computed } from 'vue';

/** Guía de pasos: cada paso { title, text, done, status, action, actionLabel, loading }. Resalta el primero sin hacer. */
const props = defineProps({
  title: { type: String, required: true },
  steps: { type: Array, required: true },
});
const emit = defineEmits(['hide']);
const next = computed(() => props.steps.findIndex((g) => !g.done));
</script>

<style scoped>
.guide-step {
  border: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
  border-radius: 12px;
  padding: 12px;
}
.guide-next { border-color: rgb(var(--v-theme-primary)); background: rgba(var(--v-theme-primary), 0.06); }
.guide-done { opacity: 0.75; }
.guide-dot {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  width: 24px;
  height: 24px;
  border-radius: 50%;
  margin-right: 8px;
  font-size: 12px;
  font-weight: 600;
  border: 2px solid rgba(var(--v-theme-on-surface), 0.3);
}
.guide-next .guide-dot { background: rgb(var(--v-theme-primary)); border-color: rgb(var(--v-theme-primary)); color: rgb(var(--v-theme-on-primary)); }
.guide-done .guide-dot { background: rgb(var(--v-theme-success)); border-color: rgb(var(--v-theme-success)); color: #fff; }
</style>
