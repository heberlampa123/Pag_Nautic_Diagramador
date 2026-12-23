import { useEffect, useRef } from 'react'

export interface Atajo {
  /** «Ctrl+S», «Supr», «+» o una letra. */
  teclas: string
  texto: string
  /** Sin ella, otro componente atiende la tecla: aquí solo se anota para la ventana de atajos. */
  accion?: () => void
  /** También mientras se escribe en un campo. */
  enCampos?: boolean
  /** En `false` no responde ni se muestra. */
  activo?: boolean
}

interface Grupo {
  titulo: string
  atajos: Atajo[]
}

/** Los atajos de lo que hay en pantalla. */
const grupos = new Set<{ current: Grupo }>()

const enCampo = (e: KeyboardEvent) => !!(e.target as HTMLElement | null)?.closest?.('input, textarea, select, [contenteditable="true"]')

/** Con una ventana o un menú abierto, los atajos no tocan lo de atrás. La vista del rack es parte del diagrama. */
const hayVentana = () => !!document.querySelector('[role="dialog"]:not([data-atajos]), [role="alertdialog"], [role="menu"], [role="listbox"]')

export const atajoBloqueado = (e: KeyboardEvent) => enCampo(e) || hayVentana()

function coincide(e: KeyboardEvent, teclas: string) {
  const conCtrl = teclas.startsWith('Ctrl+')
  if ((e.ctrlKey || e.metaKey) !== conCtrl || e.altKey || (conCtrl && e.shiftKey)) return false
  const tecla = conCtrl ? teclas.slice(5) : teclas
  return e.key.toLowerCase() === (tecla === 'Supr' ? 'delete' : tecla.toLowerCase())
}

function alTeclear(e: KeyboardEvent) {
  if (e.defaultPrevented) return
  for (const { current } of grupos) {
    const atajo = current.atajos.find((a) => a.accion && a.activo !== false && coincide(e, a.teclas))
    if (!atajo) continue
    // Los de Ctrl son también del navegador (guardar la página, buscar): nunca se le dejan.
    const conCtrl = e.ctrlKey || e.metaKey
    if (conCtrl) e.preventDefault()
    if (hayVentana() || (!atajo.enCampos && enCampo(e))) return
    e.preventDefault()
    if (!conCtrl || !e.repeat) atajo.accion!()
    return
  }
}

/** Atajos de teclado mientras el componente está en pantalla; salen en la ventana «?» bajo su título. */
export function useAtajos(titulo: string, atajos: Atajo[]) {
  const grupo = useRef<Grupo>({ titulo, atajos })
  grupo.current = { titulo, atajos }
  useEffect(() => {
    if (grupos.size === 0) window.addEventListener('keydown', alTeclear)
    grupos.add(grupo)
    return () => {
      grupos.delete(grupo)
      if (grupos.size === 0) window.removeEventListener('keydown', alTeclear)
    }
  }, [])
}

export const GENERAL = 'General'

/** Los atajos disponibles ahora, por título y sin repetir; los generales, al final. */
export function atajosEnPantalla(): Grupo[] {
  const juntos = new Map<string, Atajo[]>()
  for (const { current } of grupos) {
    const lista = juntos.get(current.titulo) ?? []
    for (const a of current.atajos) if (a.activo !== false && !lista.some((x) => x.teclas === a.teclas)) lista.push(a)
    juntos.set(current.titulo, lista)
  }
  return [...juntos]
    .filter(([, atajos]) => atajos.length)
    .map(([titulo, atajos]) => ({ titulo, atajos }))
    .sort((a, b) => Number(a.titulo === GENERAL) - Number(b.titulo === GENERAL))
}
