import { createRouter, createWebHashHistory } from 'vue-router'
import { homeOf, session, type Role } from './session'
import PublicView from './views/PublicView.vue'

declare module 'vue-router' {
  interface RouteMeta {
    role: Role
  }
}

// hash history (#/items): works on any web server and in any directory without rewrite rules
export const router = createRouter({
  history: createWebHashHistory(),
  routes: [
    { path: '/', component: PublicView, meta: { role: 'guest' } },
    // seller
    { path: '/checklist', component: () => import('./views/ChecklistView.vue'), meta: { role: 'seller' } },
    { path: '/profile', component: () => import('./views/ProfileView.vue'), meta: { role: 'seller' } },
    { path: '/items', component: () => import('./views/ItemManagerView.vue'), meta: { role: 'seller' } },
    { path: '/labels', component: () => import('./views/LabelCreatorView.vue'), meta: { role: 'seller' } },
    { path: '/handover', component: () => import('./views/HandoverView.vue'), meta: { role: 'seller' } },
    { path: '/settlement', component: () => import('./views/SettlementView.vue'), meta: { role: 'seller' } },
    // admin
    { path: '/sellers', component: () => import('./views/SellerManagerView.vue'), meta: { role: 'admin' } },
    { path: '/search', component: () => import('./views/ItemSearchView.vue'), meta: { role: 'admin' } },
    { path: '/fees', component: () => import('./views/FeeRulesView.vue'), meta: { role: 'admin' } },
    { path: '/sales', component: () => import('./views/SalesLogView.vue'), meta: { role: 'admin' } },
    { path: '/cashpoints', component: () => import('./views/CashpointsView.vue'), meta: { role: 'admin' } },
    { path: '/settings', component: () => import('./views/SettingsView.vue'), meta: { role: 'admin' } },
    { path: '/:pathMatch(.*)*', redirect: '/' },
  ],
})

// every page belongs to exactly one role: everyone else is sent to the start page of their role
router.beforeEach((to) => {
  if (to.meta.role !== session.role) {
    return homeOf(session.role)
  }
})
