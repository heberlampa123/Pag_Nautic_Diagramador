import { useState } from 'react'
import { Router, type LucideIcon } from 'lucide-react'
import { CabeceraFicha, type TonoFicha } from '@/componentes/comunes/Ficha'
import { Paginacion } from '@/componentes/comunes/Paginacion'
import { VentanaFicha } from '@/componentes/comunes/VentanaFicha'
import { ListaEquipos } from '@/funcionalidades/dispositivos/componentes/ListaEquipos'
import { useFicha } from '@/funcionalidades/dispositivos/ficha'
import { useDispositivos } from '@/funcionalidades/dispositivos/hooks'
import type { FiltrosDispositivos } from '@/funcionalidades/dispositivos/tipos'
import type { Grupo } from '../tipos'

interface Props {
  grupo: Grupo
  nombreGrupo: string
  icono: LucideIcon
  tono: TonoFicha
  /** Los del reporte más el del grupo: la lista tiene justo los equipos contados. */
  filtros: Partial<FiltrosDispositivos>
  alCerrar: () => void
}

/** Los equipos de un grupo del reporte. Con un equipo abierto se oculta, y vuelve al cerrarlo. */
export function VentanaGrupo({ grupo, nombreGrupo, icono, tono, filtros, alCerrar }: Props) {
  const { fichaId } = useFicha()
  const [page, setPage] = useState(1)
  const { data, isPending, isError } = useDispositivos({ buscar: '', tipo_id: null, estado: null, pendientes: false, ...filtros, page, por_pagina: 25 })
  return (
    <VentanaFicha
      titulo={`Equipos de ${grupo.nombre}`}
      abierta={!fichaId}
      alCerrar={alCerrar}
      cabecera={
        <CabeceraFicha
          icono={icono}
          tono={tono}
          titulo={grupo.nombre}
          subtitulo={[nombreGrupo, grupo.detalle].filter(Boolean).join(' · ')}
          pestanas={[{ id: 'equipos', texto: 'Equipos', icono: Router, cuenta: String(grupo.total) }]}
          pestana="equipos"
          alElegir={() => {}}
          alCerrar={alCerrar}
          textoCerrar="Cerrar (Esc)"
        />
      }
    >
      <ListaEquipos equipos={data?.data} cargando={isPending} error={isError} vacio="Este grupo ya no tiene equipos." />
      {data && data.meta.last_page > 1 && (
        <Paginacion pagina={data.meta.current_page} ultima={data.meta.last_page} total={data.meta.total} alCambiar={setPage} />
      )}
    </VentanaFicha>
  )
}
