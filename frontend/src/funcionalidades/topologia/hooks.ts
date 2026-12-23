import { useCallback, useRef } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import {
  actualizarEnlaceLogico,
  buscarDestinosPing,
  probarConexion,
  conectarWifi,
  crearRedWifi,
  desconectarWifi,
  editarRedWifi,
  eliminarRedWifi,
  obtenerWifi,
  obtenerIp,
  guardarIp,
  guardarIpv6,
  guardarRedIpv6,
  anotarMac,
  guardarRouter,
  crearEnlaceLogico,
  eliminarEnlaceLogico,
  guardarDiagramaLogico,
  guardarTrazo,
  obtenerDiagramaLogico,
  obtenerDiagramaPiso,
  obtenerEnlaceLogico,
  puertosLogicos,
} from './api'
import { cambiarUbicacion, obtenerDispositivo } from '@/funcionalidades/dispositivos/api'
import { guardarPlano, obtenerPlano } from '@/funcionalidades/planos/api'
import { clavePlano } from '@/funcionalidades/planos/hooks'
import type { Plano } from '@/funcionalidades/planos/tipos'
import { registrarDeshacer } from './deshacer'
import { toast } from 'sonner'
import { mensajeError } from '@/funcionalidades/seguridad/errores'
import type { DatosIp, DatosIpv6, DatosRouter, DatosRedWifi, Posiciones, Trazos } from './tipos'

export const refrescarTodo = (cliente: ReturnType<typeof useQueryClient>) =>
  Promise.all(['dispositivos', 'topologia', 'infraestructura', 'organizacion'].map((raiz) => cliente.invalidateQueries({ queryKey: [raiz] })))

/**
 * Cambio de ubicación desde un diagrama (con motivo, RN-26): refresca dispositivos y topologías.
 * Antes guarda dónde estaba (ambiente, rack y U, lugar en el plano) para poder deshacerlo con Ctrl+Z.
 */
export function useTrasladar() {
  const cliente = useQueryClient()
  return useMutation({
    mutationFn: async (v: { id: number; ambienteId: number; motivo: string; plano?: { x: number; y: number } }) => {
      const antes = await obtenerDispositivo(v.id)
      const origen = antes.ubicacion
      const enPlano = origen ? cliente.getQueryData<Plano>(clavePlano(origen.piso_id))?.dispositivos.find((d) => d.id === v.id) : undefined
      const ida = (motivo: string) =>
        cambiarUbicacion(v.id, {
          ambiente_id: v.ambienteId,
          motivo,
          rack_id: null,
          posicion_rack_u: null,
          unidades_rack: null,
          // Donde se soltó en el plano del piso destino.
          ...(v.plano ? { plano_x: Math.round(v.plano.x), plano_y: Math.round(v.plano.y) } : {}),
        })
      const ficha = await ida(v.motivo)
      if (origen) registrarDeshacer({
        rehacer: async () => {
          await ida(`Rehacer traslado (Ctrl+Y): ${v.motivo}`)
          await refrescarTodo(cliente)
        },
        descripcion: `traslado de ${antes.nombre}`,
        deshacer: async () => {
          await cambiarUbicacion(v.id, {
            ambiente_id: origen.ambiente_id,
            rack_id: antes.montaje?.rack.id ?? null,
            posicion_rack_u: antes.montaje?.posicion ?? null,
            unidades_rack: antes.montaje?.unidades ?? null,
            motivo: `Deshacer traslado (Ctrl+Z): vuelve a ${origen.nombre}`,
            ...(!antes.montaje && enPlano?.x != null && enPlano.y != null ? { plano_x: enPlano.x, plano_y: enPlano.y } : {}),
          })
          await refrescarTodo(cliente)
        },
      })
      return ficha
    },
    onSuccess: () => refrescarTodo(cliente),
  })
}

/**
 * Mover un equipo dentro de su ambiente (posición en el plano): se deshace con Ctrl+Z y se rehace con Ctrl+Y.
 * Sin posición guardada antes (ubicado automáticamente) no hay a dónde volver.
 */
export function registrarMovimientoPlano(
  cliente: ReturnType<typeof useQueryClient>,
  pisoId: number,
  equipo: { id: number; nombre: string; x: number | null; y: number | null },
  nueva: { x: number; y: number },
) {
  if (equipo.x === null || equipo.y === null) return
  const anterior = { x: equipo.x, y: equipo.y }
  const poner = async (p: { x: number; y: number }) => {
    const actual = cliente.getQueryData<Plano>(clavePlano(pisoId)) ?? (await obtenerPlano(pisoId))
    const r = await guardarPlano(pisoId, actual.version, [], [{ id: equipo.id, ...p }])
    cliente.setQueryData(clavePlano(pisoId), r)
  }
  registrarDeshacer({ descripcion: `mover ${equipo.nombre}`, deshacer: () => poner(anterior), rehacer: () => poner(nueva) })
}

