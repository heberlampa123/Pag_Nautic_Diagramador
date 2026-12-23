import { createContext, useCallback, useContext, useEffect, useMemo, useState, useSyncExternalStore, type ReactNode } from 'react'

/** Lo que elige el usuario; «sistema» sigue al tema de Windows. */
export type PreferenciaTema = 'claro' | 'oscuro' | 'sistema'
type Tema = 'claro' | 'oscuro'

const CLAVE_TEMA = 'nautic:tema'

const consultaOscuro = () => window.matchMedia('(prefers-color-scheme: dark)')

function leerPreferencia(): PreferenciaTema {
  const guardada = localStorage.getItem(CLAVE_TEMA)
  return guardada === 'claro' || guardada === 'oscuro' ? guardada : 'sistema'
}

/** Pone el tema en <html>: la clase .dark para Tailwind y data-theme para React Flow. */
function aplicar(tema: Tema) {
  const raiz = document.documentElement
  raiz.classList.toggle('dark', tema === 'oscuro')
  raiz.dataset.theme = tema === 'oscuro' ? 'dark' : 'light'
}

const ContextoTema = createContext<{ preferencia: PreferenciaTema; tema: Tema; cambiar: (p: PreferenciaTema) => void } | null>(null)

export function ProveedorTema({ children }: { children: ReactNode }) {
  const [preferencia, setPreferencia] = useState<PreferenciaTema>(leerPreferencia)
  const sistemaOscuro = useSyncExternalStore(
    (avisar) => {
      const consulta = consultaOscuro()
      consulta.addEventListener('change', avisar)
      return () => consulta.removeEventListener('change', avisar)
    },
    () => consultaOscuro().matches,
  )
  const tema: Tema = preferencia === 'sistema' ? (sistemaOscuro ? 'oscuro' : 'claro') : preferencia

  useEffect(() => aplicar(tema), [tema])

  const cambiar = useCallback((p: PreferenciaTema) => {
    if (p === 'sistema') localStorage.removeItem(CLAVE_TEMA)
    else localStorage.setItem(CLAVE_TEMA, p)
    setPreferencia(p)
  }, [])

  const valor = useMemo(() => ({ preferencia, tema, cambiar }), [preferencia, tema, cambiar])
  return <ContextoTema.Provider value={valor}>{children}</ContextoTema.Provider>
}

export function useTema() {
  const contexto = useContext(ContextoTema)
  if (!contexto) throw new Error('useTema va dentro de ProveedorTema')
  return contexto
}
