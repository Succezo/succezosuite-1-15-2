// Attach the session CSRF token to same-origin fetch mutations.
(() => {
  const original = window.fetch.bind(window);
  window.fetch = (input, options = {}) => {
    const url = new URL(typeof input === 'string' ? input : input.url, location.href);
    const method = (options.method || (input instanceof Request ? input.method : 'GET')).toUpperCase();
    if (url.origin === location.origin && !['GET', 'HEAD', 'OPTIONS'].includes(method)) {
      const headers = new Headers(options.headers || (input instanceof Request ? input.headers : undefined));
      const token = document.querySelector('meta[name="csrf-token"]')?.content;
      if (token) headers.set('X-CSRF-Token', token);
      options = { ...options, headers };
    }
    return original(input, options);
  };
})();
