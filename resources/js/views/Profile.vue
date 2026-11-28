<template>
  <div style="max-width: 560px">
    <div class="page-header"><h1>Mi perfil</h1></div>
    <v-card class="pa-6">
      <v-text-field v-model="form.name" label="Nombre" :error-messages="errors.name" />
      <v-text-field v-model="form.email" label="Correo electrónico" type="email" :error-messages="errors.email" />
      <v-divider class="my-4" />
      <div class="stat-label mb-3">Cambiar contraseña (opcional)</div>
      <v-text-field v-model="form.current_password" label="Contraseña actual" type="password" :error-messages="errors.current_password" />
      <v-text-field v-model="form.password" label="Nueva contraseña" type="password" :error-messages="errors.password" />
      <v-text-field v-model="form.password_confirmation" label="Confirmar nueva contraseña" type="password" />
      <v-btn color="primary" variant="flat" :loading="saving" @click="save">Guardar cambios</v-btn>
    </v-card>
  </div>
</template>

<script setup>
import { ref } from 'vue';
import api, { errorMessage, fieldErrors, toast } from '@/api';
import { useAuthStore } from '@/stores/auth';

const auth = useAuthStore();
const form = ref({ name: auth.user?.name, email: auth.user?.email, current_password: '', password: '', password_confirmation: '' });
const errors = ref({});
const saving = ref(false);

async function save() {
  saving.value = true;
  errors.value = {};
  try {
    auth.user = (await api.put('/me', form.value)).data;
    Object.assign(form.value, { current_password: '', password: '', password_confirmation: '' });
    toast('Perfil actualizado');
  } catch (e) {
    errors.value = fieldErrors(e);
    toast(errorMessage(e), 'error');
  } finally {
    saving.value = false;
  }
}
</script>
