const API_BASE = '../backend/public/index.php?route=';

const SessionStore = {
  getToken() {
    return localStorage.getItem('aa_token');
  },
  setToken(token) {
    localStorage.setItem('aa_token', token);
  },
  clearToken() {
    localStorage.removeItem('aa_token');
    localStorage.removeItem('aa_user');
  },
  getUser() {
    const raw = localStorage.getItem('aa_user');
    try {
      return raw ? JSON.parse(raw) : null;
    } catch {
      return null;
    }
  },
  setUser(user) {
    localStorage.setItem('aa_user', JSON.stringify(user));
  }
};

async function apiFetch(route, options = {}) {
  const headers = {
    'Content-Type': 'application/json',
    ...(options.headers || {})
  };
  const token = SessionStore.getToken();
  if (token) {
    headers['Authorization'] = `Bearer ${token}`;
  }

  const response = await fetch(`${API_BASE}${encodeURIComponent(route)}`, {
    ...options,
    headers
  });

  const data = await response.json().catch(() => ({ ok: false, error: 'Respuesta inválida del servidor.' }));
  if (!response.ok || data.ok === false) {
    throw new Error(data.error || 'Error en la comunicación con el servidor.');
  }
  return data;
}