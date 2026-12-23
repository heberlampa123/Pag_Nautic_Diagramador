import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { registrarDeshacer } from '@/funcionalidades/topologia/deshacer'
import * as api from './api'
import type { DatosRedVlan, DatosVlan, DatosVlanPuerto, PedidoVlan } from './tipos'

export const useVlans = (activo = true) => useQuery({ queryKey: ['vlans'], queryFn: api.listarVlans, enabled: activo })
export const useDominios = (activo = true) => useQuery({ queryKey: ['vlans', 'dominios'], queryFn: api.listarDominios, enabled: activo })

/** Con «topologia» en la clave: se recalcula cuando cambia un cable, un puerto o una IP. */
export const useEquiposVlan = (vlanId: number) => useQuery({ queryKey: ['topologia', 'vlan', vlanId], queryFn: () => api.equiposVlan(vlanId) })
export const usePlanVlan = (dispositivoId: number, pedido: PedidoVlan) =>
  useQuery({ queryKey: ['plan-vlan', dispositivoId, pedido], queryFn: () => api.planVlan(dispositivoId, pedido), staleTime: 0, gcTime: 0, retry: false })

/** Una VLAN o un puerto cambian el color de los cables y la IP de los equipos en todos los diagramas y fichas. */
function useRefrescar() {
  const cliente = useQueryClient()
  return () => Promise.all(['vlans', 'conexiones', 'topologia', 'dispositivos'].map((raiz) => cliente.invalidateQueries({ queryKey: [raiz] })))
}

function useCambio<V, R>(fn: (v: V) => Promise<R>) {
  const refrescar = useRefrescar()
  return useMutation({ mutationFn: fn, onSuccess: refrescar })
}

export const useGuardarVlan = () => useCambio((v: { id: number | null; datos: DatosVlan }) => api.guardarVlan(v.id, v.datos))
export const useEliminarVlan = () => useCambio(api.eliminarVlan)
export const useConfigurarPuerto = () =>
  useCambio((v: { dispositivoId: number; interfazId: number; datos: DatosVlanPuerto }) => api.configurarPuerto(v.dispositivoId, v.interfazId, v.datos))

/** La IP nueva se ve al instante; los diagramas y demás equipos se refrescan después. */
export function useAsignarVlan() {
  const cliente = useQueryClient()
  const refrescar = useRefrescar()
  return useMutation({
    mutationFn: (v: { dispositivoId: number; pedido: PedidoVlan }) => api.asignarVlan(v.dispositivoId, v.pedido),
    onSuccess: (estado, v) => {
      cliente.setQueryData(['topologia', 'ip', v.dispositivoId], estado)
      void refrescar()
    },
  })
}
export const useGuardarRedVlan = () =>
  useCambio((v: { dispositivoId: number; vlanId: number; datos: DatosRedVlan }) => api.guardarRedVlan(v.dispositivoId, v.vlanId, v.datos))
export const useQuitarRedVlan = () => useCambio((v: { dispositivoId: number; vlanId: number }) => api.quitarRedVlan(v.dispositivoId, v.vlanId))
export const useSugerirRedVlan = () =>
  useMutation({ mutationFn: (v: { dispositivoId: number; vlanId: number }) => api.sugerirRedVlan(v.dispositivoId, v.vlanId) })

export interface CableConColor {
  id: number
  color: string | null
}

/** Cambia el color real de los cables de un enlace; se deshace con Ctrl+Z y cada cable recupera el suyo. */
export function useColorearCables() {
  const refrescar = useRefrescar()
  return useMutation({
    mutationFn: async ({ cables, color }: { cables: CableConColor[]; color: string | null }) => {
      const ids = cables.map((c) => c.id)
      await api.colorearCables(ids, color)
      registrarDeshacer({
        descripcion: 'color del cable',
        deshacer: async () => {
          for (const anterior of new Set(cables.map((c) => c.color)))
            await api.colorearCables(cables.filter((c) => c.color === anterior).map((c) => c.id), anterior)
          await refrescar()
        },
        rehacer: async () => {
          await api.colorearCables(ids, color)
          await refrescar()
        },
      })
    },
    onSuccess: refrescar,
  })
}
