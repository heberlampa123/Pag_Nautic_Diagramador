import { useNavigate, useSearchParams } from 'react-router-dom'
import type { FichaDispositivo } from './tipos'

const PARAMETRO = 'ficha'
const PESTANA = 'pestana'

export type PestanaEquipo = 'resumen' | 'rack' | 'puertos' | 'red' | 'historial'

/** En las topologías los datos del equipo solo se consultan, salvo su ubicación y custodio dentro del edificio (`SituacionEquipo`). */
export const soloConsulta = (d: FichaDispositivo): FichaDispositivo => ({ ...d, puede_editar: false, puede_operar: false, puede_adjuntar: false })

/** La dirección actual con (o sin) la ficha de un equipo: la pantalla de fondo no cambia. Con `pestana`, se abre en ella. */
export function conFicha(busqueda: string, id: number | null, pestana?: PestanaEquipo): string {
  const p = new URLSearchParams(busqueda)
  if (id) p.set(PARAMETRO, String(id))
  else p.delete(PARAMETRO)
  if (id && pestana) p.set(PESTANA, pestana)
  else p.delete(PESTANA)
  const texto = p.toString()
  return texto ? `?${texto}` : ''
}

/** Ficha abierta en la ventana de detalles. Va en la dirección: se puede compartir, y «atrás» vuelve al equipo anterior. */
export function useFicha() {
  const [parametros] = useSearchParams()
  const navegar = useNavigate()
  const ir = (id: number | null, reemplazar: boolean, pestana?: PestanaEquipo) =>
    // La dirección del momento: un aviso puede abrirla cuando ya se cambió de pantalla.
    navegar({ pathname: window.location.pathname, search: conFicha(window.location.search, id, pestana) }, { replace: reemplazar })
  return {
    fichaId: Number(parametros.get(PARAMETRO)) || null,
    pestana: parametros.get(PESTANA) as PestanaEquipo | null,
    abrir: (id: number, pestana?: PestanaEquipo) => ir(id, false, pestana),
    cerrar: () => ir(null, true),
  }
}
