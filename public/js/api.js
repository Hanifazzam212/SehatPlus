export const API_BASE = '../api';

export function formatQueueNumber(num) {
  const n = Number(num) || 0;
  return `A-${String(n).padStart(3, '0')}`;
}

export async function apiRequest(endpoint, { method = 'GET', body = null } = {}) {
  const options = {
    method,
    credentials: 'same-origin',
    headers: { 'Accept': 'application/json' },
  };

  if (body !== null) {
    options.headers['Content-Type'] = 'application/json';
    options.body = JSON.stringify(body);
  }

  let response;
  try {
    response = await fetch(`${API_BASE}/${endpoint}`, options);
  } catch {
    throw new Error('Koneksi jaringan gagal. Periksa server atau internet kamu.');
  }

  let payload = {};
  try {
    payload = await response.json();
  } catch {
    payload = {};
  }

  if (!response.ok) {
    const error = new Error(payload.message || `Permintaan gagal (HTTP ${response.status}).`);
    error.status = response.status;
    throw error;
  }

  return payload;
}

export function setLoading(buttonEl, statusEl, isLoading, loadingText = 'Memproses...') {
  if (buttonEl) {
    buttonEl.disabled = isLoading;
    if (!buttonEl.dataset.originalText) {
      buttonEl.dataset.originalText = buttonEl.textContent;
    }
    buttonEl.textContent = isLoading ? loadingText : buttonEl.dataset.originalText;
  }

  if (statusEl) {
    if (isLoading) {
      statusEl.textContent = loadingText;
      statusEl.classList.remove('hidden');
    } else {
      statusEl.classList.add('hidden');
    }
  }
}

export function showAlert(containerEl, message, type = 'error') {
  if (!containerEl) return;
  const styles = {
    error: 'bg-red-50 text-red-700 border-red-200',
    success: 'bg-emerald-50 text-emerald-700 border-emerald-200',
    info: 'bg-blue-50 text-blue-700 border-blue-200',
  };
  containerEl.className = `rounded-lg border px-4 py-3 text-sm mb-4 ${styles[type] || styles.info}`;
  containerEl.textContent = message;
  containerEl.classList.remove('hidden');
}