/** Bajo «topologia»: conectar o desconectar lo refresca. */
export const useDiagramaPiso = (pisoId: number) =>
  useQuery({ queryKey: ['topologia', 'fisico-piso', pisoId], queryFn: () => obtenerDiagramaPiso(pisoId), enabled: pisoId > 0 })

export const claveDiagramaLogico = (ambienteId: number) => ['topologia', 'logico', ambienteId] as const

export const useDiagramaLogico = (ambienteId: number) =>
  useQuery({ queryKey: claveDiagramaLogico(ambienteId), queryFn: () => obtenerDiagramaLogico(ambienteId), enabled: ambienteId > 0 })

export function useGuardarDiagramaLogico(ambienteId: number) {
  const cliente = useQueryClient()
  return useMutation({
    mutationFn: (v: { version: number; posiciones: Posiciones; agregados?: number[] }) =>
      guardarDiagramaLogico(ambienteId, v.version, v.posiciones, v.agregados),
    onSuccess: (d) => cliente.setQueryData(claveDiagramaLogico(ambienteId), d),
  })
}

/** Puertos del equipo para el cable elegido, con los ocupados y los de otro medio marcados. */
export const usePuertosLogicos = (dispositivoId: number | null, tipoCableId: number | null) =>
  useQuery({
    queryKey: ['topologia', 'puertos-logicos', dispositivoId, tipoCableId],
    queryFn: () => puertosLogicos(dispositivoId!, tipoCableId),
    enabled: !!dispositivoId,
  })

export const useEnlaceLogico = (id: number | null) =>
  useQuery({ queryKey: ['topologia', 'enlace-logico', id], queryFn: () => obtenerEnlaceLogico(id!), enabled: !!id })

/** Crear, cambiar o quitar un enlace lógico refresca los diagramas y los menús de puertos. */
function useCambioTopologia<V, R>(fn: (v: V) => Promise<R>) {
  const cliente = useQueryClient()
  return useMutation({ mutationFn: fn, onSuccess: () => cliente.invalidateQueries({ queryKey: ['topologia'] }) })
}

export const useCrearEnlaceLogico = () => useCambioTopologia(crearEnlaceLogico)
export const useActualizarEnlaceLogico = () =>
  useCambioTopologia((v: { id: number; tipo_cable_id: number; descripcion: string | null }) =>
    actualizarEnlaceLogico(v.id, { tipo_cable_id: v.tipo_cable_id, descripcion: v.descripcion }),
  )
export const useEliminarEnlaceLogico = () => useCambioTopologia(eliminarEnlaceLogico)

/**
 * Doblar un cable (puntos de quiebre), en coordenadas del plano del piso.
 * Se ve al instante y se guarda; si falla, vuelve la guardada.
 */
export function useMoldearCable(pisoId: number) {
  const cliente = useQueryClient()
  const clave = ['topologia', 'fisico-piso', pisoId]
  const claveTrazo = ['trazos', pisoId]
  /** Se canceló una carga del piso para no pisar la forma nueva: se repite al terminar de guardar. */
  const recargar = useRef(false)
  const mutacion = useMutation({
    mutationKey: claveTrazo,
    // De a uno y en orden: con dos cambios seguidos queda guardado el último.
    scope: { id: `trazos-${pisoId}` },
    mutationFn: (v: { enlace: string; puntos: { x: number; y: number }[]; deshaciendo?: boolean }) =>
      guardarTrazo(pisoId, v.enlace, v.puntos),
    onMutate: async ({ enlace, puntos, deshaciendo }) => {
      if (cliente.isFetching({ queryKey: clave })) {
        recargar.current = true
        await cliente.cancelQueries({ queryKey: clave })
      }
      const previos = cliente.getQueryData<{ trazos?: Trazos }>(clave)?.trazos?.[enlace] ?? []
      if (!deshaciendo)
        registrarDeshacer({
          descripcion: 'forma del cable',
          deshacer: () => mutacion.mutateAsync({ enlace, puntos: previos, deshaciendo: true }),
          rehacer: () => mutacion.mutateAsync({ enlace, puntos, deshaciendo: true }),
        })
      cliente.setQueryData(clave, (d: { trazos?: Trazos } | undefined) => {
        if (!d) return d
        const trazos = { ...d.trazos }
        if (puntos.length) trazos[enlace] = puntos
        else delete trazos[enlace]
        return { ...d, trazos }
      })
    },
    onError: (e) => {
      toast.error(mensajeError(e))
      recargar.current = true
    },
    onSettled: () => {
      if (!recargar.current || cliente.isMutating({ mutationKey: claveTrazo }) > 1) return
      recargar.current = false
      return cliente.invalidateQueries({ queryKey: clave })
    },
  })
  // mutate es estable: el diagrama puede ponerla en sus dependencias sin redibujarse en cada render.
  const { mutate } = mutacion
  return useCallback((enlace: string, puntos: { x: number; y: number }[]) => mutate({ enlace, puntos }), [mutate])
}

