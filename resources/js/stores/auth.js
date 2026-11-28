import { defineStore } from 'pinia';
import api, { getToken, setToken } from '@/api';

export const useAuthStore = defineStore('auth', {
    state: () => ({ user: null, token: getToken() }),
    getters: {
        isAuthenticated: (s) => !!s.token,
    },
    actions: {
        async login(credentials) {
            const { data } = await api.post('/login', credentials);
            this.setSession(data);
        },
        async register(payload) {
            const { data } = await api.post('/register', payload);
            this.setSession(data);
        },
        async fetchUser() {
            if (!this.token) return;
            const { data } = await api.get('/me');
            this.user = data;
        },
        async logout() {
            try { await api.post('/logout'); } catch { /* sesión ya inválida */ }
            this.token = null;
            this.user = null;
            setToken(null);
        },
        setSession({ user, token }) {
            this.user = user;
            this.token = token;
            setToken(token);
        },
    },
});
