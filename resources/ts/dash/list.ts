import { reactive, ref } from 'vue';
import { get } from '@/api';
import { qs } from './fmt';
import { toast, errMsg } from './ui';

/** Daftar berhalaman dengan filter. */
export function useList<T = any>(url: string, init: Record<string, any> = {}) {
  const rows = ref<T[] | null>(null);
  const meta = ref<any>(null);
  const extra = ref<any>({});
  const f = reactive<Record<string, any>>({ ...init });
  let page = 1;
  async function load(p = page) {
    page = p;
    try {
      const r: any = await get(url + qs({ ...f, page }));
      rows.value = r.data ?? r;
      meta.value = r.meta ?? null;
      const { data, meta: _m, ...rest } = r;
      extra.value = rest;
    } catch (e) { rows.value = []; toast(errMsg(e), 'err'); }
  }
  let t: any;
  function search() { clearTimeout(t); t = setTimeout(() => load(1), 300); }
  return { rows, meta, extra, f, load, search };
}

/** Jalankan aksi API dengan toast. */
export async function act<T>(fn: () => Promise<T>, ok?: string): Promise<T | null> {
  try { const r = await fn(); if (ok) toast(ok); return r; } catch (e) { toast(errMsg(e), 'err'); return null; }
}
