(function (window) {
  const { useAuthStore, useUiStore } = DemoStores;
  const { PageHeader, ConfirmModal, WysiwygEditor, EmptyState } = DemoComponents;

  function formatDate(value) {
    if (!value) return '—';
    return new Date(value.replace(' ', 'T')).toLocaleString();
  }

  function invalidClass(errors, field, base = 'form-control') {
    return base + (errors[field] ? ' is-invalid' : '');
  }

  function applyServerErrors(error) {
    return error.errors && Object.keys(error.errors).length ? error.errors : {};
  }

  const LoginView = {
    data() {
      return {
        email: 'admin@demo-blogs.local',
        password: 'Admin@12345',
        captcha: '',
        captchaId: '',
        captchaImage: '',
        error: '',
        errors: {},
        loading: false,
        captchaLoading: false,
      };
    },
    async mounted() {
      await this.loadCaptcha();
    },
    methods: {
      invalidClass,
      validate() {
        const { rules, collect } = DemoValidate;
        this.errors = collect({
          email: rules.email(this.email),
          password: rules.required(this.password, 'Password') || rules.min(this.password, 8, 'Password'),
          captcha: rules.required(this.captcha, 'Captcha') || rules.pattern(this.captcha, /^[A-Za-z0-9]{5}$/, 'Captcha must be the 5-character code shown in the image.'),
        });
        return Object.keys(this.errors).length === 0;
      },
      async loadCaptcha() {
        this.captchaLoading = true;
        this.captcha = '';
        try {
          const payload = await DemoApi.get('/auth/captcha');
          this.captchaId = payload.data.captcha_id;
          this.captchaImage = payload.data.image;
        } catch (error) {
          this.error = error.message;
        } finally {
          this.captchaLoading = false;
        }
      },
      async submit() {
        this.error = '';
        if (!this.validate()) return;
        this.loading = true;
        try {
          await useAuthStore().login(this.email, this.password, this.captchaId, this.captcha);
          this.$router.push({ name: 'dashboard' });
        } catch (error) {
          this.error = error.message;
          this.errors = applyServerErrors(error);
          await this.loadCaptcha();
        } finally {
          this.loading = false;
        }
      },
    },
    template: `
      <div class="auth-shell d-flex align-items-center py-5">
        <div class="container">
          <div class="row justify-content-center">
            <div class="col-md-6 col-lg-5">
              <div class="card auth-card">
                <div class="card-body p-4 p-lg-5">
                  <div class="mb-4">
                    <div class="text-uppercase small fw-semibold text-success mb-2">Demo Blogs</div>
                    <h1 class="h3 mb-2">Sign in</h1>
                    <p class="text-secondary mb-0">Use an administrator or author account to continue.</p>
                  </div>
                  <div v-if="error" class="alert alert-danger">{{ error }}</div>
                  <form @submit.prevent="submit" novalidate>
                    <div class="mb-3">
                      <label class="form-label">Email</label>
                      <input v-model="email" type="email" :class="invalidClass(errors, 'email', 'form-control form-control-lg')" maxlength="190">
                      <div v-if="errors.email" class="invalid-feedback">{{ errors.email }}</div>
                    </div>
                    <div class="mb-3">
                      <label class="form-label">Password</label>
                      <input v-model="password" type="password" :class="invalidClass(errors, 'password', 'form-control form-control-lg')">
                      <div v-if="errors.password" class="invalid-feedback">{{ errors.password }}</div>
                    </div>
                    <div class="mb-4">
                      <label class="form-label">Captcha</label>
                      <div class="captcha-row mb-2">
                        <img v-if="captchaImage" :src="captchaImage" alt="Captcha code" class="captcha-image">
                        <div v-else class="captcha-image captcha-placeholder">Loading...</div>
                        <button type="button" class="btn btn-outline-secondary" @click="loadCaptcha" :disabled="captchaLoading" title="Refresh captcha">
                          <i class="bi bi-arrow-clockwise"></i>
                        </button>
                      </div>
                      <input v-model="captcha" type="text" :class="invalidClass(errors, 'captcha', 'form-control form-control-lg')" maxlength="5" autocomplete="off" placeholder="Enter the code shown above">
                      <div v-if="errors.captcha" class="invalid-feedback">{{ errors.captcha }}</div>
                    </div>
                    <button class="btn btn-brand btn-lg w-100" :disabled="loading || captchaLoading">
                      {{ loading ? 'Signing in...' : 'Sign in' }}
                    </button>
                  </form>
                  <div class="mt-4 small text-secondary">
                    <div>Admin: admin@demo-blogs.local / Admin@12345</div>
                    <div>User: jane@demo-blogs.local / User@12345</div>
                  </div>
                </div>
              </div>
            </div>
          </div>
        </div>
      </div>
    `,
  };

  const DashboardView = {
    components: { PageHeader },
    data() {
      return { loading: true, stats: {}, recentPosts: [], recentImages: [] };
    },
    async mounted() {
      try {
        const payload = await DemoApi.get('/dashboard');
        this.stats = payload.data.stats;
        this.recentPosts = payload.data.recent_posts;
        this.recentImages = payload.data.recent_images;
      } catch (error) {
        useUiStore().notify(error.message, 'danger');
      } finally {
        this.loading = false;
      }
    },
    methods: { formatDate },
    template: `
      <div>
        <PageHeader title="Dashboard" subtitle="Overview of posts, media, users, and settings." />
        <div v-if="loading" class="text-secondary">Loading dashboard...</div>
        <div v-else>
          <div class="row g-3 mb-4">
            <div class="col-md-6 col-xl" v-for="card in [
              { label: 'Posts', value: stats.posts, icon: 'bi-journal-text' },
              { label: 'Published', value: stats.published_posts, icon: 'bi-check2-circle' },
              { label: 'Gallery', value: stats.gallery_images, icon: 'bi-images' },
              { label: 'Categories', value: stats.gallery_categories, icon: 'bi-tags' },
              { label: 'Users', value: stats.users, icon: 'bi-people' },
              { label: 'Settings', value: stats.settings, icon: 'bi-sliders' }
            ]" :key="card.label">
              <div class="card stat-card h-100">
                <div class="card-body d-flex align-items-center gap-3">
                  <div class="stat-icon"><i class="bi" :class="card.icon"></i></div>
                  <div>
                    <div class="text-secondary small">{{ card.label }}</div>
                    <div class="fs-4 fw-semibold">{{ card.value }}</div>
                  </div>
                </div>
              </div>
            </div>
          </div>
          <div class="row g-4">
            <div class="col-lg-7">
              <div class="card panel-card">
                <div class="card-body">
                  <h2 class="h5 mb-3">Recent posts</h2>
                  <div class="table-responsive">
                    <table class="table align-middle mb-0">
                      <thead><tr><th>Title</th><th>Author</th><th>Status</th><th>Created</th></tr></thead>
                      <tbody>
                        <tr v-for="post in recentPosts" :key="post.id">
                          <td><router-link :to="{ name: 'post-detail', params: { id: post.id } }">{{ post.title }}</router-link></td>
                          <td>{{ post.author_name }}</td>
                          <td><span class="badge" :class="post.status === 'published' ? 'text-bg-success' : 'text-bg-secondary'">{{ post.status }}</span></td>
                          <td>{{ formatDate(post.created_at) }}</td>
                        </tr>
                      </tbody>
                    </table>
                  </div>
                </div>
              </div>
            </div>
            <div class="col-lg-5">
              <div class="card panel-card">
                <div class="card-body">
                  <h2 class="h5 mb-3">Recent gallery images</h2>
                  <div class="row g-3">
                    <div class="col-6" v-for="image in recentImages" :key="image.id">
                      <img :src="image.file_path" :alt="image.title" class="gallery-thumb mb-2">
                      <div class="small fw-semibold">{{ image.title }}</div>
                      <div class="small text-secondary">{{ image.category_name }}</div>
                    </div>
                  </div>
                </div>
              </div>
            </div>
          </div>
        </div>
      </div>
    `,
  };

  const GalleryListView = {
    components: { PageHeader, ConfirmModal, EmptyState },
    data() {
      return { items: [], categories: [], q: '', categoryId: '', loading: true, pendingDelete: null };
    },
    computed: {
      isAdmin() { return useAuthStore().isAdmin; },
    },
    async mounted() {
      await this.loadCategories();
      await this.load();
    },
    methods: {
      formatDate,
      async loadCategories() {
        try {
          const payload = await DemoApi.get('/gallery/categories?status=active');
          this.categories = payload.data;
        } catch (error) {
          useUiStore().notify(error.message, 'danger');
        }
      },
      async load() {
        this.loading = true;
        const params = new URLSearchParams();
        if (this.q) params.set('q', this.q);
        if (this.categoryId) params.set('category_id', this.categoryId);
        try {
          const payload = await DemoApi.get('/gallery' + (params.toString() ? '?' + params.toString() : ''));
          this.items = payload.data;
        } catch (error) {
          useUiStore().notify(error.message, 'danger');
        } finally {
          this.loading = false;
        }
      },
      async confirmDelete() {
        try {
          await DemoApi.del('/gallery/' + this.pendingDelete.id);
          useUiStore().notify('Image deleted.');
          this.pendingDelete = null;
          await this.load();
        } catch (error) {
          useUiStore().notify(error.message, 'danger');
        }
      },
    },
    template: `
      <div>
        <PageHeader title="Image Gallery" subtitle="Browse images by category. Administrators can edit or delete images.">
          <router-link class="btn btn-outline-secondary" :to="{ name: 'gallery-categories' }">Categories</router-link>
          <router-link class="btn btn-brand" :to="{ name: 'gallery-create' }"><i class="bi bi-upload me-1"></i>Upload image</router-link>
        </PageHeader>
        <div class="card panel-card mb-4">
          <div class="card-body">
            <form class="row g-2" @submit.prevent="load">
              <div class="col-md-5"><input v-model="q" class="form-control" placeholder="Search gallery" maxlength="100"></div>
              <div class="col-md-4">
                <select v-model="categoryId" class="form-select">
                  <option value="">All categories</option>
                  <option v-for="category in categories" :key="category.id" :value="String(category.id)">{{ category.name }}</option>
                </select>
              </div>
              <div class="col-md-3"><button class="btn btn-outline-secondary w-100">Filter</button></div>
            </form>
          </div>
        </div>
        <div v-if="loading" class="text-secondary">Loading gallery...</div>
        <EmptyState v-else-if="!items.length" icon="bi-images" title="No images found" message="Try another category or upload a gallery image." />
        <div v-else class="row g-4">
          <div class="col-md-6 col-xl-4" v-for="item in items" :key="item.id">
            <div class="card panel-card h-100">
              <img :src="item.file_path" :alt="item.title" class="gallery-thumb rounded-0 rounded-top">
              <div class="card-body">
                <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
                  <h2 class="h5 mb-0">{{ item.title }}</h2>
                  <span class="badge text-bg-light border">{{ item.category_name }}</span>
                </div>
                <p class="text-secondary">{{ item.description || 'No description' }}</p>
                <div class="small text-secondary mb-3">{{ item.uploaded_by_name }} · {{ formatDate(item.created_at) }}</div>
                <div class="d-flex gap-2" v-if="isAdmin">
                  <router-link class="btn btn-sm btn-outline-primary" :to="{ name: 'gallery-edit', params: { id: item.id } }">Edit</router-link>
                  <button class="btn btn-sm btn-outline-danger" @click="pendingDelete = item">Delete</button>
                </div>
              </div>
            </div>
          </div>
        </div>
        <ConfirmModal :show="Boolean(pendingDelete)" title="Delete image" :message="pendingDelete ? 'Delete ' + pendingDelete.title + '?' : ''" @cancel="pendingDelete = null" @confirm="confirmDelete" />
      </div>
    `,
  };

  const GalleryFormView = {
    components: { PageHeader },
    data() {
      return {
        form: { title: '', description: '', category_id: '' },
        categories: [],
        file: null,
        preview: '',
        loading: false,
        error: '',
        errors: {},
      };
    },
    computed: {
      isEdit() { return Boolean(this.$route.params.id); },
      isAdmin() { return useAuthStore().isAdmin; },
    },
    async mounted() {
      if (this.isEdit && !this.isAdmin) {
        this.$router.replace({ name: 'gallery' });
        return;
      }
      const categories = await DemoApi.get('/gallery/categories?status=active');
      this.categories = categories.data;
      if (this.isEdit) {
        const payload = await DemoApi.get('/gallery/' + this.$route.params.id);
        this.form.title = payload.data.title;
        this.form.description = payload.data.description || '';
        this.form.category_id = String(payload.data.category_id || '');
        this.preview = payload.data.file_path;
      } else if (this.categories[0]) {
        this.form.category_id = String(this.categories[0].id);
      }
    },
    methods: {
      invalidClass,
      onFile(event) {
        this.file = event.target.files[0] || null;
        this.preview = this.file ? URL.createObjectURL(this.file) : this.preview;
      },
      validate() {
        const { rules, collect } = DemoValidate;
        this.errors = collect({
          title: rules.required(this.form.title, 'Title') || rules.min(this.form.title, 3, 'Title') || rules.max(this.form.title, 180, 'Title'),
          description: rules.max(this.form.description, 1000, 'Description'),
          category_id: rules.required(this.form.category_id, 'Category'),
          image: rules.image(this.file, !this.isEdit),
        });
        return Object.keys(this.errors).length === 0;
      },
      async submit() {
        this.error = '';
        if (!this.validate()) return;
        this.loading = true;
        const body = new FormData();
        body.append('title', this.form.title);
        body.append('description', this.form.description);
        body.append('category_id', this.form.category_id);
        if (this.file) body.append('image', this.file);
        try {
          if (this.isEdit) {
            await DemoApi.post('/gallery/' + this.$route.params.id, body);
            useUiStore().notify('Image updated.');
          } else {
            await DemoApi.post('/gallery', body);
            useUiStore().notify('Image uploaded.');
          }
          this.$router.push({ name: 'gallery' });
        } catch (error) {
          this.error = error.message;
          this.errors = applyServerErrors(error);
        } finally {
          this.loading = false;
        }
      },
    },
    template: `
      <div>
        <PageHeader :title="isEdit ? 'Edit image' : 'Upload image'" subtitle="Gallery images can be reused across the site." />
        <div class="card panel-card">
          <div class="card-body">
            <div v-if="error" class="alert alert-danger">{{ error }}</div>
            <form @submit.prevent="submit" class="row g-3" novalidate>
              <div class="col-lg-7">
                <div class="mb-3">
                  <label class="form-label">Title</label>
                  <input v-model="form.title" :class="invalidClass(errors, 'title')" maxlength="180">
                  <div v-if="errors.title" class="invalid-feedback">{{ errors.title }}</div>
                </div>
                <div class="mb-3">
                  <label class="form-label">Category</label>
                  <select v-model="form.category_id" :class="invalidClass(errors, 'category_id', 'form-select')">
                    <option value="">Select a category</option>
                    <option v-for="category in categories" :key="category.id" :value="String(category.id)">{{ category.name }}</option>
                  </select>
                  <div v-if="errors.category_id" class="invalid-feedback">{{ errors.category_id }}</div>
                </div>
                <div class="mb-3">
                  <label class="form-label">Description</label>
                  <textarea v-model="form.description" :class="invalidClass(errors, 'description')" rows="4" maxlength="1000"></textarea>
                  <div v-if="errors.description" class="invalid-feedback">{{ errors.description }}</div>
                </div>
                <div class="mb-3">
                  <label class="form-label">Image file</label>
                  <input type="file" :class="invalidClass(errors, 'image')" accept=".jpg,.jpeg,.png,.webp,.gif,.svg,image/*" @change="onFile">
                  <div class="form-text">JPG, PNG, WEBP, GIF, or SVG up to 5 MB.</div>
                  <div v-if="errors.image" class="invalid-feedback d-block">{{ errors.image }}</div>
                </div>
                <button class="btn btn-brand" :disabled="loading">{{ loading ? 'Saving...' : 'Save image' }}</button>
              </div>
              <div class="col-lg-5" v-if="preview">
                <img :src="preview" alt="Preview" class="featured-preview w-100">
              </div>
            </form>
          </div>
        </div>
      </div>
    `,
  };

  const PostListView = {
    components: { PageHeader, ConfirmModal, EmptyState },
    data() {
      return { items: [], q: '', status: '', dateFrom: '', dateTo: '', errors: {}, loading: true, pendingDelete: null };
    },
    computed: { isAdmin() { return useAuthStore().isAdmin; } },
    async mounted() { await this.load(); },
    methods: {
      formatDate,
      invalidClass,
      validateFilters() {
        const { rules, collect } = DemoValidate;
        this.errors = collect({
          date_from: rules.date(this.dateFrom, 'From date'),
          date_to: rules.date(this.dateTo, 'To date') || (this.dateFrom && this.dateTo && this.dateFrom > this.dateTo ? 'To date must be the same as or later than the from date.' : ''),
        });
        return Object.keys(this.errors).length === 0;
      },
      async load() {
        if (!this.validateFilters()) return;
        this.loading = true;
        const params = new URLSearchParams();
        if (this.q) params.set('q', this.q);
        if (this.status) params.set('status', this.status);
        if (this.dateFrom) params.set('date_from', this.dateFrom);
        if (this.dateTo) params.set('date_to', this.dateTo);
        try {
          const payload = await DemoApi.get('/posts' + (params.toString() ? '?' + params.toString() : ''));
          this.items = payload.data;
          this.errors = {};
        } catch (error) {
          this.errors = applyServerErrors(error);
          useUiStore().notify(error.message, 'danger');
        } finally {
          this.loading = false;
        }
      },
      async resetFilters() {
        this.q = '';
        this.status = '';
        this.dateFrom = '';
        this.dateTo = '';
        this.errors = {};
        await this.load();
      },
      async confirmDelete() {
        try {
          await DemoApi.del('/posts/' + this.pendingDelete.id);
          useUiStore().notify('Post deleted.');
          this.pendingDelete = null;
          await this.load();
        } catch (error) {
          useUiStore().notify(error.message, 'danger');
        }
      },
    },
    template: `
      <div>
        <PageHeader title="Posts" subtitle="Create posts with a featured image and rich text content.">
          <router-link class="btn btn-brand" :to="{ name: 'post-create' }"><i class="bi bi-plus-lg me-1"></i>New post</router-link>
        </PageHeader>
        <div class="card panel-card mb-4">
          <div class="card-body">
            <form class="row g-2 align-items-end" @submit.prevent="load" novalidate>
              <div class="col-lg-3 col-md-6">
                <label class="form-label small text-secondary mb-1" for="post-search">Search</label>
                <input id="post-search" v-model="q" class="form-control" placeholder="Search posts" maxlength="100">
              </div>
              <div class="col-lg-2 col-md-6">
                <label class="form-label small text-secondary mb-1" for="post-status">Status</label>
                <select id="post-status" v-model="status" class="form-select">
                  <option value="">All statuses</option>
                  <option value="published">Published</option>
                  <option value="draft">Draft</option>
                </select>
              </div>
              <div class="col-lg-2 col-md-6">
                <label class="form-label small text-secondary mb-1" for="post-date-from">From date</label>
                <input id="post-date-from" v-model="dateFrom" type="date" :class="invalidClass(errors, 'date_from')">
                <div v-if="errors.date_from" class="invalid-feedback">{{ errors.date_from }}</div>
              </div>
              <div class="col-lg-2 col-md-6">
                <label class="form-label small text-secondary mb-1" for="post-date-to">To date</label>
                <input id="post-date-to" v-model="dateTo" type="date" :class="invalidClass(errors, 'date_to')">
                <div v-if="errors.date_to" class="invalid-feedback">{{ errors.date_to }}</div>
              </div>
              <div class="col-lg-3 col-md-12 d-flex gap-2">
                <button class="btn btn-outline-secondary flex-fill">Filter</button>
                <button type="button" class="btn btn-outline-secondary flex-fill" @click="resetFilters">Reset</button>
              </div>
            </form>
          </div>
        </div>
        <div class="card panel-card">
          <div class="card-body">
            <div v-if="loading" class="text-secondary">Loading posts...</div>
            <EmptyState v-else-if="!items.length" icon="bi-journal-text" title="No posts found" message="Try another search or date range, or create a new post." />
            <div v-else class="table-responsive">
              <table class="table align-middle mb-0">
                <thead><tr><th>Post</th><th>Author</th><th>Status</th><th>Created</th><th>Updated</th><th></th></tr></thead>
                <tbody>
                  <tr v-for="post in items" :key="post.id">
                    <td>
                      <div class="d-flex align-items-center gap-3">
                        <img v-if="post.featured_image" :src="post.featured_image" :alt="post.title" style="width:72px;height:48px;object-fit:cover;border-radius:.5rem;">
                        <div>
                          <router-link :to="{ name: 'post-detail', params: { id: post.id } }" class="fw-semibold">{{ post.title }}</router-link>
                          <div class="small text-secondary">{{ post.excerpt }}</div>
                        </div>
                      </div>
                    </td>
                    <td>{{ post.author_name }}</td>
                    <td><span class="badge" :class="post.status === 'published' ? 'text-bg-success' : 'text-bg-secondary'">{{ post.status }}</span></td>
                    <td>{{ formatDate(post.created_at) }}</td>
                    <td>{{ formatDate(post.updated_at) }}</td>
                    <td class="text-end" v-if="isAdmin">
                      <router-link class="btn btn-sm btn-outline-primary me-1" :to="{ name: 'post-edit', params: { id: post.id } }">Edit</router-link>
                      <button class="btn btn-sm btn-outline-danger" @click="pendingDelete = post">Delete</button>
                    </td>
                    <td v-else></td>
                  </tr>
                </tbody>
              </table>
            </div>
          </div>
        </div>
        <ConfirmModal :show="Boolean(pendingDelete)" title="Delete post" :message="pendingDelete ? 'Delete ' + pendingDelete.title + '?' : ''" @cancel="pendingDelete = null" @confirm="confirmDelete" />
      </div>
    `,
  };

  const PostFormView = {
    components: { PageHeader, WysiwygEditor },
    data() {
      return {
        form: { title: '', excerpt: '', content: '', status: 'draft' },
        file: null,
        preview: '',
        loading: false,
        error: '',
        errors: {},
      };
    },
    computed: {
      isEdit() { return Boolean(this.$route.params.id); },
      isAdmin() { return useAuthStore().isAdmin; },
    },
    async mounted() {
      if (this.isEdit && !this.isAdmin) {
        this.$router.replace({ name: 'posts' });
        return;
      }
      if (this.isEdit) {
        const payload = await DemoApi.get('/posts/' + this.$route.params.id);
        this.form = {
          title: payload.data.title,
          excerpt: payload.data.excerpt || '',
          content: payload.data.content || '',
          status: payload.data.status,
        };
        this.preview = payload.data.featured_image || '';
      }
    },
    methods: {
      invalidClass,
      onFile(event) {
        this.file = event.target.files[0] || null;
        this.preview = this.file ? URL.createObjectURL(this.file) : this.preview;
      },
      validate() {
        const { rules, collect } = DemoValidate;
        this.errors = collect({
          title: rules.required(this.form.title, 'Title') || rules.min(this.form.title, 3, 'Title') || rules.max(this.form.title, 220, 'Title'),
          excerpt: rules.max(this.form.excerpt, 400, 'Excerpt'),
          content: rules.content(this.form.content),
          status: rules.inList(this.form.status, ['draft', 'published'], 'Status'),
          featured_image: rules.image(this.file, !this.isEdit && !this.preview),
        });
        return Object.keys(this.errors).length === 0;
      },
      async submit() {
        this.error = '';
        if (!this.validate()) return;
        this.loading = true;
        const body = new FormData();
        body.append('title', this.form.title);
        body.append('excerpt', this.form.excerpt);
        body.append('content', this.form.content);
        body.append('status', this.form.status);
        if (this.file) body.append('featured_image', this.file);
        try {
          if (this.isEdit) {
            await DemoApi.post('/posts/' + this.$route.params.id, body);
            useUiStore().notify('Post updated.');
          } else {
            await DemoApi.post('/posts', body);
            useUiStore().notify('Post created.');
          }
          this.$router.push({ name: 'posts' });
        } catch (error) {
          this.error = error.message;
          this.errors = applyServerErrors(error);
        } finally {
          this.loading = false;
        }
      },
    },
    template: `
      <div>
        <PageHeader :title="isEdit ? 'Edit post' : 'Create post'" subtitle="Use the WYSIWYG editor and attach a featured image." />
        <div class="card panel-card">
          <div class="card-body">
            <div v-if="error" class="alert alert-danger">{{ error }}</div>
            <form @submit.prevent="submit" novalidate>
              <div class="row g-3">
                <div class="col-lg-8">
                  <div class="mb-3">
                    <label class="form-label">Title</label>
                    <input v-model="form.title" :class="invalidClass(errors, 'title')" maxlength="220">
                    <div v-if="errors.title" class="invalid-feedback">{{ errors.title }}</div>
                  </div>
                  <div class="mb-3">
                    <label class="form-label">Excerpt</label>
                    <textarea v-model="form.excerpt" :class="invalidClass(errors, 'excerpt')" rows="2" maxlength="400"></textarea>
                    <div v-if="errors.excerpt" class="invalid-feedback">{{ errors.excerpt }}</div>
                  </div>
                  <div class="mb-3">
                    <label class="form-label">Content</label>
                    <WysiwygEditor v-model="form.content" :class="{ 'is-invalid': errors.content }" />
                    <div v-if="errors.content" class="invalid-feedback d-block">{{ errors.content }}</div>
                  </div>
                </div>
                <div class="col-lg-4">
                  <div class="mb-3">
                    <label class="form-label">Status</label>
                    <select v-model="form.status" :class="invalidClass(errors, 'status', 'form-select')">
                      <option value="draft">Draft</option>
                      <option value="published">Published</option>
                    </select>
                    <div v-if="errors.status" class="invalid-feedback">{{ errors.status }}</div>
                  </div>
                  <div class="mb-3">
                    <label class="form-label">Feature image</label>
                    <input type="file" :class="invalidClass(errors, 'featured_image')" accept=".jpg,.jpeg,.png,.webp,.gif,.svg,image/*" @change="onFile">
                    <div class="form-text">Required for new posts. JPG, PNG, WEBP, GIF, or SVG up to 5 MB.</div>
                    <div v-if="errors.featured_image" class="invalid-feedback d-block">{{ errors.featured_image }}</div>
                  </div>
                  <img v-if="preview" :src="preview" alt="Feature image preview" class="featured-preview w-100 mb-3">
                  <button class="btn btn-brand w-100" :disabled="loading">{{ loading ? 'Saving...' : 'Save post' }}</button>
                </div>
              </div>
            </form>
          </div>
        </div>
      </div>
    `,
  };

  const PostDetailView = {
    components: { PageHeader },
    data() { return { post: null, loading: true }; },
    computed: { isAdmin() { return useAuthStore().isAdmin; } },
    async mounted() {
      try {
        const payload = await DemoApi.get('/posts/' + this.$route.params.id);
        this.post = payload.data;
      } catch (error) {
        useUiStore().notify(error.message, 'danger');
      } finally {
        this.loading = false;
      }
    },
    methods: { formatDate },
    template: `
      <div>
        <div v-if="loading" class="text-secondary">Loading post...</div>
        <div v-else-if="post">
          <PageHeader :title="post.title" :subtitle="post.author_name + ' · ' + formatDate(post.created_at)">
            <router-link class="btn btn-outline-secondary" :to="{ name: 'posts' }">Back</router-link>
            <router-link v-if="isAdmin" class="btn btn-brand" :to="{ name: 'post-edit', params: { id: post.id } }">Edit</router-link>
          </PageHeader>
          <div class="card panel-card">
            <img v-if="post.featured_image" :src="post.featured_image" :alt="post.title" class="w-100" style="max-height:360px;object-fit:cover;">
            <div class="card-body">
              <span class="badge mb-3" :class="post.status === 'published' ? 'text-bg-success' : 'text-bg-secondary'">{{ post.status }}</span>
              <p class="lead">{{ post.excerpt }}</p>
              <div class="post-body" v-html="post.content"></div>
            </div>
          </div>
        </div>
      </div>
    `,
  };

  const UserListView = {
    components: { PageHeader, ConfirmModal, EmptyState },
    data() { return { items: [], q: '', loading: true, pendingDelete: null }; },
    computed: { isAdmin() { return useAuthStore().isAdmin; } },
    async mounted() { await this.load(); },
    methods: {
      formatDate,
      async load() {
        this.loading = true;
        try {
          const payload = await DemoApi.get('/users' + (this.q ? '?q=' + encodeURIComponent(this.q) : ''));
          this.items = payload.data;
        } catch (error) {
          useUiStore().notify(error.message, 'danger');
        } finally {
          this.loading = false;
        }
      },
      async confirmDelete() {
        try {
          await DemoApi.del('/users/' + this.pendingDelete.id);
          useUiStore().notify('User deleted.');
          this.pendingDelete = null;
          await this.load();
        } catch (error) {
          useUiStore().notify(error.message, 'danger');
        }
      },
    },
    template: `
      <div>
        <PageHeader title="Users" subtitle="View accounts and create new users. Administrators can edit or delete.">
          <router-link class="btn btn-brand" :to="{ name: 'user-create' }"><i class="bi bi-person-plus me-1"></i>New user</router-link>
        </PageHeader>
        <div class="card panel-card mb-4">
          <div class="card-body">
            <form class="row g-2" @submit.prevent="load">
              <div class="col-md-8"><input v-model="q" class="form-control" placeholder="Search users" maxlength="100"></div>
              <div class="col-md-4"><button class="btn btn-outline-secondary w-100">Search</button></div>
            </form>
          </div>
        </div>
        <div class="card panel-card">
          <div class="card-body">
            <div v-if="loading" class="text-secondary">Loading users...</div>
            <EmptyState v-else-if="!items.length" icon="bi-people" title="No users found" message="Create a user account to continue." />
            <div v-else class="table-responsive">
              <table class="table mb-0">
                <thead><tr><th>Name</th><th>Email</th><th>Role</th><th>Modules</th><th>Status</th><th>Last login</th><th></th></tr></thead>
                <tbody>
                  <tr v-for="user in items" :key="user.id">
                    <td>{{ user.name }}</td>
                    <td>{{ user.email }}</td>
                    <td><span class="badge text-bg-light border">{{ user.role }}</span></td>
                    <td class="small">{{ (user.modules || []).join(', ') }}</td>
                    <td>{{ user.status }}</td>
                    <td>{{ formatDate(user.last_login_at) }}</td>
                    <td class="text-end" v-if="isAdmin">
                      <router-link class="btn btn-sm btn-outline-primary me-1" :to="{ name: 'user-edit', params: { id: user.id } }">Edit</router-link>
                      <button class="btn btn-sm btn-outline-danger" @click="pendingDelete = user">Delete</button>
                    </td>
                    <td v-else></td>
                  </tr>
                </tbody>
              </table>
            </div>
          </div>
        </div>
        <ConfirmModal :show="Boolean(pendingDelete)" title="Delete user" :message="pendingDelete ? 'Delete ' + pendingDelete.name + '?' : ''" @cancel="pendingDelete = null" @confirm="confirmDelete" />
      </div>
    `,
  };

  const UserFormView = {
    components: { PageHeader },
    data() {
      return {
        form: { name: '', email: '', password: '', password_confirmation: '', role: 'user', status: 'active', modules: ['dashboard', 'gallery', 'posts'] },
        moduleOptions: [
          { key: 'dashboard', label: 'Dashboard' },
          { key: 'gallery', label: 'Image Gallery' },
          { key: 'posts', label: 'Posts' },
          { key: 'users', label: 'Users' },
          { key: 'settings', label: 'Settings' },
          { key: 'api', label: 'REST API' },
        ],
        file: null,
        loading: false,
        error: '',
        errors: {},
      };
    },
    computed: {
      isEdit() { return Boolean(this.$route.params.id); },
      isAdmin() { return useAuthStore().isAdmin; },
    },
    async mounted() {
      if (this.isEdit && !this.isAdmin) {
        this.$router.replace({ name: 'users' });
        return;
      }
      if (this.isEdit) {
        const payload = await DemoApi.get('/users/' + this.$route.params.id);
        this.form = {
          name: payload.data.name,
          email: payload.data.email,
          password: '',
          password_confirmation: '',
          role: payload.data.role,
          status: payload.data.status,
          modules: payload.data.modules || ['dashboard', 'gallery', 'posts'],
        };
      }
    },
    methods: {
      invalidClass,
      onFile(event) { this.file = event.target.files[0] || null; },
      validate() {
        const { rules, collect } = DemoValidate;
        const passwordRequired = !this.isEdit;
        this.errors = collect({
          name: rules.required(this.form.name, 'Name') || rules.min(this.form.name, 2, 'Name') || rules.max(this.form.name, 120, 'Name') || rules.pattern(this.form.name, /^[\p{L}\p{M} .'-]+$/u, 'Name may contain letters, spaces, apostrophes, dots, and hyphens only.'),
          email: rules.email(this.form.email),
          password: rules.password(this.form.password, passwordRequired),
          password_confirmation: (passwordRequired || this.form.password) ? rules.match(this.form.password, this.form.password_confirmation, 'Password confirmation does not match.') : '',
          role: rules.inList(this.form.role, ['admin', 'user'], 'Role'),
          status: rules.inList(this.form.status, ['active', 'inactive'], 'Status'),
          modules: this.form.role === 'admin' || (this.form.modules && this.form.modules.length) ? '' : 'Select at least one module.',
          avatar: rules.image(this.file, false),
        });
        return Object.keys(this.errors).length === 0;
      },
      async submit() {
        this.error = '';
        if (!this.validate()) return;
        this.loading = true;
        const body = new FormData();
        Object.entries(this.form).forEach(([key, value]) => {
          if (key === 'modules') return;
          body.append(key, value);
        });
        body.append('modules', JSON.stringify(this.form.role === 'admin' ? this.moduleOptions.map((item) => item.key) : this.form.modules));
        if (this.file) body.append('avatar', this.file);
        try {
          if (this.isEdit) {
            await DemoApi.post('/users/' + this.$route.params.id, body);
            useUiStore().notify('User updated.');
          } else {
            await DemoApi.post('/users', body);
            useUiStore().notify('User created.');
          }
          this.$router.push({ name: 'users' });
        } catch (error) {
          this.error = error.message;
          this.errors = applyServerErrors(error);
        } finally {
          this.loading = false;
        }
      },
    },
    template: `
      <div>
        <PageHeader :title="isEdit ? 'Edit user' : 'Create user'" subtitle="Passwords must be at least 8 characters." />
        <div class="card panel-card">
          <div class="card-body">
            <div v-if="error" class="alert alert-danger">{{ error }}</div>
            <form @submit.prevent="submit" class="row g-3" novalidate>
              <div class="col-md-6">
                <label class="form-label">Name</label>
                <input v-model="form.name" :class="invalidClass(errors, 'name')" maxlength="120">
                <div v-if="errors.name" class="invalid-feedback">{{ errors.name }}</div>
              </div>
              <div class="col-md-6">
                <label class="form-label">Email</label>
                <input v-model="form.email" type="email" :class="invalidClass(errors, 'email')" maxlength="190">
                <div v-if="errors.email" class="invalid-feedback">{{ errors.email }}</div>
              </div>
              <div class="col-md-6">
                <label class="form-label">Password</label>
                <input v-model="form.password" type="password" :class="invalidClass(errors, 'password')" :placeholder="isEdit ? 'Leave blank to keep current password' : 'At least 8 characters with a letter and number'">
                <div v-if="errors.password" class="invalid-feedback">{{ errors.password }}</div>
              </div>
              <div class="col-md-6">
                <label class="form-label">Confirm password</label>
                <input v-model="form.password_confirmation" type="password" :class="invalidClass(errors, 'password_confirmation')" :placeholder="isEdit ? 'Required only when changing password' : ''">
                <div v-if="errors.password_confirmation" class="invalid-feedback">{{ errors.password_confirmation }}</div>
              </div>
              <div class="col-md-3">
                <label class="form-label">Role</label>
                <select v-model="form.role" :class="invalidClass(errors, 'role', 'form-select')" :disabled="!isAdmin">
                  <option value="user">User</option>
                  <option value="admin">Admin</option>
                </select>
                <div v-if="errors.role" class="invalid-feedback">{{ errors.role }}</div>
              </div>
              <div class="col-md-3">
                <label class="form-label">Status</label>
                <select v-model="form.status" :class="invalidClass(errors, 'status', 'form-select')">
                  <option value="active">Active</option>
                  <option value="inactive">Inactive</option>
                </select>
                <div v-if="errors.status" class="invalid-feedback">{{ errors.status }}</div>
              </div>
              <div class="col-md-6">
                <label class="form-label">Avatar</label>
                <input type="file" :class="invalidClass(errors, 'avatar')" accept=".jpg,.jpeg,.png,.webp,.gif,.svg,image/*" @change="onFile">
                <div v-if="errors.avatar" class="invalid-feedback d-block">{{ errors.avatar }}</div>
              </div>
              <div class="col-12" v-if="isAdmin">
                <label class="form-label">Module access</label>
                <div class="row g-2">
                  <div class="col-md-4" v-for="module in moduleOptions" :key="module.key">
                    <div class="form-check">
                      <input class="form-check-input" type="checkbox" :id="'module-' + module.key" :value="module.key" v-model="form.modules" :disabled="form.role === 'admin'">
                      <label class="form-check-label" :for="'module-' + module.key">{{ module.label }}</label>
                    </div>
                  </div>
                </div>
                <div class="form-text">Administrators receive every module. Other users only see the modules selected here.</div>
                <div v-if="errors.modules" class="invalid-feedback d-block">{{ errors.modules }}</div>
              </div>
              <div class="col-12"><button class="btn btn-brand" :disabled="loading">{{ loading ? 'Saving...' : 'Save user' }}</button></div>
            </form>
          </div>
        </div>
      </div>
    `,
  };

  const SettingListView = {
    components: { PageHeader, ConfirmModal, EmptyState },
    data() { return { items: [], loading: true, pendingDelete: null }; },
    computed: { isAdmin() { return useAuthStore().isAdmin; } },
    async mounted() { await this.load(); },
    methods: {
      async load() {
        this.loading = true;
        try {
          const payload = await DemoApi.get('/settings');
          this.items = payload.data;
        } catch (error) {
          useUiStore().notify(error.message, 'danger');
        } finally {
          this.loading = false;
        }
      },
      async confirmDelete() {
        try {
          await DemoApi.del('/settings/' + this.pendingDelete.id);
          useUiStore().notify('Setting deleted.');
          this.pendingDelete = null;
          await this.load();
        } catch (error) {
          useUiStore().notify(error.message, 'danger');
        }
      },
    },
    template: `
      <div>
        <PageHeader title="Settings" subtitle="Application configuration values grouped by purpose.">
          <router-link class="btn btn-brand" :to="{ name: 'setting-create' }"><i class="bi bi-plus-lg me-1"></i>New setting</router-link>
        </PageHeader>
        <div class="card panel-card">
          <div class="card-body">
            <div v-if="loading" class="text-secondary">Loading settings...</div>
            <EmptyState v-else-if="!items.length" icon="bi-sliders" title="No settings yet" message="Create the first configuration value." />
            <div v-else class="table-responsive">
              <table class="table mb-0">
                <thead><tr><th>Key</th><th>Value</th><th>Group</th><th>Description</th><th></th></tr></thead>
                <tbody>
                  <tr v-for="item in items" :key="item.id">
                    <td class="fw-semibold">{{ item.setting_key }}</td>
                    <td>{{ item.setting_value }}</td>
                    <td>{{ item.setting_group }}</td>
                    <td>{{ item.description }}</td>
                    <td class="text-end" v-if="isAdmin">
                      <router-link class="btn btn-sm btn-outline-primary me-1" :to="{ name: 'setting-edit', params: { id: item.id } }">Edit</router-link>
                      <button class="btn btn-sm btn-outline-danger" @click="pendingDelete = item">Delete</button>
                    </td>
                    <td v-else></td>
                  </tr>
                </tbody>
              </table>
            </div>
          </div>
        </div>
        <ConfirmModal :show="Boolean(pendingDelete)" title="Delete setting" :message="pendingDelete ? 'Delete ' + pendingDelete.setting_key + '?' : ''" @cancel="pendingDelete = null" @confirm="confirmDelete" />
      </div>
    `,
  };

  const SettingFormView = {
    components: { PageHeader },
    data() {
      return {
        form: { setting_key: '', setting_value: '', setting_group: 'general', description: '' },
        loading: false,
        error: '',
        errors: {},
      };
    },
    computed: {
      isEdit() { return Boolean(this.$route.params.id); },
      isAdmin() { return useAuthStore().isAdmin; },
    },
    async mounted() {
      if (this.isEdit && !this.isAdmin) {
        this.$router.replace({ name: 'settings' });
        return;
      }
      if (this.isEdit) {
        const payload = await DemoApi.get('/settings/' + this.$route.params.id);
        this.form = {
          setting_key: payload.data.setting_key,
          setting_value: payload.data.setting_value || '',
          setting_group: payload.data.setting_group,
          description: payload.data.description || '',
        };
      }
    },
    methods: {
      invalidClass,
      validate() {
        const { rules, collect } = DemoValidate;
        this.errors = collect({
          setting_key: rules.required(this.form.setting_key, 'Key') || rules.max(this.form.setting_key, 120, 'Key') || rules.pattern(this.form.setting_key, /^[a-z0-9_.-]+$/, 'Use a lowercase key with letters, numbers, dots, dashes, or underscores.'),
          setting_value: rules.required(this.form.setting_value, 'Value') || rules.max(this.form.setting_value, 2000, 'Value'),
          setting_group: rules.required(this.form.setting_group, 'Group') || rules.max(this.form.setting_group, 80, 'Group') || rules.pattern(this.form.setting_group, /^[a-z0-9_-]+$/, 'Group may contain lowercase letters, numbers, dashes, or underscores.'),
          description: rules.max(this.form.description, 255, 'Description'),
        });
        return Object.keys(this.errors).length === 0;
      },
      async submit() {
        this.error = '';
        if (!this.validate()) return;
        this.loading = true;
        try {
          if (this.isEdit) {
            await DemoApi.put('/settings/' + this.$route.params.id, this.form);
            useUiStore().notify('Setting updated.');
          } else {
            await DemoApi.post('/settings', this.form);
            useUiStore().notify('Setting created.');
          }
          this.$router.push({ name: 'settings' });
        } catch (error) {
          this.error = error.message;
          this.errors = applyServerErrors(error);
        } finally {
          this.loading = false;
        }
      },
    },
    template: `
      <div>
        <PageHeader :title="isEdit ? 'Edit setting' : 'Create setting'" subtitle="Keys should be lowercase and unique." />
        <div class="card panel-card">
          <div class="card-body">
            <div v-if="error" class="alert alert-danger">{{ error }}</div>
            <form @submit.prevent="submit" class="row g-3" novalidate>
              <div class="col-md-6">
                <label class="form-label">Key</label>
                <input v-model="form.setting_key" :class="invalidClass(errors, 'setting_key')" maxlength="120">
                <div v-if="errors.setting_key" class="invalid-feedback">{{ errors.setting_key }}</div>
              </div>
              <div class="col-md-6">
                <label class="form-label">Group</label>
                <input v-model="form.setting_group" :class="invalidClass(errors, 'setting_group')" maxlength="80">
                <div v-if="errors.setting_group" class="invalid-feedback">{{ errors.setting_group }}</div>
              </div>
              <div class="col-12">
                <label class="form-label">Value</label>
                <textarea v-model="form.setting_value" :class="invalidClass(errors, 'setting_value')" rows="3" maxlength="2000"></textarea>
                <div v-if="errors.setting_value" class="invalid-feedback">{{ errors.setting_value }}</div>
              </div>
              <div class="col-12">
                <label class="form-label">Description</label>
                <input v-model="form.description" :class="invalidClass(errors, 'description')" maxlength="255">
                <div v-if="errors.description" class="invalid-feedback">{{ errors.description }}</div>
              </div>
              <div class="col-12"><button class="btn btn-brand" :disabled="loading">{{ loading ? 'Saving...' : 'Save setting' }}</button></div>
            </form>
          </div>
        </div>
      </div>
    `,
  };

  const GalleryCategoryListView = {
    components: { PageHeader, ConfirmModal, EmptyState },
    data() {
      return { items: [], loading: true, pendingDelete: null };
    },
    computed: { isAdmin() { return useAuthStore().isAdmin; } },
    async mounted() { await this.load(); },
    methods: {
      async load() {
        this.loading = true;
        try {
          const payload = await DemoApi.get('/gallery/categories');
          this.items = payload.data;
        } catch (error) {
          useUiStore().notify(error.message, 'danger');
        } finally {
          this.loading = false;
        }
      },
      async confirmDelete() {
        try {
          await DemoApi.del('/gallery/categories/' + this.pendingDelete.id);
          useUiStore().notify('Category deleted.');
          this.pendingDelete = null;
          await this.load();
        } catch (error) {
          useUiStore().notify(error.message, 'danger');
        }
      },
    },
    template: `
      <div>
        <PageHeader title="Gallery Categories" subtitle="Organize gallery images into categories used by the app and REST API.">
          <router-link v-if="isAdmin" class="btn btn-brand" :to="{ name: 'gallery-category-create' }">New category</router-link>
        </PageHeader>
        <div class="card panel-card">
          <div class="card-body">
            <div v-if="loading" class="text-secondary">Loading categories...</div>
            <EmptyState v-else-if="!items.length" icon="bi-tags" title="No categories yet" message="Create a category before uploading gallery images." />
            <div v-else class="table-responsive">
              <table class="table mb-0">
                <thead><tr><th>Name</th><th>Slug</th><th>Images</th><th>Status</th><th></th></tr></thead>
                <tbody>
                  <tr v-for="category in items" :key="category.id">
                    <td>
                      <div class="fw-semibold">{{ category.name }}</div>
                      <div class="small text-secondary">{{ category.description || 'No description' }}</div>
                    </td>
                    <td>{{ category.slug }}</td>
                    <td>{{ category.image_count }}</td>
                    <td>{{ category.status }}</td>
                    <td class="text-end" v-if="isAdmin">
                      <router-link class="btn btn-sm btn-outline-primary me-1" :to="{ name: 'gallery-category-edit', params: { id: category.id } }">Edit</router-link>
                      <button class="btn btn-sm btn-outline-danger" @click="pendingDelete = category">Delete</button>
                    </td>
                    <td v-else></td>
                  </tr>
                </tbody>
              </table>
            </div>
          </div>
        </div>
        <ConfirmModal :show="Boolean(pendingDelete)" title="Delete category" :message="pendingDelete ? 'Delete ' + pendingDelete.name + '?' : ''" @cancel="pendingDelete = null" @confirm="confirmDelete" />
      </div>
    `,
  };

  const GalleryCategoryFormView = {
    components: { PageHeader },
    data() {
      return {
        form: { name: '', slug: '', description: '', status: 'active' },
        loading: false,
        error: '',
        errors: {},
      };
    },
    computed: {
      isEdit() { return Boolean(this.$route.params.id); },
    },
    async mounted() {
      if (this.isEdit) {
        const payload = await DemoApi.get('/gallery/categories/' + this.$route.params.id);
        this.form = {
          name: payload.data.name,
          slug: payload.data.slug,
          description: payload.data.description || '',
          status: payload.data.status,
        };
      }
    },
    methods: {
      invalidClass,
      validate() {
        const { rules, collect } = DemoValidate;
        this.errors = collect({
          name: rules.required(this.form.name, 'Name') || rules.min(this.form.name, 2, 'Name') || rules.max(this.form.name, 120, 'Name'),
          slug: rules.max(this.form.slug, 140, 'Slug') || rules.pattern(this.form.slug, /^[a-z0-9]+(?:-[a-z0-9]+)*$/, 'Slug may contain lowercase letters, numbers, and hyphens.'),
          description: rules.max(this.form.description, 400, 'Description'),
          status: rules.inList(this.form.status, ['active', 'inactive'], 'Status'),
        });
        return Object.keys(this.errors).length === 0;
      },
      async submit() {
        this.error = '';
        if (!this.validate()) return;
        this.loading = true;
        try {
          if (this.isEdit) {
            await DemoApi.put('/gallery/categories/' + this.$route.params.id, this.form);
            useUiStore().notify('Category updated.');
          } else {
            await DemoApi.post('/gallery/categories', this.form);
            useUiStore().notify('Category created.');
          }
          this.$router.push({ name: 'gallery-categories' });
        } catch (error) {
          this.error = error.message;
          this.errors = applyServerErrors(error);
        } finally {
          this.loading = false;
        }
      },
    },
    template: `
      <div>
        <PageHeader :title="isEdit ? 'Edit category' : 'Create category'" subtitle="Active categories can be assigned to gallery images." />
        <div class="card panel-card">
          <div class="card-body">
            <div v-if="error" class="alert alert-danger">{{ error }}</div>
            <form @submit.prevent="submit" class="row g-3" novalidate>
              <div class="col-md-6">
                <label class="form-label">Name</label>
                <input v-model="form.name" :class="invalidClass(errors, 'name')" maxlength="120">
                <div v-if="errors.name" class="invalid-feedback">{{ errors.name }}</div>
              </div>
              <div class="col-md-6">
                <label class="form-label">Slug</label>
                <input v-model="form.slug" :class="invalidClass(errors, 'slug')" maxlength="140" placeholder="Generated from the name if left blank">
                <div v-if="errors.slug" class="invalid-feedback">{{ errors.slug }}</div>
              </div>
              <div class="col-12">
                <label class="form-label">Description</label>
                <textarea v-model="form.description" :class="invalidClass(errors, 'description')" rows="3" maxlength="400"></textarea>
                <div v-if="errors.description" class="invalid-feedback">{{ errors.description }}</div>
              </div>
              <div class="col-md-4">
                <label class="form-label">Status</label>
                <select v-model="form.status" :class="invalidClass(errors, 'status', 'form-select')">
                  <option value="active">Active</option>
                  <option value="inactive">Inactive</option>
                </select>
                <div v-if="errors.status" class="invalid-feedback">{{ errors.status }}</div>
              </div>
              <div class="col-12"><button class="btn btn-brand" :disabled="loading">{{ loading ? 'Saving...' : 'Save category' }}</button></div>
            </form>
          </div>
        </div>
      </div>
    `,
  };

  const RestApiView = {
    components: { PageHeader, ConfirmModal, EmptyState },
    data() {
      return {
        settings: { rest_api_enabled: true, rest_api_gallery_enabled: true, rest_api_posts_enabled: true },
        tokens: [],
        form: { name: '', modules: ['gallery', 'posts'], can_write: false, expires_at: '' },
        createdToken: '',
        loading: true,
        saving: false,
        creating: false,
        errors: {},
        pendingRevoke: null,
      };
    },
    async mounted() { await this.load(); },
    methods: {
      formatDate,
      invalidClass,
      async load() {
        this.loading = true;
        try {
          const [settings, tokens] = await Promise.all([
            DemoApi.get('/rest-api/settings'),
            DemoApi.get('/rest-api/tokens'),
          ]);
          this.settings = settings.data;
          this.tokens = tokens.data;
        } catch (error) {
          useUiStore().notify(error.message, 'danger');
        } finally {
          this.loading = false;
        }
      },
      async saveSettings() {
        this.saving = true;
        try {
          const payload = await DemoApi.put('/rest-api/settings', this.settings);
          this.settings = payload.data;
          useUiStore().notify('REST API settings updated.');
        } catch (error) {
          useUiStore().notify(error.message, 'danger');
        } finally {
          this.saving = false;
        }
      },
      validateToken() {
        const { rules, collect } = DemoValidate;
        this.errors = collect({
          name: rules.required(this.form.name, 'Name') || rules.min(this.form.name, 3, 'Name') || rules.max(this.form.name, 120, 'Name'),
          modules: this.form.modules.length ? '' : 'Select at least one REST API module.',
          expires_at: rules.date(this.form.expires_at, 'Expiry date'),
        });
        return Object.keys(this.errors).length === 0;
      },
      async createToken() {
        if (!this.validateToken()) return;
        this.creating = true;
        this.createdToken = '';
        try {
          const payload = await DemoApi.post('/rest-api/tokens', this.form);
          this.createdToken = payload.data.token;
          this.form = { name: '', modules: ['gallery', 'posts'], can_write: false, expires_at: '' };
          useUiStore().notify(payload.message);
          await this.load();
        } catch (error) {
          this.errors = applyServerErrors(error);
          useUiStore().notify(error.message, 'danger');
        } finally {
          this.creating = false;
        }
      },
      async confirmRevoke() {
        try {
          await DemoApi.del('/rest-api/tokens/' + this.pendingRevoke.id);
          useUiStore().notify('API token revoked.');
          this.pendingRevoke = null;
          await this.load();
        } catch (error) {
          useUiStore().notify(error.message, 'danger');
        }
      },
    },
    template: `
      <div>
        <PageHeader title="REST API" subtitle="Administrators control API access, module availability, and tokens for gallery and posts." />
        <div v-if="loading" class="text-secondary">Loading REST API settings...</div>
        <div v-else class="row g-4">
          <div class="col-lg-5">
            <div class="card panel-card mb-4">
              <div class="card-body">
                <h2 class="h5 mb-3">Service access</h2>
                <div class="form-check form-switch mb-2">
                  <input class="form-check-input" type="checkbox" id="rest-enabled" v-model="settings.rest_api_enabled">
                  <label class="form-check-label" for="rest-enabled">Enable REST API service</label>
                </div>
                <div class="form-check form-switch mb-2">
                  <input class="form-check-input" type="checkbox" id="rest-gallery" v-model="settings.rest_api_gallery_enabled" :disabled="!settings.rest_api_enabled">
                  <label class="form-check-label" for="rest-gallery">Gallery module</label>
                </div>
                <div class="form-check form-switch mb-3">
                  <input class="form-check-input" type="checkbox" id="rest-posts" v-model="settings.rest_api_posts_enabled" :disabled="!settings.rest_api_enabled">
                  <label class="form-check-label" for="rest-posts">Posts module</label>
                </div>
                <button class="btn btn-brand" @click="saveSettings" :disabled="saving">{{ saving ? 'Saving...' : 'Save access' }}</button>
              </div>
            </div>
            <div class="card panel-card">
              <div class="card-body">
                <h2 class="h5 mb-3">Create API token</h2>
                <div v-if="createdToken" class="alert alert-success">
                  Copy this token now: <code>{{ createdToken }}</code>
                </div>
                <form @submit.prevent="createToken" novalidate>
                  <div class="mb-3">
                    <label class="form-label">Token name</label>
                    <input v-model="form.name" :class="invalidClass(errors, 'name')" maxlength="120">
                    <div v-if="errors.name" class="invalid-feedback">{{ errors.name }}</div>
                  </div>
                  <div class="mb-3">
                    <label class="form-label">Modules</label>
                    <div class="form-check"><input class="form-check-input" type="checkbox" value="gallery" v-model="form.modules" id="token-gallery"><label class="form-check-label" for="token-gallery">Gallery</label></div>
                    <div class="form-check"><input class="form-check-input" type="checkbox" value="posts" v-model="form.modules" id="token-posts"><label class="form-check-label" for="token-posts">Posts</label></div>
                    <div v-if="errors.modules" class="invalid-feedback d-block">{{ errors.modules }}</div>
                  </div>
                  <div class="form-check mb-3">
                    <input class="form-check-input" type="checkbox" id="token-write" v-model="form.can_write">
                    <label class="form-check-label" for="token-write">Allow create, update, and delete</label>
                  </div>
                  <div class="mb-3">
                    <label class="form-label">Expiry date</label>
                    <input v-model="form.expires_at" type="date" :class="invalidClass(errors, 'expires_at')">
                    <div v-if="errors.expires_at" class="invalid-feedback">{{ errors.expires_at }}</div>
                  </div>
                  <button class="btn btn-brand" :disabled="creating">{{ creating ? 'Creating...' : 'Create token' }}</button>
                </form>
              </div>
            </div>
          </div>
          <div class="col-lg-7">
            <div class="card panel-card mb-4">
              <div class="card-body">
                <h2 class="h5 mb-3">API tokens</h2>
                <EmptyState v-if="!tokens.length" icon="bi-key" title="No API tokens" message="Create a token to call the gallery and posts REST API." />
                <div v-else class="table-responsive">
                  <table class="table mb-0">
                    <thead><tr><th>Name</th><th>Modules</th><th>Access</th><th>Status</th><th></th></tr></thead>
                    <tbody>
                      <tr v-for="token in tokens" :key="token.id">
                        <td>
                          <div class="fw-semibold">{{ token.name }}</div>
                          <div class="small text-secondary">{{ token.token_prefix }}… · {{ token.created_by_name }}</div>
                        </td>
                        <td>{{ token.modules.join(', ') }}</td>
                        <td>{{ token.can_write ? 'Write' : 'Read' }}</td>
                        <td>{{ token.status }}</td>
                        <td class="text-end">
                          <button v-if="token.status === 'active'" class="btn btn-sm btn-outline-danger" @click="pendingRevoke = token">Revoke</button>
                        </td>
                      </tr>
                    </tbody>
                  </table>
                </div>
              </div>
            </div>
            <div class="card panel-card">
              <div class="card-body">
                <h2 class="h5 mb-3">Endpoints</h2>
                <p class="small text-secondary">Send <code>X-Api-Key</code> or <code>Authorization: Bearer &lt;token&gt;</code>. JWT users need administrator access or the REST API module plus the requested module.</p>
                <ul class="small mb-0">
                  <li><code>GET /api/v1</code></li>
                  <li><code>GET /api/v1/gallery/categories</code></li>
                  <li><code>GET|POST /api/v1/gallery</code></li>
                  <li><code>GET|PUT|DELETE /api/v1/gallery/{id}</code></li>
                  <li><code>GET|POST /api/v1/posts</code></li>
                  <li><code>GET|PUT|DELETE /api/v1/posts/{id}</code></li>
                </ul>
              </div>
            </div>
          </div>
        </div>
        <ConfirmModal :show="Boolean(pendingRevoke)" title="Revoke token" confirm-label="Revoke" :message="pendingRevoke ? 'Revoke ' + pendingRevoke.name + '?' : ''" @cancel="pendingRevoke = null" @confirm="confirmRevoke" />
      </div>
    `,
  };

  const NotFoundView = {
    template: `
      <div class="text-center py-5">
        <h1 class="h3">Page not found</h1>
        <router-link to="/" class="btn btn-brand mt-3">Go to dashboard</router-link>
      </div>
    `,
  };

  window.DemoViews = {
    LoginView,
    DashboardView,
    GalleryListView,
    GalleryFormView,
    GalleryCategoryListView,
    GalleryCategoryFormView,
    PostListView,
    PostFormView,
    PostDetailView,
    UserListView,
    UserFormView,
    SettingListView,
    SettingFormView,
    RestApiView,
    NotFoundView,
  };
})(window);
