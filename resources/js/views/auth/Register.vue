<template>
  <AuthShell>
    <h2 class="text-h5 font-weight-bold mb-1">Crear cuenta</h2>
    <p class="text-medium-emphasis mb-6">Te creamos categorías y una cuenta de efectivo para empezar.</p>
    <v-form @submit.prevent="submit">
      <v-text-field v-model="form.name" label="Nombre" prepend-inner-icon="mdi-account-outline" :error-messages="errors.name" autofocus />
      <v-text-field v-model="form.email" label="Correo electrónico" type="email" prepend-inner-icon="mdi-email-outline" :error-messages="errors.email" />
      <v-text-field v-model="form.password" label="Contraseña" type="password" prepend-inner-icon="mdi-lock-outline" hint="Mínimo 8 caracteres" :error-messages="errors.password" />
      <v-text-field v-model="form.password_confirmation" label="Confirmar contraseña" type="password" prepend-inner-icon="mdi-lock-check-outline" />
      <v-btn type="submit" color="primary" size="large" block :loading="loading" class="mt-2">Crear cuenta</v-btn>
    </v-form>
    <div class="text-center mt-6 text-body-2">
      ¿Ya tienes cuenta? <router-link to="/login" class="text-primary font-weight-medium">Inicia sesión</router-link>
    </div>
  </AuthShell>
</template>

<script setup>
import { ref } from 'vue';
import { useRouter } from 'vue-router';
import { errorMessage, fieldErrors, toast } from '@/api';
import { useAuthStore } from '@/stores/auth';
import AuthShell from './AuthShell.vue';

const auth = useAuthStore();
const router = useRouter();
const form = ref({ name: '', email: '', password: '', password_confirmation: '' });
const errors = ref({});
const loading = ref(false);

async function submit() {
  loading.value = true;
  errors.value = {};
  try {
    await auth.register(form.value);
    toast('¡Bienvenido! Tu cuenta está lista.');
    router.push('/');
  } catch (e) {
    errors.value = fieldErrors(e);
    if (!Object.keys(errors.value).length) toast(errorMessage(e), 'error');
  } finally {
    loading.value = false;
  }
}
</script>
