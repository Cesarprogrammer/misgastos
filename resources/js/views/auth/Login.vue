<template>
  <AuthShell>
    <h2 class="text-h5 font-weight-bold mb-1">Iniciar sesión</h2>
    <p class="text-medium-emphasis mb-6">Bienvenido de nuevo</p>
    <v-form @submit.prevent="submit">
      <v-text-field v-model="form.email" label="Correo electrónico" type="email" prepend-inner-icon="mdi-email-outline" :error-messages="errors.email" autofocus />
      <v-text-field v-model="form.password" label="Contraseña" :type="show ? 'text' : 'password'" prepend-inner-icon="mdi-lock-outline"
        :append-inner-icon="show ? 'mdi-eye-off' : 'mdi-eye'" :error-messages="errors.password" @click:append-inner="show = !show" />
      <v-btn type="submit" color="primary" size="large" block :loading="loading" class="mt-2">Entrar</v-btn>
    </v-form>
    <div class="text-center mt-6 text-body-2">
      ¿No tienes cuenta? <router-link to="/registro" class="text-primary font-weight-medium">Regístrate</router-link>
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
const form = ref({ email: '', password: '' });
const errors = ref({});
const loading = ref(false);
const show = ref(false);

async function submit() {
  loading.value = true;
  errors.value = {};
  try {
    await auth.login(form.value);
    router.push('/');
  } catch (e) {
    errors.value = fieldErrors(e);
    if (!Object.keys(errors.value).length) toast(errorMessage(e), 'error');
  } finally {
    loading.value = false;
  }
}
</script>
