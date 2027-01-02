(function () {
  const $ = (id) => document.getElementById(id);

  let CATEGORIES = [{ slug: 'all', label: 'All pieces' }];

  async function loadCategories() {
    try {
      const list = await api.getCategories();
      CATEGORIES = CATEGORIES.concat(list.map((c) => ({ slug: c.slug, label: c.name, id: c.category_id })));
      renderPills();
    } catch (err) { toast(err.message); }
  }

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

  function card(p) {
    const out = p.stock <= 0;
    return `
      <article class="card" data-slug="${esc(p.slug)}" tabindex="0" role="button" aria-label="View ${esc(p.name)}">
        <div class="card-img" ${imgStyle(p.image_url)}>${placeholder(p.image_url)}
          ${out ? '' : `<button class="add-fab" data-add="${p.product_id}" aria-label="Add ${esc(p.name)} to bag">+</button>`}
        </div>
        <div class="card-cat">${esc(p.category && p.category.name)}</div>
        <div class="card-row"><h3>${esc(p.name)}</h3><span class="price">${money(p.price_cents)}</span></div>
        <div class="stock${out ? ' out' : ''}">${out ? 'Sold out' : p.stock + ' available'}</div>
      </article>`;
  }


  function renderGrid() {
    const grid = $('grid');
    if (!state.products.length) {
      grid.innerHTML = '<p class="empty">No little somethings found. Try another search.</p>';
      return;
    }
    if (state.category !== 'all' || state.q) {
      grid.innerHTML = state.products.map(card).join('');
      return;
    }
    const groups = {};
    state.products.forEach((p) => {
      const name = (p.category && p.category.name) || 'Other';
      (groups[name] = groups[name] || []).push(p);
    });
    grid.innerHTML = Object.keys(groups).sort().map((name) =>
      `<h3 style="grid-column:1/-1;font-size:26px">${esc(name)}</h3>` + groups[name].map(card).join('')).join('');
  }

  async function loadProducts() {
    $('grid').innerHTML = '<div class="skeleton"></div><div class="skeleton"></div><div class="skeleton"></div>';
    try {
      const cat = CATEGORIES.find((c) => c.slug === state.category);
      state.products = await api.getProducts({ category: cat && cat.id, q: state.q });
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

  async function openModal(id, product) {
    try {
      const p = product || await api.getProduct(id);
      current = p;
      const variants = p.variants || [];
      const first = variants.find((v) => v.stock > 0);
      $('modalImg').style.backgroundImage = p.image_url ? `url('${encodeURI(p.image_url)}')` : '';
      $('modalImg').innerHTML = placeholder(p.image_url);
      $('modalBody').innerHTML = `
        <p class="eyebrow">${esc(p.category && p.category.name)}</p>
        <h2 id="modalTitle">${esc(p.name)}</h2>
        <div class="price" id="modalPrice">${money(first ? first.price_cents : p.price_cents)}</div>
        <p>${esc(p.description)}</p>
        ${variants.length > 1 ? `<label>Colour <select id="variant">${variants.map((v) =>
          `<option value="${v.variant_id}" ${v.stock > 0 ? '' : 'disabled'} ${v === first ? 'selected' : ''}>${esc(v.colour)}</option>`).join('')}</select></label>` : ''}
        <p class="stock${first ? '' : ' out'}" id="modalStock">${first ? first.stock + ' available' : 'Sold out'}</p>
        <button class="btn" ${first ? `data-variant="${first.variant_id}"` : 'disabled'}>${first ? 'Add to bag +' : 'Sold out'}</button>`;
      $('modalOverlay').hidden = false;
      lockScroll(true);
    } catch (err) { toast(err.message); }
  }

  // "+" on a card: add straight away, or open the popup to choose a colour
  async function quickAdd(id) {
    try {
      const p = await api.getProduct(id);
      const inStock = (p.variants || []).filter((v) => v.stock > 0);
      if (inStock.length === 1) cartAction(() => api.addToCart(inStock[0].variant_id, 1), 'Added to your bag');
      else openModal(id, p);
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
            <h4>${esc(i.name)}${i.colour !== 'Default' ? ' · ' + esc(i.colour) : ''}</h4>
            <div class="price">${money(i.price_cents)}</div>
            <div class="qty">
              <button data-dec="${i.variant_id}" aria-label="Decrease quantity">&minus;</button>
              <span>${i.quantity}</span>
              <button data-inc="${i.variant_id}" aria-label="Increase quantity">+</button>
            </div>
            <button class="remove" data-remove="${i.variant_id}">Remove</button>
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
      (state.cart.notices || []).forEach(toast);
      if (successMsg) toast(successMsg);
    } catch (err) { toast(err.message); }
  }

  function openDrawer() { $('drawerOverlay').hidden = false; lockScroll(true); }
  function closeDrawer() { $('drawerOverlay').hidden = true; lockScroll(!$('modalOverlay').hidden); }

  // ---------- events ----------
  document.addEventListener('click', (e) => {
    const t = e.target;

    const add = t.closest('[data-add]');
    if (add) { e.stopPropagation(); quickAdd(add.dataset.add); return; }

    const pick = t.closest('[data-variant]');
    if (pick) { cartAction(() => api.addToCart(Number(pick.dataset.variant), 1), 'Added to your bag'); return; }

    const inc = t.closest('[data-inc]');
    if (inc) {
      const id = Number(inc.dataset.inc);
      const item = state.cart.items.find((i) => i.variant_id === id);
      cartAction(() => api.updateCartItem(id, item.quantity + 1)); return;
    }
    const dec = t.closest('[data-dec]');
    if (dec) {
      const id = Number(dec.dataset.dec);
      const item = state.cart.items.find((i) => i.variant_id === id);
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

  document.addEventListener('change', (e) => {
    if (e.target.id !== 'variant') return;
    const v = current.variants.find((x) => x.variant_id === Number(e.target.value));
    $('modalPrice').textContent = money(v.price_cents);
    $('modalStock').textContent = v.stock + ' available';
    $('modalBody').querySelector('[data-variant]').dataset.variant = v.variant_id;
  });

  // ---------- start ----------
  $('year').textContent = new Date().getFullYear();
  renderPills();
  loadCategories();
  renderCart();
  loadProducts();
  refreshCart();
})();
