import { useState } from 'react'
import { COLOR_MEDIO } from '@/funcionalidades/topologia/componentes/ElementosDiagrama'
import type { Enlace } from '@/funcionalidades/topologia/disposicion'
import type { VlanCable } from './tipos'

/** Qué significa el color de los cables en los diagramas. */
export type ColorPor = 'tipo' | 'vlan'

const CLAVE = 'nautic:color-cables'

/** Se recuerda en este navegador. */
export function useColorPor(): [ColorPor, (v: ColorPor) => void] {
  const [valor, setValor] = useState<ColorPor>(() => (localStorage.getItem(CLAVE) === 'vlan' ? 'vlan' : 'tipo'))
  return [
    valor,
    (v) => {
      localStorage.setItem(CLAVE, v)
      setValor(v)
    },
  ]
}

export const COLOR_TRONCAL = '#64748b'
export const COLOR_CONFLICTO = '#dc2626'

/** Paleta de las VLAN: la misma que propone el servidor (Vlan::PALETA). */
export const COLORES_VLAN = [
  '#16a34a', '#db2777', '#eab308', '#7c3aed', '#06b6d4', '#92400e', '#84cc16', '#f472b6', '#0f766e', '#a78bfa', '#a16207', '#4ade80',
]

/** Colores usuales de los cables y patch cords. */
export const COLORES_CABLE = ['#2563eb', '#dc2626', '#16a34a', '#eab308', '#ea580c', '#9333ea', '#ec4899', '#06b6d4', '#94a3b8', '#1f2937']

interface AspectoCable {
  color: string
  ancho: number
  punteada: boolean
}

/**
 * Por VLAN: acceso con el color de su VLAN, troncal gris y más grueso, y rojo punteado si los extremos no coinciden;
 * sin VLAN, o por tipo, el color del cable (el anotado a mano o el de su medio).
 */
export function aspectoCable(c: { medio: string; color?: string | null; vlan?: VlanCable | null }, por: ColorPor): AspectoCable {
  const delTipo = COLOR_MEDIO[c.medio] ?? '#64748b'
  if (por === 'tipo') return { color: c.color ?? delTipo, ancho: 2, punteada: false }
  if (!c.vlan) return { color: delTipo, ancho: 2, punteada: false }
  if (c.vlan.conflicto) return { color: COLOR_CONFLICTO, ancho: 3, punteada: true }
  if (c.vlan.modo === 'troncal') return { color: COLOR_TRONCAL, ancho: 4, punteada: false }
  return { color: c.vlan.vlans[0].color, ancho: 3, punteada: false }
}

/** Todos los cables del camino llevan la misma VLAN; el color anotado es el del primero que lo tenga. */
export const aspectoEnlace = (e: Enlace, por: ColorPor) =>
  aspectoCable({ medio: e.medio, color: e.cables.find((c) => c.color)?.color, vlan: e.cables[0].vlan }, por)

export const llevaVlan = (e: Enlace, vlanId: number) => !!e.cables[0].vlan?.vlans.some((v) => v.id === vlanId)

/** Negro o blanco, el que se lee mejor sobre el color. */
export function textoSobre(color: string) {
  const [r, g, b] = [1, 3, 5].map((i) => parseInt(color.slice(i, i + 2), 16))
  return r * 0.299 + g * 0.587 + b * 0.114 > 150 ? '#18181b' : '#ffffff'
}
