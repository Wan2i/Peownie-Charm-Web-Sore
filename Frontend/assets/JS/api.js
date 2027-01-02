/*
 * api.js — the ONLY file that talks to the backend.
 *
 * Expected Laravel contract (all under API_URL):
 *   GET    /products?category=&q=     -> { data: [Product] }
 *   GET    /products/{slug}           -> { data: Product }
 *   GET    /cart                      -> { data: Cart }
 *   POST   /cart/items                -> { data: Cart }   body: { product_id, quantity }
 *   PATCH  /cart/items/{product_id}   -> { data: Cart }   body: { quantity }
 *   DELETE /cart/items/{product_id}   -> { data: Cart }
 *
 * Product: { id, name, slug, description, price_cents, stock, badge,
 *            image_url, category: { name, slug } }
 * Cart:    { items: [{ product_id, name, slug, price_cents, image_url,
 *                      quantity, stock }], subtotal_cents, count }
 *
 * Every cart request sends the header X-Cart-Token. The frontend creates the
 * token once; Laravel should firstOrCreate() a cart with that token.
 */
(function () {

  //test ping
  fetch('http://localhost:8000/api/ping')
    .then(r => r.json())
    .then(console.log);

  const { API_URL, USE_MOCK } = window.PEOWNIE_CONFIG;

  // ---------- cart token ----------
  function getCartToken() {
    let token = null;
    try { token = localStorage.getItem('peownie_cart_token'); } catch (e) { }
    if (!token) {
      token = (crypto.randomUUID && crypto.randomUUID()) ||
        String(Date.now()) + Math.random().toString(16).slice(2);
      try { localStorage.setItem('peownie_cart_token', token); } catch (e) { }
    }
    return token;
  }

  // ---------- real API ----------
  async function request(path, options = {}) {
    const res = await fetch(API_URL + path, {
      ...options,
      headers: {
        'Accept': 'application/json',
        'Content-Type': 'application/json',
        'X-Cart-Token': getCartToken(),
        ...(window.auth.getToken() && { 'Authorization': 'Bearer ' + window.auth.getToken() }),
        ...(options.headers || {}),
      },
    });
    if (!res.ok) {
      let message = 'Something went wrong. Please try again.';
      try { const body = await res.json(); message = body.message || message; } catch (e) { }
      throw new Error(message);
    }
    if (res.status === 204) return null;
    const json = await res.json();
    return json.data !== undefined ? json.data : json;
  }

  const realApi = {
    getProducts({ category, q } = {}) {
      const params = new URLSearchParams();
      if (category && category !== 'all') params.set('category', category);
      if (q) params.set('q', q);
      const qs = params.toString();
      return request('/products' + (qs ? '?' + qs : ''));
    },
    getProduct: (slug) => request('/products/' + encodeURIComponent(slug)),
    getCategories: () => request('/categories'),
    getCart: () => request('/cart'),
    addToCart: (variantId, quantity = 1) =>
      request('/cart/items', { method: 'POST', body: JSON.stringify({ variant_id: variantId, quantity }) }),
    updateCartItem: (productId, quantity) =>
      request('/cart/items/' + productId, { method: 'PATCH', body: JSON.stringify({ quantity }) }),
    removeCartItem: (productId) =>
      request('/cart/items/' + productId, { method: 'DELETE' }),
    checkout:(data) => request('/checkout', { method: 'POST', body: JSON.stringify(data) }),
    getOrder:(id, email) => request('/orders/'+id+'?email='+encodeURIComponent(email)),
  };

  // ---------- mock API (works with no backend) ----------
  const MOCK_PRODUCTS = [
    { id: 1, name: 'Sweetheart Bracelet', slug: 'sweetheart-bracelet', description: 'A little pink heart, pretty pearls, and a whole lot of charm.', price_cents: 1800, stock: 5, badge: 'Bestseller', image_url: null, category: { name: 'Bracelets', slug: 'bracelets' } },
    { id: 2, name: 'Petal Phone Charm', slug: 'petal-phone-charm', description: 'Tiny flowers and pearls to brighten up your phone.', price_cents: 1500, stock: 3, badge: 'Handmade', image_url: null, category: { name: 'Phone Charms', slug: 'phone-charms' } },
    { id: 3, name: 'Love Note Necklace', slug: 'love-note-necklace', description: 'A red glass heart on a delicate pearl chain.', price_cents: 2200, stock: 4, badge: 'New favorite', image_url: null, category: { name: 'Necklaces', slug: 'necklaces' } },
  ];

  const CART_KEY = 'peownie_mock_cart';
  const loadLines = () => { try { return JSON.parse(localStorage.getItem(CART_KEY)) || []; } catch (e) { return []; } };
  const saveLines = (lines) => { try { localStorage.setItem(CART_KEY, JSON.stringify(lines)); } catch (e) { } };
  const delay = (v) => new Promise((r) => setTimeout(() => r(v), 150));

  function buildCart(lines) {
    const items = lines
      .map((l) => {
        const p = MOCK_PRODUCTS.find((x) => x.id === l.product_id);
        return p && { product_id: p.id, name: p.name, slug: p.slug, price_cents: p.price_cents, image_url: p.image_url, quantity: l.quantity, stock: p.stock };
      })
      .filter(Boolean);
    return {
      items,
      subtotal_cents: items.reduce((s, i) => s + i.price_cents * i.quantity, 0),
      count: items.reduce((s, i) => s + i.quantity, 0),
    };
  }

  const mockApi = {
    getProducts({ category, q } = {}) {
      const term = (q || '').trim().toLowerCase();
      const list = MOCK_PRODUCTS.filter((p) =>
        (!category || category === 'all' || p.category.slug === category) &&
        (!term || (p.name + ' ' + p.description).toLowerCase().includes(term)));
      return delay(list);
    },
    getProduct(slug) {
      const p = MOCK_PRODUCTS.find((x) => x.slug === slug);
      return p ? delay(p) : Promise.reject(new Error('Product not found'));
    },
    getCart: () => delay(buildCart(loadLines())),
    addToCart(productId, quantity = 1) {
      const p = MOCK_PRODUCTS.find((x) => x.id === productId);
      if (!p) return Promise.reject(new Error('Product not found'));
      const lines = loadLines();
      const line = lines.find((l) => l.product_id === productId);
      const next = (line ? line.quantity : 0) + quantity;
      if (next > p.stock) return Promise.reject(new Error('Only ' + p.stock + ' available'));
      if (line) line.quantity = next; else lines.push({ product_id: productId, quantity });
      saveLines(lines);
      return delay(buildCart(lines));
    },
    updateCartItem(productId, quantity) {
      const p = MOCK_PRODUCTS.find((x) => x.id === productId);
      if (p && quantity > p.stock) return Promise.reject(new Error('Only ' + p.stock + ' available'));
      let lines = loadLines();
      lines = quantity <= 0
        ? lines.filter((l) => l.product_id !== productId)
        : lines.map((l) => (l.product_id === productId ? { ...l, quantity } : l));
      saveLines(lines);
      return delay(buildCart(lines));
    },
    removeCartItem(productId) {
      const lines = loadLines().filter((l) => l.product_id !== productId);
      saveLines(lines);
      return delay(buildCart(lines));
    },
  };

  window.api = USE_MOCK ? mockApi : realApi;
})();
