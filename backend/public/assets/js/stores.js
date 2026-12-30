(function (window) {
  const { defineStore } = Pinia;

  const useAuthStore = defineStore('auth', {
    state: () => ({
      user: null,
      ready: false,
      loading: false,
    }),
    getters: {
      isAuthenticated: (state) => Boolean(state.user),
      isAdmin: (state) => state.user?.role === 'admin',
      modules: (state) => state.user?.modules || [],
      canAccess: (state) => (module) => state.user?.role === 'admin' || (state.user?.modules || []).includes(module),
    },
    actions: {
      async bootstrap() {
        this.loading = true;
        try {
          if (!DemoApi.getToken()) {
            const refreshed = await DemoApi.refreshSession();
            if (refreshed?.user) {
              this.user = refreshed.user;
              return;
            }
          }

          if (DemoApi.getToken()) {
            const payload = await DemoApi.get('/auth/me');
            this.user = payload.data;
          }
        } catch (error) {
          this.user = null;
          DemoApi.setToken(null);
        } finally {
          this.ready = true;
          this.loading = false;
        }
      },
      async login(email, password, captchaId, captcha) {
        const payload = await DemoApi.post('/auth/login', {
          email,
          password,
          captcha_id: captchaId,
          captcha,
        });
        DemoApi.setToken(payload.data.access_token);
        this.user = payload.data.user;
        return payload;
      },
      async logout() {
        try {
          await DemoApi.post('/auth/logout', {});
        } finally {
          this.user = null;
          DemoApi.setToken(null);
        }
      },
    },
  });

  const useUiStore = defineStore('ui', {
    state: () => ({
      toasts: [],
    }),
    actions: {
      notify(message, variant = 'success') {
        const id = Date.now() + Math.random();
        this.toasts.push({ id, message, variant });
        setTimeout(() => this.dismiss(id), 3500);
      },
      dismiss(id) {
        this.toasts = this.toasts.filter((toast) => toast.id !== id);
      },
    },
  });

  window.DemoStores = { useAuthStore, useUiStore };
})(window);
