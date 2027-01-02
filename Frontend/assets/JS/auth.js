/* auth.js: the ONLY file that reads or writes the auth token. Load after config.js. */
(function () {
  const KEY = 'peownie_token';
  const { API_URL } = window.PEOWNIE_CONFIG;

  const getToken = () => localStorage.getItem(KEY);
  const clear = () => localStorage.removeItem(KEY);

  async function request(path, { method = 'GET', body } = {}) {
    const token = getToken();
    const res = await fetch(API_URL + path, {
      method,
      headers: {
        'Accept': 'application/json',
        ...(body && { 'Content-Type': 'application/json' }),
        ...(token && { 'Authorization': 'Bearer ' + token }),
      },
      body: body && JSON.stringify(body),
    });
    const json = await res.json().catch(() => ({}));
    if (!res.ok) {
      if (res.status === 401) clear(); // dead or expired token
      throw Object.assign(new Error(json.message || 'Request failed.'), { status: res.status });
    }
    return json.data;
  }

  async function login(email, password) {
    clear();
    const { token, user } = await request('/login', { method: 'POST', body: { email, password } });
    localStorage.setItem(KEY, token);
    return user;
  }

  async function register(name, email, password) {
    clear();
    const { token, user } = await request('/register', {
      method: 'POST',
      body: { name, email, password },
    });
    localStorage.setItem(KEY, token);
    return user;
  }

  async function logout() {
    try { await request('/logout', { method: 'POST' }); }
    finally { clear(); }
  }

  window.auth = {
  getToken,
  clear,
  login,
  register,
  logout,
  me: () => request('/me'),
  adminProducts: () => request('/admin/products'),
};
})();
