import { reactive } from 'vue';
import { get } from '@/api';

export interface Me {
  user: { id: number; uuid: string; name: string; email: string; kind: 'internal' | 'pemerintah' | 'guru' | 'eo'; role: string; role_label: string; organization: string | null; mfa: boolean; marketing_opt_out: boolean; school: { id: number; name: string; npsn: string } | null };
  perms: string[];
  scope: { all: boolean; rows: { text: string; perm: string }[]; detail: boolean; followup: boolean; export: boolean };
  counts: Record<string, number>;
  labels: Record<string, Record<string, string>>;
  config: { maps_key: string | null; geocode_enabled: boolean; studio_url: string; kelas_url: string; marketplace_url: string; demo: boolean };
}
export const session = reactive({ me: null as Me | null });

export async function loadMe() {
  session.me = await get<Me>('me');
  return session.me;
}
export const me = () => session.me!.user;
export const can = (p: string) => !!session.me?.perms.includes(p);
export const label = (kind: string, k: string | null | undefined) => (k ? session.me?.labels[kind]?.[k] || k : '-');
