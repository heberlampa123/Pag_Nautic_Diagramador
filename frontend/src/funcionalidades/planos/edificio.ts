import { listarLugares } from '@/funcionalidades/infraestructura/api'
import { obtenerPlano } from './api'
import { posicionInicial } from './grilla'
import type { PisoPorGenerar } from './generar'
import type { Plano } from './tipos'

/** Los planos de todos los pisos vigentes del edificio, de abajo hacia arriba. */
export async function planosDelEdificio(edificioId: number): Promise<Plano[]> {
  const pisos = await listarLugares({ nivel: 'edificio', id: edificioId }, false)
  const planos = await Promise.all(pisos.map((p) => obtenerPlano(p.id)))
  return planos.sort((a, b) => a.piso.nivel - b.piso.nivel)
}

/** Un piso tal como está guardado. Con imagen de fondo, sus ambientes ya están puestos sobre ella y no se mueven. */
export function pisoGuardado(plano: Plano, generar: boolean, acomodar = !plano.tiene_fondo): PisoPorGenerar {
  const indice = new Map<number, number>()
  return {
    id: plano.piso.id,
    generar,
    acomodar,
    entrada: plano.piso.nivel === 0,
    dibujo: plano.dibujo,
    ambientes: plano.ambientes,
    comunes: plano.dispositivos
      .filter((d) => d.en_area_comun)
      .map((d) => ({ id: d.id, ...(d.x !== null && d.y !== null ? { x: d.x, y: d.y } : posicionInicial(plano, indice, d.ambiente_id, true)) })),
  }
}
