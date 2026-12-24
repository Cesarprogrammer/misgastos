import api from '@/api';

export const FILE_ACCEPT = 'application/pdf,image/jpeg,image/png,image/webp,.pdf,.jpg,.jpeg,.png,.webp';
export const FILE_MAX_MB = 10;

export const fileSize = (b) => (!b ? '' : b < 1024 * 1024 ? `${Math.max(1, Math.round(b / 1024))} KB` : `${(b / 1024 / 1024).toFixed(1)} MB`);

/** v-file-input puede dar un File o un arreglo, según la versión. */
export const pickFile = (v) => (Array.isArray(v) ? v[0] : v) || null;

export function fileRule(v) {
  const f = pickFile(v);
  if (!f) return true;
  if (!/\.(pdf|jpe?g|png|webp)$/i.test(f.name)) return 'Solo PDF o fotos (JPG, PNG, WEBP)';
  return f.size <= FILE_MAX_MB * 1024 * 1024 || `Máximo ${FILE_MAX_MB} MB`;
}

export async function uploadFile(url, file) {
  const fd = new FormData();
  fd.append('file', file);
  return (await api.post(url, fd)).data;
}

/** Abre el archivo en otra pestaña (se descarga con la sesión, por eso no es un enlace directo). */
export async function openFile(url, name = 'documento') {
  const win = window.open('', '_blank'); // se abre antes de la descarga para que el navegador no la bloquee
  try {
    const { data } = await api.get(url, { responseType: 'blob' });
    const href = URL.createObjectURL(data);
    if (win) win.location.href = href;
    else {
      const a = document.createElement('a');
      a.href = href;
      a.download = name;
      a.click();
    }
    setTimeout(() => URL.revokeObjectURL(href), 60_000);
  } catch (e) {
    win?.close();
    throw e;
  }
}
