/* Detalles SVG andinos */
const AndeanArt = {
  sunEmblem(size = 28) {
    return `
      <svg width="${size}" height="${size}" viewBox="0 0 32 32" fill="none" aria-hidden="true">
        <circle cx="16" cy="16" r="7" fill="#C84B25"/>
        <path d="M16 2V6M16 26V30M2 16H6M26 16H30M6.1 6.1L9 9M23 23L25.9 25.9M25.9 6.1L23 9M9 23L6.1 25.9" stroke="#D49A2A" stroke-width="2.2" stroke-linecap="round"/>
      </svg>
    `;
  },
  borderPattern() {
    return `
      <svg width="100%" height="12" viewBox="0 0 120 12" preserveAspectRatio="none" aria-hidden="true">
        <path d="M0 10 H20 V2 H40 V10 H60 V2 H80 V10 H100 V2 H120" stroke="#D49A2A" stroke-width="1.6" fill="none" opacity="0.65"/>
      </svg>
    `;
  }
};

/* Toast */
function showToast(message, type = 'info') {
  let container = document.querySelector('.toast-container');
  if (!container) {
    container = document.createElement('div');
    container.className = 'toast-container';
    document.body.appendChild(container);
  }
  const toast = document.createElement('div');
  toast.className = `toast ${type === 'success' ? 'is-success' : type === 'error' ? 'is-error' : ''}`;
  toast.innerHTML = `<span>${escapeHtml(message)}</span>`;
  container.appendChild(toast);

  setTimeout(() => {
    toast.remove();
  }, 3600);
}

/* Modal */
function openModal({ title, bodyHtml, confirmText = 'Confirmar', onConfirm = null }) {
  let backdrop = document.getElementById('aa-modal');
  if (!backdrop) {
    backdrop = document.createElement('div');
    backdrop.id = 'aa-modal';
    backdrop.className = 'modal-backdrop';
    backdrop.innerHTML = `
      <div class="modal-box" role="dialog" aria-modal="true">
        <h3 id="aa-modal-title"></h3>
        <div id="aa-modal-body" style="margin: 14px 0 22px;"></div>
        <div style="display:flex; justify-content:flex-end; gap:10px;">
          <button type="button" class="btn btn-ghost btn-sm" id="aa-modal-cancel">Cerrar</button>
          <button type="button" class="btn btn-primary btn-sm" id="aa-modal-confirm"></button>
        </div>
      </div>
    `;
    document.body.appendChild(backdrop);
  }

  document.getElementById('aa-modal-title').textContent = title;
  document.getElementById('aa-modal-body').innerHTML = bodyHtml;

  const confirmBtn = document.getElementById('aa-modal-confirm');
  const cancelBtn = document.getElementById('aa-modal-cancel');
  confirmBtn.textContent = confirmText;

  const close = () => backdrop.classList.remove('is-open');
  cancelBtn.onclick = close;
  backdrop.onclick = (e) => { if (e.target === backdrop) close(); };

  confirmBtn.onclick = async () => {
    if (onConfirm) await onConfirm();
    close();
  };

  backdrop.classList.add('is-open');
}

/* Carrito en memoria / localStorage */
const CartStore = {
  getItems() {
    try {
      return JSON.parse(localStorage.getItem('aa_cart') || '[]');
    } catch {
      return [];
    }
  },
  saveItems(items) {
    localStorage.setItem('aa_cart', JSON.stringify(items));
    renderCartBadge();
    renderCartDrawer();
  },
  addItem(product) {
    const items = this.getItems();
    const existing = items.find(i => i.id === product.id);
    if (existing) {
      existing.cantidad += 1;
    } else {
      items.push({ ...product, cantidad: 1 });
    }
    this.saveItems(items);
    showToast(`Agregaste "${product.nombre}" al pedido`, 'success');
  },
  changeQty(id, delta) {
    const items = this.getItems()
      .map(i => i.id === id ? { ...i, cantidad: i.cantidad + delta } : i)
      .filter(i => i.cantidad > 0);
    this.saveItems(items);
  },
  clear() {
    this.saveItems([]);
  }
};

function renderCartBadge() {
  const total = CartStore.getItems().reduce((acc, item) => acc + item.cantidad, 0);
  document.querySelectorAll('[data-cart-count]').forEach(el => {
    el.textContent = total;
  });
}

function toggleCartDrawer(forceState = null) {
  let drawer = document.getElementById('aa-cart-drawer');
  if (!drawer) {
    drawer = document.createElement('aside');
    drawer.id = 'aa-cart-drawer';
    drawer.className = 'cart-drawer';
    drawer.setAttribute('aria-label', 'Carrito de pedido');
    document.body.appendChild(drawer);
    renderCartDrawer();
  }
  if (typeof forceState === 'boolean') {
    drawer.classList.toggle('is-open', forceState);
  } else {
    drawer.classList.toggle('is-open');
  }
}

