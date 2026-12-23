import { useState } from 'react'
import { EnlaceDetalle } from '@/componentes/comunes/EnlaceDetalle'
import { FilaFicha, ListaFicha } from '@/componentes/comunes/ListaFicha'
import { Paginacion } from '@/componentes/comunes/Paginacion'
import { marcaYModelo } from '@/funcionalidades/dispositivos/textos'
import { contar } from '@/lib/textos'
import { useModelos } from '../hooks'
import { iconoDeTipo, tonoDeTipo } from '../iconos'

export function ListaModelos({ marcaId = null, tipoId = null, vacio }: { marcaId?: number | null; tipoId?: number | null; vacio: string }) {
  const [page, setPage] = useState(1)
  const { data, isPending, isError } = useModelos({ buscar: '', marca_id: marcaId, tipo_id: tipoId, page, por_pagina: 25 })
  return (
    <>
      <ListaFicha cargando={isPending} error={isError} vacio={vacio} mostrados={data?.data.length ?? 0}>
        {data?.data.map((m) => (
          <FilaFicha
            key={m.id}
            icono={iconoDeTipo(m.tipo.icono)}
            tono={tonoDeTipo(m.tipo.icono)}
            nombre={marcaYModelo(m.marca.nombre, m.nombre)}
            detalle={`${m.tipo.nombre} · ${contar(m.puertos_count ?? 0, 'puerto', 'puertos')}`}
            estado={<span className="text-xs text-muted-foreground">{contar(m.dispositivos_count ?? 0, 'equipo', 'equipos')}</span>}
            enlace={(className, contenido) => (
              <EnlaceDetalle clase="modelo" id={m.id} className={className}>
                {contenido}
              </EnlaceDetalle>
            )}
          />
        ))}
      </ListaFicha>
      {data && data.meta.last_page > 1 && (
        <Paginacion pagina={data.meta.current_page} ultima={data.meta.last_page} total={data.meta.total} alCambiar={setPage} />
      )}
    </>
  )
}
