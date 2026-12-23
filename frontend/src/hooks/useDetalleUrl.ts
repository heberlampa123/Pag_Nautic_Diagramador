import { useNavigate, useSearchParams } from 'react-router-dom'

function conParametro(busqueda: string, nombre: string, valor: string | null) {
  const p = new URLSearchParams(busqueda)
  if (valor) p.set(nombre, valor)
  else p.delete(nombre)
  const texto = p.toString()
  return texto ? `?${texto}` : ''
}

/** Lo que está abierto en la ventana de detalles va en la dirección («?detalle=25»): «atrás» lo cierra. */
export function useDetalleUrl(nombre = 'detalle') {
  const [parametros] = useSearchParams()
  const navegar = useNavigate()
  const ir = (valor: string | null, replace: boolean) =>
    navegar({ pathname: window.location.pathname, search: conParametro(window.location.search, nombre, valor) }, { replace })
  return {
    abierto: parametros.get(nombre),
    abrir: (valor: string | number) => ir(String(valor), false),
    cerrar: () => ir(null, true),
    /** Destino para un enlace que lo abre. */
    enlace: (valor: string | number) => ({ search: conParametro(parametros.toString(), nombre, String(valor)) }),
  }
}
