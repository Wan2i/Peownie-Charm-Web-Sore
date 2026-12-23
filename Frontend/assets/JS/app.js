(function () {
  const $ = (id) => document.getElementById(id);

  const CATEGORIES = [
    { slug: 'all', label: 'All pieces' },
    { slug: 'bracelets', label: 'Bracelets' },
    { slug: 'phone-charms', label: 'Phone Charms' },
    { slug: 'necklaces', label: 'Necklaces' },
  ];

  const state = { category: 'all', q: '', products: [], cart: { items: [], subtotal_cents: 0, count: 0 } };

  // ---------- helpers ----------
  const money = (cents) => 'RM ' + (cents / 100).toFixed(2);
  const esc = (s) => String(s == null ? '' : s).replace(/[&<>"']/g, (c) =>
    ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const imgStyle = (url) => (url ? `style="background-image:url('${encodeURI(url)}')"` : '');
  const placeholder = (url) => (url ? '' : '&hearts;');

  let toastTimer;
  function toast(msg) {
    const el = $('toast');
    el.textContent = msg;
    el.hidden = false;
    clearTimeout(toastTimer);
    toastTimer = setTimeout(() => { el.hidden = true; }, 2600);
  }

  function debounce(fn, ms) {
    let t;
    return (...args) => { clearTimeout(t); t = setTimeout(() => fn(...args), ms); };
  }

  // ---------- products ----------
  function renderPills() {
    $('pills').innerHTML = CATEGORIES.map((c) =>
      `<button class="pill${c.slug === state.category ? ' active' : ''}" data-cat="${c.slug}">${esc(c.label)}</button>`).join('');
  }

  function renderGrid() {
    const grid = $('grid');
    if (!state.products.length) {
      grid.innerHTML = '<p class="empty">No little somethings found. Try another search.</p>';
      return;
    }
    grid.innerHTML = state.products.map((p) => {
      const out = p.stock <= 0;
      return `
      <article class="card" data-slug="${esc(p.slug)}" tabindex="0" role="button" aria-label="View ${esc(p.name)}">
        <div class="card-img" ${imgStyle(p.image_url)}>${placeholder(p.image_url)}
          ${p.badge ? `<span class="badge">${esc(p.badge)}</span>` : ''}
          ${out ? '' : `<button class="add-fab" data-add="${p.id}" aria-label="Add ${esc(p.name)} to bag">+</button>`}
        </div>
        <div class="card-cat">${esc(p.category && p.category.name)}</div>
        <div class="card-row"><h3>${esc(p.name)}</h3><span class="price">${money(p.price_cents)}</span></div>
        <div class="stock${out ? ' out' : ''}">${out ? 'Sold out' : p.stock + ' available'}</div>
      </article>`;
    }).join('');
  }

  async function loadProducts() {
    $('grid').innerHTML = '<div class="skeleton"></div><div class="skeleton"></div><div class="skeleton"></div>';
    try {
      state.products = await api.getProducts({ category: state.category, q: state.q });
      renderGrid();
    } catch (err) {
      $('grid').innerHTML = `<p class="error-box">Couldn't load products. ${esc(err.message)}</p>`;
    }
  }

  function setCategory(slug) {
    state.category = slug;
    renderPills();
    loadProducts();
  }

  // ---------- modal ----------
  function lockScroll(on) { document.body.classList.toggle('locked', on); }

  async function openModal(slug) {
    try {
      const p = await api.getProduct(slug);
      const out = p.stock <= 0;
      $('modalImg').style.backgroundImage = p.image_url ? `url('${encodeURI(p.image_url)}')` : '';
      $('modalImg').innerHTML = placeholder(p.image_url);
      $('modalBody').innerHTML = `
        <p class="eyebrow">${esc(p.category && p.category.name)}</p>
        <h2 id="modalTitle">${esc(p.name)}</h2>
        <div class="price">${money(p.price_cents)}</div>
        <p>${esc(p.description)}</p>
        <p class="stock${out ? ' out' : ''}">${out ? 'Sold out' : p.stock + ' available'}</p>
        <button class="btn" data-add="${p.id}" ${out ? 'disabled' : ''}>${out ? 'Sold out' : 'Add to bag +'}</button>`;
      $('modalOverlay').hidden = false;
      lockScroll(true);
    } catch (err) { toast(err.message); }
  }
  function closeModal() { $('modalOverlay').hidden = true; lockScroll(!$('drawerOverlay').hidden); }

  // ---------- cart ----------
  function renderCart() {
    const { items, subtotal_cents, count } = state.cart;
    $('bagCount').textContent = count;
    $('drawerCount').textContent = `(${count})`;
    $('subtotal').textContent = money(subtotal_cents);
    $('drawerItems').innerHTML = items.length
      ? items.map((i) => `
        <div class="cart-item">
          <div class="cart-thumb" ${imgStyle(i.image_url)}>${placeholder(i.image_url)}</div>
          <div class="cart-info">
            <h4>${esc(i.name)}</h4>
            <div class="price">${money(i.price_cents)}</div>
            <div class="qty">
              <button data-dec="${i.product_id}" aria-label="Decrease quantity">&minus;</button>
              <span>${i.quantity}</span>
              <button data-inc="${i.product_id}" aria-label="Increase quantity">+</button>
            </div>
            <button class="remove" data-remove="${i.product_id}">Remove</button>
          </div>
        </div>`).join('')
      : '<p class="cart-empty">Your bag is empty. Go find a little something.</p>';
  }

  async function refreshCart() {
    try { state.cart = await api.getCart(); renderCart(); }
    catch (err) { /* cart is optional on first paint */ renderCart(); }
  }

  async function cartAction(fn, successMsg) {
    try {
      state.cart = await fn();
      renderCart();
      if (successMsg) toast(successMsg);
    } catch (err) { toast(err.message); }
  }

  function openDrawer() { $('drawerOverlay').hidden = false; lockScroll(true); }
  function closeDrawer() { $('drawerOverlay').hidden = true; lockScroll(!$('modalOverlay').hidden); }

  // ---------- events ----------
  document.addEventListener('click', (e) => {
    const t = e.target;

    const add = t.closest('[data-add]');
    if (add) { e.stopPropagation(); cartAction(() => api.addToCart(Number(add.dataset.add), 1), 'Added to your bag'); return; }

    const inc = t.closest('[data-inc]');
    if (inc) {
      const id = Number(inc.dataset.inc);
      const item = state.cart.items.find((i) => i.product_id === id);
      cartAction(() => api.updateCartItem(id, item.quantity + 1)); return;
    }
    const dec = t.closest('[data-dec]');
    if (dec) {
      const id = Number(dec.dataset.dec);
      const item = state.cart.items.find((i) => i.product_id === id);
      cartAction(() => api.updateCartItem(id, item.quantity - 1)); return;
    }
    const rem = t.closest('[data-remove]');
    if (rem) { cartAction(() => api.removeCartItem(Number(rem.dataset.remove))); return; }

    const pill = t.closest('[data-cat]');
    if (pill) { setCategory(pill.dataset.cat); return; }

    const navFilter = t.closest('.nav [data-filter]');
    if (navFilter) { setCategory(navFilter.dataset.filter); return; }

    const card = t.closest('.card');
    if (card) { openModal(card.dataset.slug); return; }

    if (t === $('modalOverlay') || t.closest('#modalClose')) closeModal();
    if (t === $('drawerOverlay') || t.closest('#drawerClose') || t.closest('#continueBtn')) closeDrawer();
  });

  document.addEventListener('keydown', (e) => {
    if (e.key === 'Escape') { closeModal(); closeDrawer(); }
    if ((e.key === 'Enter' || e.key === ' ') && e.target.classList && e.target.classList.contains('card')) {
      e.preventDefault(); openModal(e.target.dataset.slug);
    }
  });

  $('bagBtn').addEventListener('click', openDrawer);
  $('search').addEventListener('input', debounce((e) => { state.q = e.target.value; loadProducts(); }, 300));

  // ---------- start ----------
  $('year').textContent = new Date().getFullYear();
  renderPills();
  renderCart();
  loadProducts();
  refreshCart();
})();
