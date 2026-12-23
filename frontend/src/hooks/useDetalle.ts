import { useNavigate, useSearchParams } from 'react-router-dom'

const PARAMETRO = 'detalle'

/** Todo lo que tiene ventana de detalles, además de los equipos (`useFicha`). */
const CLASES = ['unidad', 'custodio', 'usuario', 'rol', 'permiso', 'tipo', 'modelo', 'marca', 'categoria', 'cable', 'red'] as const
export type Clase = (typeof CLASES)[number]

/** La dirección actual con (o sin) unos detalles abiertos: «?detalle=unidad-3». */
export function conDetalle(busqueda: string, clase: Clase | null, id?: number): string {
  const p = new URLSearchParams(busqueda)
  if (clase) p.set(PARAMETRO, `${clase}-${id}`)
  else p.delete(PARAMETRO)
  const texto = p.toString()
  return texto ? `?${texto}` : ''
}

/** Lo que está abierto en la ventana de detalles. Va en la dirección, como la ficha de un equipo: «atrás» vuelve al anterior. */
export function useDetalle() {
  const [parametros] = useSearchParams()
  const navegar = useNavigate()
  const [, texto, id] = /^([a-z]+)-(\d+)$/.exec(parametros.get(PARAMETRO) ?? '') ?? []
  const clase = CLASES.find((c) => c === texto)
  const ir = (search: string, replace: boolean) => navegar({ pathname: window.location.pathname, search }, { replace })
  return {
    detalle: clase ? { clase, id: Number(id) } : null,
    abrir: (c: Clase, n: number) => ir(conDetalle(window.location.search, c, n), false),
    cerrar: () => ir(conDetalle(window.location.search, null), true),
  }
}
