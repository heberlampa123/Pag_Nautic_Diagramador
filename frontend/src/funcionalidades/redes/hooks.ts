import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import * as api from './api'
import type { DatosRed } from './tipos'

/** Con «topologia» en la clave: se recalcula cuando cambia un cable, una VLAN o una IP. */
export const usePlanRedes = () => useQuery({ queryKey: ['topologia', 'plan-redes'], queryFn: api.obtenerPlan })
export const useRed = (id: number) => useQuery({ queryKey: ['topologia', 'plan-redes', id], queryFn: () => api.obtenerRed(id) })
export const useRoutersDestino = (redId: number) => useQuery({ queryKey: ['topologia', 'plan-redes', redId, 'routers'], queryFn: () => api.listarRouters(redId) })
export const useIpLibres = (dispositivoId: number) =>
  useQuery({ queryKey: ['topologia', 'ip-libres', dispositivoId], queryFn: () => api.obtenerLibres(dispositivoId) })

/** Una reserva puede cambiar la IP simulada de un equipo: se refrescan también los diagramas y las fichas. */
function useCambio<V, R>(fn: (v: V) => Promise<R>) {
  const cliente = useQueryClient()
  return useMutation({
    mutationFn: fn,
    onSuccess: () => Promise.all(['topologia', 'vlans', 'dispositivos', 'reportes'].map((raiz) => cliente.invalidateQueries({ queryKey: [raiz] }))),
  })
}

export const useGuardarRed = () => useCambio((v: { id: number | null; datos: DatosRed }) => api.guardarRed(v.id, v.datos))
export const useEliminarRed = () => useCambio(api.eliminarRed)
export const useUsarEnRouter = () => useCambio((v: { redId: number; dispositivoId: number }) => api.usarEnRouter(v.redId, v.dispositivoId))
export const useReservarIp = () => useCambio((v: { redId: number; direccion: string; motivo: string }) => api.reservarIp(v.redId, v))
export const useQuitarReserva = () => useCambio(api.quitarReserva)
