/** Máscaras habituales; el prefijo es lo que se guarda. */
export const MASCARAS = [8, 16, 20, 22, 23, 24, 25, 26, 27, 28, 29, 30].map((p) => ({ value: String(p), label: `${mascara(p)} (/${p})` }))

function mascara(prefijo: number): string {
  const n = prefijo === 0 ? 0 : (0xffffffff << (32 - prefijo)) >>> 0
  return [24, 16, 8, 0].map((d) => (n >>> d) & 255).join('.')
}

/** Cambia la red de una IP conservando su último número: 192.168.1.100 → 192.168.5.100. */
export function moverARed(ip: string | null, lan: string): string | null {
  if (!ip) return ip
  const a = ip.split('.')
  const b = lan.split('.')
  return a.length === 4 && b.length === 4 ? [...b.slice(0, 3), a[3]].join('.') : ip
}
