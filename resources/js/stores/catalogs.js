import { defineStore } from 'pinia';
import api from '@/api';

/** Catálogos compartidos entre pantallas: cuentas, categorías y tarjetas. */
export const useCatalogStore = defineStore('catalogs', {
    state: () => ({ accounts: [], categories: [], cards: [], loaded: false }),
    getters: {
        incomeCategories: (s) => s.categories.filter((c) => c.type === 'ingreso'),
        expenseCategories: (s) => s.categories.filter((c) => c.type === 'gasto'),
        activeAccounts: (s) => s.accounts.filter((a) => a.is_active),
        activeCards: (s) => s.cards.filter((c) => c.is_active),
    },
    actions: {
        async load(force = false) {
            if (this.loaded && !force) return;
            const [a, c, t] = await Promise.all([api.get('/accounts'), api.get('/categories'), api.get('/credit-cards')]);
            this.accounts = a.data;
            this.categories = c.data;
            this.cards = t.data;
            this.loaded = true;
        },
        refresh() {
            return this.load(true);
        },
    },
});
