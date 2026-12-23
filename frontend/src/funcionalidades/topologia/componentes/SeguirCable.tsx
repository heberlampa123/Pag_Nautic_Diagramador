import { useEffect, useState, type MouseEvent as EventoRaton, type RefObject } from 'react'
import type { Node } from '@xyflow/react'
import { llevaVlan } from '@/funcionalidades/vlans/colores'
import { textoVlanCable } from '@/funcionalidades/vlans/tipos'
import type { Enlace } from '../disposicion'
import type { NodoTopologia } from '../tipos'
import type { AristaCable } from './ElementosDiagrama'

interface DatosEtiquetaCable {
  titulo: string
  detalle: string
  vlan: string | null
  color: string
}

/** Texto al pasar por un cable: de qué puerto a qué puerto va, su tipo, etiqueta, patch panel y largo total. */
export function describirEnlace(e: Enlace, nombre: (id: number) => string, color: string): DatosEtiquetaCable {
  const primero = e.cables[0]
  const ultimo = e.cables[e.cables.length - 1]
  const puerto = (id: number) => [primero.a, primero.b, ultimo.a, ultimo.b].find((x) => x.dispositivo_id === id)?.puerto ?? ''
  const largos = e.cables.map((c) => c.longitud_m)
  const largo = largos.every((l) => l !== null) ? largos.reduce<number>((a, b) => a + (b ?? 0), 0) : null
  return {
    titulo: `${nombre(e.origen)} ${puerto(e.origen)} ↔ ${nombre(e.destino)} ${puerto(e.destino)}`,
    detalle: [
      [primero.tipo, primero.categoria].filter(Boolean).join(' '),
      [...new Set(e.cables.map((c) => c.etiqueta).filter(Boolean))].join(', '),
      e.via.length ? `por ${e.via.join(', ')}` : null,
      largo !== null ? `${Math.round(largo * 10) / 10} m` : null,
    ]
      .filter(Boolean)
      .join(' · '),
    vlan: primero.vlan && textoVlanCable(primero.vlan),
    color,
  }
}

/** Con un equipo elegido, atenúa los cables que no llegan a él (si tiene alguno). */
export function atenuarCables(aristas: AristaCable[], nodo: string | null): AristaCable[] {
  const toca = (a: AristaCable) => a.source === nodo || a.target === nodo
  if (nodo === null || !aristas.some(toca)) return aristas
  return aristas.map((a) => (a.data && !toca(a) ? { ...a, data: { ...a.data, atenuado: true } } : a))
}

/** Con una VLAN elegida en la leyenda, atenúa los cables que no la llevan. */
export const resaltarVlan = (aristas: AristaCable[], enlaces: Enlace[], vlan: number | null): AristaCable[] => {
  if (vlan === null) return aristas
  const suyos = new Set(enlaces.filter((e) => llevaVlan(e, vlan)).map((e) => e.id))
  return aristas.map((a) => (a.data && !suyos.has(a.id) ? { ...a, data: { ...a.data, atenuado: true } } : a))
}

/** Con una VLAN elegida, atenúa los equipos que no están en ella ni tienen un cable que la lleve. */
export function atenuarEquipos<N extends Node>(nodos: N[], equipos: NodoTopologia[], enlaces: Enlace[], vlan: number | null, nodoDe: (id: number) => string): N[] {
  if (vlan === null) return nodos
  const suyos = new Set<string>()
  for (const e of equipos) if (e.vlan?.id === vlan) suyos.add(nodoDe(e.id))
  for (const e of enlaces) if (llevaVlan(e, vlan)) suyos.add(nodoDe(e.origen)).add(nodoDe(e.destino))
  return nodos.map((n) => ((n.type === 'equipo' || n.type === 'rack') && !suyos.has(n.id) ? { ...n, style: { ...n.style, opacity: 0.25 } } : n))
}

/** Etiqueta que aparece al pasar el ratón por un cable (los demás se atenúan con la clase «seguir-cables» de index.css). */
export function useEtiquetaCable(contenedor: RefObject<HTMLDivElement | null>, describir: (aristaId: string) => DatosEtiquetaCable | null) {
  const [etiqueta, setEtiqueta] = useState<(DatosEtiquetaCable & { x: number; y: number }) | null>(null)
  // Al presionar (menú del cable, un diálogo, otro equipo) se oculta: lo que se abre encima impide avisar que el cursor salió.
  const visible = etiqueta !== null
  useEffect(() => {
    if (!visible) return
    const ocultar = () => setEtiqueta(null)
    window.addEventListener('pointerdown', ocultar, true)
    return () => window.removeEventListener('pointerdown', ocultar, true)
  }, [visible])
  return {
    alEntrar: (e: EventoRaton, a: AristaCable) => {
      const datos = describir(a.id)
      const caja = contenedor.current?.getBoundingClientRect()
      if (!datos || !caja) return
      // Cerca del borde derecho se corre hacia la izquierda, para no cortarse.
      setEtiqueta({ ...datos, x: Math.max(8, Math.min(e.clientX - caja.left + 12, caja.width - 300)), y: Math.max(8, e.clientY - caja.top - 64) })
    },
    alSalir: () => setEtiqueta(null),
    capa: etiqueta && (
      <div
        className="pointer-events-none absolute z-10 max-w-72 rounded-md border bg-popover px-2.5 py-1.5 text-xs text-popover-foreground shadow-md"
        style={{ left: etiqueta.x, top: etiqueta.y, borderLeft: `4px solid ${etiqueta.color}` }}
      >
        <p className="font-medium">{etiqueta.titulo}</p>
        <p className="text-muted-foreground">{etiqueta.detalle}</p>
        {etiqueta.vlan && <p>{etiqueta.vlan}</p>}
      </div>
    ),
  }
}
