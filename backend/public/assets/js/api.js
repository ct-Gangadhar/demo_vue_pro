(function (window) {
  const TOKEN_KEY = 'demo_blogs_access_token';

  function getToken() {
    return sessionStorage.getItem(TOKEN_KEY);
  }

  function setToken(token) {
    if (token) {
      sessionStorage.setItem(TOKEN_KEY, token);
    } else {
      sessionStorage.removeItem(TOKEN_KEY);
    }
  }

  async function parseResponse(response) {
    const payload = await response.json().catch(() => ({
      success: false,
      message: 'Unexpected server response.',
    }));

    if (!response.ok || payload.success === false) {
      const error = new Error(payload.message || 'Request failed.');
      error.status = response.status;
      error.errors = payload.errors || {};
      throw error;
    }

    return payload;
  }

  async function refreshSession() {
    const response = await fetch('/api/auth/refresh', {
      method: 'POST',
      credentials: 'include',
      headers: { Accept: 'application/json' },
    });

    if (!response.ok) {
      setToken(null);
      return null;
    }

    const payload = await response.json();
    setToken(payload.data.access_token);
    return payload.data;
  }

  async function request(path, options = {}, retry = true) {
    const headers = Object.assign({ Accept: 'application/json' }, options.headers || {});
    const token = getToken();

    if (token) {
      headers.Authorization = 'Bearer ' + token;
    }

    if (options.body && !(options.body instanceof FormData) && !headers['Content-Type']) {
      headers['Content-Type'] = 'application/json';
    }

    const response = await fetch('/api' + path, {
      method: options.method || 'GET',
      credentials: 'include',
      headers,
      body: options.body,
    });

    if (response.status === 401 && retry && path !== '/auth/login' && path !== '/auth/refresh') {
      const refreshed = await refreshSession();
      if (refreshed) {
        return request(path, options, false);
      }
    }

    return parseResponse(response);
  }

  window.DemoApi = {
    getToken,
    setToken,
    refreshSession,
    get: (path) => request(path),
    post: (path, body) => request(path, { method: 'POST', body: body instanceof FormData ? body : JSON.stringify(body || {}) }),
    put: (path, body) => request(path, { method: 'PUT', body: body instanceof FormData ? body : JSON.stringify(body || {}) }),
    del: (path) => request(path, { method: 'DELETE' }),
  };
})(window);