function renderCartDrawer() {
  const drawer = document.getElementById('aa-cart-drawer');
  if (!drawer) return;

  const items = CartStore.getItems();
  const subtotal = items.reduce((sum, i) => sum + Number(i.precio) * i.cantidad, 0);

  drawer.innerHTML = `
    <div style="display:flex; justify-content:space-between; align-items:center;">
      <h3 style="margin:0;">Tu pedido</h3>
      <button type="button" class="btn btn-ghost btn-sm" id="close-cart-btn">Cerrar</button>
    </div>
    <div class="cart-items">
      ${items.length === 0 ? '<p style="color:var(--ink-secondary);">Aún no has agregado arepas o bebidas.</p>' : items.map(item => `
        <div class="cart-item-row">
          <div>
            <strong>${escapeHtml(item.nombre)}</strong><br>
            <span style="font-size:0.85rem; color:var(--ink-secondary);">$${Number(item.precio).toFixed(2)} c/u</span>
          </div>
          <div style="display:flex; align-items:center; gap:6px;">
            <button type="button" class="btn btn-secondary btn-sm" onclick="CartStore.changeQty(${item.id}, -1)">-</button>
            <span class="badge badge-neutral">${item.cantidad}</span>
            <button type="button" class="btn btn-secondary btn-sm" onclick="CartStore.changeQty(${item.id}, 1)">+</button>
          </div>
        </div>
      `).join('')}
    </div>
    <div style="border-top:1px solid var(--border-subtle); padding-top:14px;">
      <div style="display:flex; justify-content:space-between; margin-bottom:12px;">
        <strong>Subtotal</strong>
        <strong>$${subtotal.toFixed(2)}</strong>
      </div>
      <button type="button" class="btn btn-primary btn-block" id="checkout-btn" ${items.length === 0 ? 'disabled' : ''}>Confirmar pedido</button>
    </div>
  `;

  document.getElementById('close-cart-btn').onclick = () => toggleCartDrawer(false);
  const checkoutBtn = document.getElementById('checkout-btn');
  if (checkoutBtn) {
    checkoutBtn.onclick = handleCheckout;
  }
}

async function handleCheckout() {
  const user = SessionStore.getUser();
  if (!user) {
    showToast('Inicia sesión para enviar tu pedido.', 'error');
    window.location.href = 'login.html';
    return;
  }
  const items = CartStore.getItems();
  if (items.length === 0) return;

  try {
    const res = await apiFetch('orders.create', {
      method: 'POST',
      body: JSON.stringify({
        items: items.map(i => ({ producto_id: i.id, cantidad: i.cantidad }))
      })
    });
    CartStore.clear();
    toggleCartDrawer(false);
    showToast(`Pedido #${res.pedido_id} registrado con éxito.`, 'success');
  } catch (err) {
    showToast(err.message, 'error');
  }
}

function renderNavbar(activePage = '') {
  const user = SessionStore.getUser();
  const navEl = document.getElementById('navbar-mount');
  if (!navEl) return;

  const accountLink = user
    ? (user.rol === 'admin'
        ? `<a href="admin.html" class="${activePage === 'admin' ? 'active' : ''}">Panel Admin</a>`
        : `<a href="cuenta.html" class="${activePage === 'cuenta' ? 'active' : ''}">Mi cuenta</a>`)
    : `<a href="login.html" class="${activePage === 'login' ? 'active' : ''}">Iniciar sesión</a>`;

  navEl.innerHTML = `
    <header class="navbar">
      <div class="container navbar-inner">
        <a href="index.html" class="brand-link">
          ${AndeanArt.sunEmblem(28)}
          <span>Arepas Andinas</span>
        </a>
        <nav class="nav-links" aria-label="Navegación principal">
          <a href="index.html" class="${activePage === 'inicio' ? 'active' : ''}">Inicio</a>
          <a href="menu.html" class="${activePage === 'menu' ? 'active' : ''}">Menú</a>
          ${accountLink}
          <button type="button" class="btn btn-secondary btn-sm" onclick="toggleCartDrawer()">
            Pedido <span class="badge badge-gold" data-cart-count>0</span>
          </button>
        </nav>
      </div>
    </header>
  `;
  renderCartBadge();
}

function renderFooter() {
  const footerEl = document.getElementById('footer-mount');
  if (!footerEl) return;

  footerEl.innerHTML = `
    <footer class="footer">
      <div class="container">
        ${AndeanArt.borderPattern()}
        <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:16px; margin-top:16px;">
          <div>
            <strong>Arepas Andinas</strong> — Sabores del páramo hechos al momento.
          </div>
          <div style="display:flex; gap:18px; font-size:0.9rem;">
            <a href="menu.html">Ver menú</a>
            <a href="recuperar.html">Recuperar acceso</a>
          </div>
        </div>
      </div>
    </footer>
  `;
}

function evaluatePasswordStrength(pwd) {
  let score = 0;
  if (pwd.length >= 8) score++;
  if (/[A-Z]/.test(pwd)) score++;
  if (/[0-9]/.test(pwd)) score++;
  if (/[^A-Za-z0-9]/.test(pwd)) score++;

  const levels = [
    { pct: '15%', label: 'Muy débil', color: '#B93227' },
    { pct: '40%', label: 'Débil', color: '#C84B25' },
    { pct: '70%', label: 'Buena', color: '#D49A2A' },
    { pct: '100%', label: 'Contraseña segura', color: '#2E6F4E' },
    { pct: '100%', label: 'Contraseña segura', color: '#2E6F4E' }
  ];
  return levels[score];
}

function escapeHtml(str) {
  return String(str ?? '')
    .replaceAll('&', '&amp;')
    .replaceAll('<', '&lt;')
    .replaceAll('>', '&gt;')
    .replaceAll('"', '&quot;')
    .replaceAll("'", '&#039;');
}