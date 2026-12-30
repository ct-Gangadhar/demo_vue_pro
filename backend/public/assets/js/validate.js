(function (window) {
  const IMAGE_TYPES = ['image/jpeg', 'image/png', 'image/webp', 'image/gif', 'image/svg+xml'];

  function trim(value) {
    return String(value ?? '').trim();
  }

  function stripHtml(value) {
    return trim(String(value ?? '').replace(/<[^>]*>/g, ' ').replace(/&nbsp;/g, ' '));
  }

  const rules = {
    required(value, label) {
      return trim(value) ? '' : label + ' is required.';
    },
    email(value) {
      const email = trim(value);
      if (!email) return 'Email is required.';
      if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) return 'Enter a valid email address.';
      if (email.length > 190) return 'Email must be 190 characters or fewer.';
      return '';
    },
    min(value, length, label) {
      const text = trim(value);
      return text && text.length < length ? label + ' must be at least ' + length + ' characters.' : '';
    },
    max(value, length, label) {
      return trim(value).length > length ? label + ' must be ' + length + ' characters or fewer.' : '';
    },
    password(value, required) {
      const password = String(value ?? '');
      if (!password) return required ? 'Password is required.' : '';
      if (password.length < 8) return 'Password must be at least 8 characters.';
      if (!/[A-Za-z]/.test(password) || !/\d/.test(password)) {
        return 'Password must include at least one letter and one number.';
      }
      return '';
    },
    match(value, other, message) {
      return String(value ?? '') === String(other ?? '') ? '' : message;
    },
    inList(value, allowed, label) {
      return allowed.includes(value) ? '' : label + ' is invalid.';
    },
    pattern(value, regex, message) {
      const text = trim(value);
      return text && !regex.test(text) ? message : '';
    },
    image(file, required) {
      if (!file) return required ? 'Please choose an image file.' : '';
      if (!IMAGE_TYPES.includes(file.type)) return 'Only JPG, PNG, WEBP, GIF, and SVG images are allowed.';
      if (file.size > 5 * 1024 * 1024) return 'Image must be 5 MB or smaller.';
      return '';
    },
    content(value) {
      return stripHtml(value) ? '' : 'Content is required.';
    },
    date(value, label) {
      const text = trim(value);
      if (!text) return '';
      if (!/^\d{4}-\d{2}-\d{2}$/.test(text)) return label + ' must be a valid date.';
      const [year, month, day] = text.split('-').map(Number);
      const date = new Date(year, month - 1, day);
      if (date.getFullYear() !== year || date.getMonth() !== month - 1 || date.getDate() !== day) {
        return label + ' must be a valid date.';
      }
      return '';
    },
  };

  function collect(checks) {
    const errors = {};
    Object.entries(checks).forEach(([field, message]) => {
      if (message) errors[field] = message;
    });
    return errors;
  }

  window.DemoValidate = { rules, collect, trim, stripHtml };
})(window);
