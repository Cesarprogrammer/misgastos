import { defineStore } from 'pinia';

/** Estado de UI global: diálogo rápido de movimientos y señal de "datos cambiaron". */
export const useUiStore = defineStore('ui', {
    state: () => ({
        txDialog: false,
        txItem: null,
        txDefaults: {},
        version: 0,
        confirm: { show: false, title: '', text: '', color: 'error', resolve: null },
    }),
    actions: {
        openTransaction(item = null, defaults = {}) {
            this.txItem = item;
            this.txDefaults = defaults;
            this.txDialog = true;
        },
        changed() {
            this.version++;
        },
        /** Confirmación con promesa: `if (await ui.ask('¿Eliminar?')) ...` */
        ask(title, text = 'Esta acción no se puede deshacer.', color = 'error') {
            return new Promise((resolve) => {
                this.confirm = { show: true, title, text, color, resolve };
            });
        },
        answer(value) {
            this.confirm.resolve?.(value);
            this.confirm.show = false;
        },
    },
});
