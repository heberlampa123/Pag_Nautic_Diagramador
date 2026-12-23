import { useEffect, useState } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import * as api from './api'
import type { Plano } from './tipos'

/** Bajo la raíz de infraestructura: crear o dar de baja un ambiente recarga el plano. */
export const clavePlano = (pisoId: number) => ['infraestructura', 'plano', pisoId] as const

export const usePlano = (pisoId: number) =>
  useQuery({
    queryKey: clavePlano(pisoId),
    queryFn: () => api.obtenerPlano(pisoId),
    enabled: pisoId > 0,
  })

/** URL local de la imagen de fondo; cambia con la versión del plano. */
export function useFondo(plano: Plano | undefined) {
  const [url, setUrl] = useState<string | null>(null)
  const consulta = useQuery({
    queryKey: ['infraestructura', 'plano-fondo', plano?.piso.id, plano?.version],
    queryFn: () => api.obtenerFondo(plano!.piso.id),
    enabled: !!plano?.tiene_fondo,
    staleTime: Infinity,
  })

  useEffect(() => {
    if (!plano?.tiene_fondo || !consulta.data) {
      setUrl(null)
      return
    }
    const nueva = URL.createObjectURL(consulta.data)
    setUrl(nueva)
    return () => URL.revokeObjectURL(nueva)
  }, [consulta.data, plano?.tiene_fondo])

  return url
}

/** Con el plano dibujado, la imagen solo se ve si se pidió seguir mostrándola. */
export const fondoVisible = (plano: Plano, fondo: string | null) => (plano.dibujo && !plano.dibujo.mostrar_fondo ? null : fondo)

/** Cada cambio deja en caché el plano que devuelve el servidor. */
export function useCambioPlano<V>(pisoId: number, fn: (v: V) => Promise<Plano | { data: Plano }>) {
  const cliente = useQueryClient()
  return useMutation({
    mutationFn: fn,
    onSuccess: (r) => cliente.setQueryData(clavePlano(pisoId), 'piso' in r ? r : r.data),
  })
}
