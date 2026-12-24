import { createRouter, createWebHistory } from 'vue-router';
import { useAuthStore } from '@/stores/auth';

const routes = [
    { path: '/login', name: 'login', component: () => import('@/views/auth/Login.vue'), meta: { guest: true } },
    { path: '/registro', name: 'register', component: () => import('@/views/auth/Register.vue'), meta: { guest: true } },
    {
        path: '/',
        component: () => import('@/layouts/MainLayout.vue'),
        meta: { auth: true },
        children: [
            { path: '', name: 'dashboard', component: () => import('@/views/Dashboard.vue'), meta: { title: 'Resumen' } },
            { path: 'movimientos', name: 'transactions', component: () => import('@/views/Transactions.vue'), meta: { title: 'Movimientos' } },
            { path: 'cuentas', name: 'accounts', component: () => import('@/views/Accounts.vue'), meta: { title: 'Cuentas' } },
            { path: 'tarjetas', name: 'cards', component: () => import('@/views/CreditCards.vue'), meta: { title: 'Tarjetas de crédito' } },
            { path: 'tarjetas/:id', name: 'card', component: () => import('@/views/CreditCardDetail.vue'), meta: { title: 'Tarjeta' } },
            { path: 'meses', name: 'installments', component: () => import('@/views/Installments.vue'), meta: { title: 'Compras a meses' } },
            { path: 'prestamos', name: 'loans', component: () => import('@/views/Loans.vue'), meta: { title: 'Préstamos' } },
            { path: 'prestamos/:id', name: 'loan', component: () => import('@/views/LoanDetail.vue'), meta: { title: 'Préstamo' } },
            { path: 'autos', name: 'vehicles', component: () => import('@/views/Vehicles.vue'), meta: { title: 'Mi auto' } },
            { path: 'autos/:id', name: 'vehicle', component: () => import('@/views/VehicleDetail.vue'), meta: { title: 'Mi auto' } },
            { path: 'casa', name: 'homes', component: () => import('@/views/Homes.vue'), meta: { title: 'Mi casa' } },
            { path: 'casa/:id', name: 'home', component: () => import('@/views/HomeDetail.vue'), meta: { title: 'Mi casa' } },
            { path: 'salud', name: 'health', component: () => import('@/views/Salud.vue'), meta: { title: 'Mi salud' } },
            { path: 'super', name: 'super', component: () => import('@/views/Super.vue'), meta: { title: 'Súper' } },
            { path: 'super/lista/:id', name: 'shopping-list', component: () => import('@/views/ShoppingList.vue'), meta: { title: 'Súper' } },
            { path: 'quincena', name: 'fortnight', component: () => import('@/views/Quincena.vue'), meta: { title: 'Plan de la quincena' } },
            { path: 'eventos', name: 'events', component: () => import('@/views/Eventos.vue'), meta: { title: 'Eventos del año' } },
            { path: 'retiro', name: 'retirement', component: () => import('@/views/Retiro.vue'), meta: { title: 'Mi retiro' } },
            { path: 'deducibles', name: 'deductions', component: () => import('@/views/Deducibles.vue'), meta: { title: 'Deducibles' } },
            { path: 'presupuestos', name: 'budgets', component: () => import('@/views/Budgets.vue'), meta: { title: 'Presupuestos' } },
            { path: 'metas', name: 'goals', component: () => import('@/views/Goals.vue'), meta: { title: 'Metas de ahorro' } },
            { path: 'pagos-fijos', name: 'recurring', component: () => import('@/views/Recurring.vue'), meta: { title: 'Pagos fijos y suscripciones' } },
            { path: 'reportes', name: 'reports', component: () => import('@/views/Reports.vue'), meta: { title: 'Reportes' } },
            { path: 'herramientas', name: 'tools', component: () => import('@/views/Tools.vue'), meta: { title: 'Herramientas financieras' } },
            { path: 'categorias', name: 'categories', component: () => import('@/views/Categories.vue'), meta: { title: 'Categorías' } },
            { path: 'perfil', name: 'profile', component: () => import('@/views/Profile.vue'), meta: { title: 'Mi perfil' } },
        ],
    },
    { path: '/:pathMatch(.*)*', redirect: '/' },
];

const router = createRouter({ history: createWebHistory(), routes });

router.beforeEach((to) => {
    const auth = useAuthStore();
    if (to.matched.some((r) => r.meta.auth) && !auth.isAuthenticated) return { name: 'login' };
    if (to.meta.guest && auth.isAuthenticated) return { name: 'dashboard' };
});

router.afterEach((to) => {
    document.title = to.meta.title ? `${to.meta.title} · Mis Finanzas` : 'Mis Finanzas';
});

/**
 * Si la página quedó abierta con una versión anterior (después de `npm run build` cambian los nombres de los archivos),
 * cargar una pantalla falla. En ese caso se recarga una sola vez la ruta destino con la versión nueva.
 */
const RELOAD_KEY = 'chunk-reload';
router.onError((err, to) => {
    if (!/dynamically imported module|Importing a module script|module script|Failed to fetch|Loading chunk/i.test(err?.message || '')) return;
    try {
        if (sessionStorage.getItem(RELOAD_KEY)) return;
        sessionStorage.setItem(RELOAD_KEY, '1');
    } catch { /* sin almacenamiento: recargar igual */ }
    window.location.assign(to?.fullPath || window.location.href);
});
router.isReady().then(() => { try { sessionStorage.removeItem(RELOAD_KEY); } catch { /* nada */ } });

export default router;