const claveWifi = (dispositivoId: number) => ['topologia', 'wifi', dispositivoId] as const

export const useWifi = (dispositivoId: number) => useQuery({ queryKey: claveWifi(dispositivoId), queryFn: () => obtenerWifi(dispositivoId) })

/**
 * Cambios del Wi-Fi: redes del router o AP y conexión de un cliente. Refresca todas las topologías
 * (las líneas punteadas) y el panel Wi-Fi de los demás equipos.
 */
export function useCambiarWifi() {
  const cliente = useQueryClient()
  return useMutation({
    mutationFn: (v:
      | { accion: 'crear'; dispositivoId: number; datos: DatosRedWifi }
      | { accion: 'editar'; redId: number; datos: DatosRedWifi }
      | { accion: 'eliminar'; redId: number }
      | { accion: 'conectar'; dispositivoId: number; redId: number; clave: string | null }
      | { accion: 'desconectar'; dispositivoId: number }) => {
      switch (v.accion) {
        case 'crear':
          return crearRedWifi(v.dispositivoId, v.datos)
        case 'editar':
          return editarRedWifi(v.redId, v.datos)
        case 'eliminar':
          return eliminarRedWifi(v.redId).then(() => null)
        case 'conectar':
          return conectarWifi(v.dispositivoId, v.redId, v.clave)
        case 'desconectar':
          return desconectarWifi(v.dispositivoId)
      }
    },
    onSuccess: () => cliente.invalidateQueries({ queryKey: ['topologia'] }),
  })
}

const claveIp = (dispositivoId: number) => ['topologia', 'ip', dispositivoId] as const

/** IP del equipo; se recalcula sola cuando cambia un cable o el Wi-Fi (todo refresca «topologia»). */
export const useIp = (dispositivoId: number) => useQuery({ queryKey: claveIp(dispositivoId), queryFn: () => obtenerIp(dispositivoId) })

type CambioIp = { dispositivoId: number } & (
  | { accion: 'equipo'; datos: DatosIp }
  | { accion: 'router'; datos: DatosRouter }
  | { accion: 'ipv6'; datos: DatosIpv6 }
  | { accion: 'red_ipv6'; datos: string | null }
  | { accion: 'mac'; datos: { interfaz_id: number; direccion_mac: string } }
)

/**
 * Cambia la IP de un equipo o la red y el DHCP de un router. La IP de los demás equipos depende de esto,
 * así que se refrescan todas las topologías y fichas.
 */
export function useCambiarIp() {
  const cliente = useQueryClient()
  return useMutation({
    mutationFn: (v: CambioIp) => {
      switch (v.accion) {
        case 'equipo':
          return guardarIp(v.dispositivoId, v.datos)
        case 'router':
          return guardarRouter(v.dispositivoId, v.datos)
        case 'ipv6':
          return guardarIpv6(v.dispositivoId, v.datos)
        case 'mac':
          return anotarMac(v.dispositivoId, v.datos)
        case 'red_ipv6':
          return guardarRedIpv6(v.dispositivoId, v.datos)
      }
    },
    onSuccess: () => Promise.all(['topologia', 'dispositivos'].map((raiz) => cliente.invalidateQueries({ queryKey: [raiz] }))),
  })
}

/** Prueba de conexión hacia un equipo o, sin id, hacia internet. Con la raíz «topologia» se repite al cambiar un cable o una IP. */
export const usePing = (origen: number | null, destino: { id: number | null } | null) =>
  useQuery({
    queryKey: ['topologia', 'ping', origen, destino?.id ?? 'internet'],
    queryFn: () => probarConexion(origen!, destino!.id),
    enabled: origen !== null && destino !== null,
    staleTime: 0,
    retry: false,
  })

export const useDestinosPing = (buscar: string) =>
  useQuery({ queryKey: ['topologia', 'ping-destinos', buscar], queryFn: () => buscarDestinosPing(buscar), enabled: buscar.length >= 2 })
