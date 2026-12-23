/** Fecha para un <input type="datetime-local"> en la hora local: "2026-12-02T09:30". */
export function aEntradaLocal(fecha: Date): string {
  const local = new Date(fecha.getTime() - fecha.getTimezoneOffset() * 60_000)
  return local.toISOString().slice(0, 16)
}

/** Valor de un <input type="datetime-local"> (hora local) a ISO en UTC para la API. */
export function aIso(entradaLocal: string): string {
  return new Date(entradaLocal).toISOString()
}

const DIA = new Intl.DateTimeFormat('es-BO', { day: '2-digit', month: '2-digit', year: 'numeric' })
const HORA = new Intl.DateTimeFormat('es-BO', { hour: '2-digit', minute: '2-digit', hourCycle: 'h23' })

/** Fecha y hora en la hora local, igual que en los archivos exportados: «22/12/2026 16:48». */
export function formatearFecha(iso: string | null, conHora = true): string {
  if (!iso) return '—'
  const fecha = new Date(iso)
  return conHora ? `${DIA.format(fecha)} ${HORA.format(fecha)}` : DIA.format(fecha)
}

/** Un día sin hora, «2028-01-10» → «10/01/2028», sin pasar por la zona horaria. */
export const formatearDia = (dia: string | null) => dia?.split('-').reverse().join('/')
