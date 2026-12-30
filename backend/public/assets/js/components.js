(function (window) {
  const { useUiStore } = DemoStores;

  const ToastStack = {
    setup() {
      return { ui: useUiStore() };
    },
    template: `
      <div class="toast-container position-fixed top-0 end-0 p-3" style="z-index: 1080;">
        <div v-for="toast in ui.toasts" :key="toast.id" class="toast show align-items-center border-0" :class="'text-bg-' + toast.variant">
          <div class="d-flex">
            <div class="toast-body">{{ toast.message }}</div>
            <button type="button" class="btn-close btn-close-white me-2 m-auto" @click="ui.dismiss(toast.id)"></button>
          </div>
        </div>
      </div>
    `,
  };

  const ConfirmModal = {
    props: {
      show: Boolean,
      title: { type: String, default: 'Please confirm' },
      message: { type: String, default: 'Are you sure?' },
      confirmLabel: { type: String, default: 'Delete' },
    },
    emits: ['cancel', 'confirm'],
    template: `
      <div v-if="show" class="modal fade show d-block" tabindex="-1" style="background: rgba(15,23,42,.45);">
        <div class="modal-dialog modal-dialog-centered">
          <div class="modal-content border-0 shadow">
            <div class="modal-header">
              <h5 class="modal-title">{{ title }}</h5>
              <button type="button" class="btn-close" @click="$emit('cancel')"></button>
            </div>
            <div class="modal-body">{{ message }}</div>
            <div class="modal-footer">
              <button class="btn btn-outline-secondary" @click="$emit('cancel')">Cancel</button>
              <button class="btn btn-danger" @click="$emit('confirm')">{{ confirmLabel }}</button>
            </div>
          </div>
        </div>
      </div>
    `,
  };

  const PageHeader = {
    props: {
      title: String,
      subtitle: String,
    },
    template: `
      <div class="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-4">
        <div>
          <h1 class="h3 mb-1">{{ title }}</h1>
          <p v-if="subtitle" class="text-secondary mb-0">{{ subtitle }}</p>
        </div>
        <div class="d-flex gap-2">
          <slot></slot>
        </div>
      </div>
    `,
  };

  const WysiwygEditor = {
    props: {
      modelValue: { type: String, default: '' },
    },
    emits: ['update:modelValue'],
    data() {
      return { quill: null };
    },
    mounted() {
      this.quill = new Quill(this.$refs.editor, {
        theme: 'snow',
        placeholder: 'Write the post content...',
        modules: {
          toolbar: [
            [{ header: [1, 2, 3, false] }],
            ['bold', 'italic', 'underline', 'strike'],
            [{ list: 'ordered' }, { list: 'bullet' }],
            ['blockquote', 'code-block', 'link'],
            ['clean'],
          ],
        },
      });
      this.quill.root.innerHTML = this.modelValue || '';
      this.quill.on('text-change', () => {
        this.$emit('update:modelValue', this.quill.root.innerHTML);
      });
    },
    watch: {
      modelValue(value) {
        if (!this.quill) return;
        const html = value || '';
        if (html !== this.quill.root.innerHTML) {
          this.quill.root.innerHTML = html;
        }
      },
    },
    beforeUnmount() {
      this.quill = null;
    },
    template: `
      <div class="wysiwyg">
        <div ref="editor"></div>
      </div>
    `,
  };

  const EmptyState = {
    props: {
      icon: { type: String, default: 'bi-inbox' },
      title: String,
      message: String,
    },
    template: `
      <div class="text-center py-5">
        <i class="bi display-6 text-secondary" :class="icon"></i>
        <h2 class="h5 mt-3">{{ title }}</h2>
        <p class="text-secondary mb-0">{{ message }}</p>
      </div>
    `,
  };

  window.DemoComponents = {
    ToastStack,
    ConfirmModal,
    PageHeader,
    WysiwygEditor,
    EmptyState,
  };
})(window);
