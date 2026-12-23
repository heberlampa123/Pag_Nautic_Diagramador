import { useQuery } from '@tanstack/react-query'
import { listarEdificios, obtenerCableadoVertical, obtenerDestinosCable, obtenerMapa } from './api'

// Bajo «infraestructura»: crear un piso o un ambiente desde el mapa lo refresca.
export const useEdificios = () => useQuery({ queryKey: ['infraestructura', 'mapa', 'edificios'], queryFn: listarEdificios })
export const useMapa = (edificioId: number | null) =>
  useQuery({ queryKey: ['infraestructura', 'mapa', edificioId], queryFn: () => obtenerMapa(edificioId!), enabled: !!edificioId })

/** Bajo «topologia»: conectar o desconectar un cable lo refresca. */
export const useCableadoVertical = (edificioId: number | null) =>
  useQuery({
    queryKey: ['topologia', 'cableado-vertical', edificioId],
    queryFn: () => obtenerCableadoVertical(edificioId!),
    enabled: !!edificioId,
  })

/** Conectar con otro piso: equipos de cada piso que aceptan el cable. */
export const useDestinosCable = (edificioId: number, tipoCableId: number | null) =>
  useQuery({
    queryKey: ['topologia', 'destinos-cable', edificioId, tipoCableId],
    queryFn: () => obtenerDestinosCable(edificioId, tipoCableId!),
    enabled: !!tipoCableId,
  })
