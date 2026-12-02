import { defineStore } from 'pinia';
import api from '@/api';
import { dueStatus } from '@/utils/format';

/** Pagos fijos activos y cuáles requieren atención (vencidos, de hoy o dentro de sus días de aviso). */
export const useReminderStore = defineStore('reminders', {
    state: () => ({ payments: [] }),
    getters: {
        due: (s) => s.payments
            .filter((r) => r.is_active)
            .map((r) => ({ ...r, status: dueStatus(r.next_date, r.remind_days) }))
            .filter((r) => r.status.level > 0)
            .sort((a, b) => a.status.n - b.status.n),
        overdueCount() {
            return this.due.filter((r) => r.status.level >= 2).length;
        },
    },
    actions: {
        async load() {
            try {
                this.payments = (await api.get('/recurring-payments')).data;
            } catch {
                /* los avisos no deben romper la pantalla */
            }
        },
    },
});
