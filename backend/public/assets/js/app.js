(function () {
  const { createApp } = Vue;
  const { createRouter, createWebHistory } = VueRouter;
  const { createPinia } = Pinia;
  const { useAuthStore } = DemoStores;
  const { ToastStack } = DemoComponents;
  const views = DemoViews;

  const AppLayout = {
    setup() {
      const auth = useAuthStore();
      return { auth };
    },
    methods: {
      async logout() {
        await this.auth.logout();
        this.$router.push({ name: 'login' });
      },
    },
    template: `
      <div class="app-shell d-lg-flex">
        <aside class="sidebar p-3 p-lg-4">
          <div class="brand fs-4 mb-4">Demo Blogs</div>
          <nav class="nav flex-column gap-1">
            <router-link v-if="auth.canAccess('dashboard')" class="nav-link" :to="{ name: 'dashboard' }"><i class="bi bi-speedometer2"></i> Dashboard</router-link>
            <router-link v-if="auth.canAccess('gallery')" class="nav-link" :to="{ name: 'gallery' }"><i class="bi bi-images"></i> Image Gallery</router-link>
            <router-link v-if="auth.canAccess('gallery')" class="nav-link" :to="{ name: 'gallery-categories' }"><i class="bi bi-tags"></i> Gallery Categories</router-link>
            <router-link v-if="auth.canAccess('posts')" class="nav-link" :to="{ name: 'posts' }"><i class="bi bi-journal-text"></i> Posts</router-link>
            <router-link v-if="auth.canAccess('users')" class="nav-link" :to="{ name: 'users' }"><i class="bi bi-people"></i> Users</router-link>
            <router-link v-if="auth.canAccess('settings')" class="nav-link" :to="{ name: 'settings' }"><i class="bi bi-sliders"></i> Settings</router-link>
            <router-link v-if="auth.isAdmin && auth.canAccess('api')" class="nav-link" :to="{ name: 'rest-api' }"><i class="bi bi-hdd-network"></i> REST API</router-link>
          </nav>
        </aside>
        <div class="flex-grow-1">
          <header class="topbar px-4 py-3 d-flex justify-content-between align-items-center">
            <div>
              <div class="fw-semibold">{{ auth.user?.name }}</div>
              <div class="small text-secondary text-capitalize">{{ auth.user?.role }} account</div>
            </div>
            <button class="btn btn-outline-secondary btn-sm" @click="logout">Sign out</button>
          </header>
          <main class="content-wrap">
            <router-view></router-view>
          </main>
        </div>
      </div>
    `,
  };

  const router = createRouter({
    history: createWebHistory(),
    routes: [
      { path: '/login', name: 'login', component: views.LoginView, meta: { guest: true } },
      {
        path: '/',
        component: AppLayout,
        meta: { requiresAuth: true },
        children: [
          { path: '', name: 'dashboard', component: views.DashboardView, meta: { module: 'dashboard' } },
          { path: 'gallery', name: 'gallery', component: views.GalleryListView, meta: { module: 'gallery' } },
          { path: 'gallery/create', name: 'gallery-create', component: views.GalleryFormView, meta: { module: 'gallery' } },
          { path: 'gallery/categories', name: 'gallery-categories', component: views.GalleryCategoryListView, meta: { module: 'gallery' } },
          { path: 'gallery/categories/create', name: 'gallery-category-create', component: views.GalleryCategoryFormView, meta: { module: 'gallery', admin: true } },
          { path: 'gallery/categories/:id/edit', name: 'gallery-category-edit', component: views.GalleryCategoryFormView, meta: { module: 'gallery', admin: true } },
          { path: 'gallery/:id/edit', name: 'gallery-edit', component: views.GalleryFormView, meta: { module: 'gallery' } },
          { path: 'posts', name: 'posts', component: views.PostListView, meta: { module: 'posts' } },
          { path: 'posts/create', name: 'post-create', component: views.PostFormView, meta: { module: 'posts' } },
          { path: 'posts/:id', name: 'post-detail', component: views.PostDetailView, meta: { module: 'posts' } },
          { path: 'posts/:id/edit', name: 'post-edit', component: views.PostFormView, meta: { module: 'posts' } },
          { path: 'users', name: 'users', component: views.UserListView, meta: { module: 'users' } },
          { path: 'users/create', name: 'user-create', component: views.UserFormView, meta: { module: 'users' } },
          { path: 'users/:id/edit', name: 'user-edit', component: views.UserFormView, meta: { module: 'users' } },
          { path: 'settings', name: 'settings', component: views.SettingListView, meta: { module: 'settings' } },
          { path: 'settings/create', name: 'setting-create', component: views.SettingFormView, meta: { module: 'settings' } },
          { path: 'settings/:id/edit', name: 'setting-edit', component: views.SettingFormView, meta: { module: 'settings' } },
          { path: 'rest-api', name: 'rest-api', component: views.RestApiView, meta: { module: 'api', admin: true } },
        ],
      },
      { path: '/:pathMatch(.*)*', name: 'not-found', component: views.NotFoundView },
    ],
  });

  router.beforeEach(async (to) => {
    const auth = useAuthStore();
    if (!auth.ready) {
      await auth.bootstrap();
    }
    const requiresAuth = to.matched.some((record) => record.meta.requiresAuth);
    const guestOnly = to.matched.some((record) => record.meta.guest);
    if (requiresAuth && !auth.isAuthenticated) {
      return { name: 'login', query: { redirect: to.fullPath } };
    }
    if (guestOnly && auth.isAuthenticated) {
      return { name: 'dashboard' };
    }
    const module = to.matched.map((record) => record.meta.module).find(Boolean);
    const adminOnly = to.matched.some((record) => record.meta.admin);
    if (module && !auth.canAccess(module)) {
      return { name: 'dashboard' };
    }
    if (adminOnly && !auth.isAdmin) {
      return { name: module === 'gallery' ? 'gallery-categories' : 'dashboard' };
    }
    return true;
  });

  const app = createApp({
    components: { ToastStack },
    template: `
      <div>
        <router-view></router-view>
        <ToastStack />
      </div>
    `,
  });

  app.use(createPinia());
  app.use(router);
  app.mount('#app');
})();
