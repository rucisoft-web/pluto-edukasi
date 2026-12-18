const TZ = 'Asia/Jakarta';
export function tgl(s: string | null | undefined, withTime = false): string {
  if (!s) return '-';
  const d = new Date(s.length === 10 ? s + 'T00:00:00+07:00' : s);
  return d.toLocaleDateString('id-ID', { day: 'numeric', month: 'short', year: 'numeric', timeZone: TZ }) + (withTime ? ' ' + jam(s) : '');
}
export function jam(s: string | null | undefined): string {
  if (!s) return '';
  return new Date(s).toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit', timeZone: TZ });
}
export function since(s: string | null | undefined): string {
  if (!s) return 'belum pernah';
  const m = Math.round((Date.now() - new Date(s).getTime()) / 60000);
  if (m < 1) return 'baru saja';
  if (m < 60) return m + ' menit lalu';
  if (m < 1440) return Math.round(m / 60) + ' jam lalu';
  return Math.round(m / 1440) + ' hari lalu';
}
export function pct(n: number | null | undefined): string {
  return n === null || n === undefined ? 'N/A' : String(n).replace('.', ',') + '%';
}
export function num(n: number | string | null | undefined): string {
  if (n === null || n === undefined || n === '') return '-';
  return Number(n).toLocaleString('id-ID');
}
export function rp(n: number | string | null | undefined): string {
  if (n === null || n === undefined || n === '') return '-';
  return 'Rp' + Number(n).toLocaleString('id-ID', { maximumFractionDigits: 0 });
}
export function isoDate(d: Date): string {
  const z = (x: number) => String(x).padStart(2, '0');
  return d.getFullYear() + '-' + z(d.getMonth() + 1) + '-' + z(d.getDate());
}
/** ISO → nilai input datetime-local dalam WIB. */
export function localInput(s: string | null | undefined): string {
  if (!s) return '';
  const d = new Date(new Date(s).getTime() + 7 * 3600 * 1000);
  return d.toISOString().slice(0, 16);
}
/** Nilai input datetime-local (WIB) → ISO dengan offset. */
export function fromLocal(v: string): string { return v ? v + ':00+07:00' : ''; }
export function qs(o: Record<string, any>): string {
  const p = Object.entries(o).filter(([, v]) => v !== '' && v !== null && v !== undefined).map(([k, v]) => encodeURIComponent(k) + '=' + encodeURIComponent(String(v)));
  return p.length ? '?' + p.join('&') : '';
}
/** Warna status (kelas pill). */
export function tone(s: string | null | undefined): string {
  const ok = ['selesai', 'dievaluasi', 'completed', 'confirmed', 'active', 'paid', 'aktif', 'verified', 'terverifikasi', 'lulus', 'resolved', 'closed', 'disetujui', 'hadir', 'sangat_aktif', 'validated', 'published'];
  const warn = ['pending', 'waitlisted', 'partially_paid', 'issued', 'registrasi', 'diajukan', 'menunggu', 'baru', 'trial', 'open', 'assigned', 'in_progress', 'perlu_evaluasi', 'revisi', 'kurang_aktif', 'login_saja', 'antre', 'proses', 'berlangsung', 'draft', 'attended'];
  const err = ['overdue', 'void', 'rejected', 'cancelled', 'batal', 'expired', 'suspended', 'gagal', 'dicabut', 'tidak_lulus', 'ditolak', 'tidak_aktif', 'dormant', 'belum_login', 'reopened', 'tidak_hadir', 'none'];
  if (!s) return '';
  if (ok.includes(s)) return 'ok';
  if (err.includes(s)) return 'err';
  if (warn.includes(s)) return 'warn';
  return 'info';
}
