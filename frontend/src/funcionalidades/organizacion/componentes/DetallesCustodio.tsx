import { useState } from 'react'
import { isAxiosError } from 'axios'
import { Eye, LayoutGrid, Pencil, Router } from 'lucide-react'
import { CabeceraFicha, GrupoDatos, IconoEnlace, TarjetaCambio, type PestanaFicha } from '@/componentes/comunes/Ficha'
import { Paginacion } from '@/componentes/comunes/Paginacion'
import { VentanaFicha } from '@/componentes/comunes/VentanaFicha'
import { Button } from '@/componentes/ui/button'
import { ListaEquipos } from '@/funcionalidades/dispositivos/componentes/ListaEquipos'
import { useDispositivos } from '@/funcionalidades/dispositivos/hooks'
import { CUSTODIO, UNIDAD } from '../estilos'
import { useArbolUnidades, useCustodio } from '../hooks'
import { DialogoCustodio, type ModoCustodio } from './DialogoCustodio'
import { EnlaceDetalle } from '@/componentes/comunes/EnlaceDetalle'
import { EstadoActivo } from './EstadoActivo'

type Pestana = 'resumen' | 'equipos'

export function DetallesCustodio({ id, abierta, alCerrar }: { id: number; abierta: boolean; alCerrar: () => void }) {
  const { data: c, error } = useCustodio(id)
  const { arbol } = useArbolUnidades('todos')
  const [pestana, setPestana] = useState<Pestana>('resumen')
  const [dialogo, setDialogo] = useState<ModoCustodio | null>(null)
  const unidad = arbol?.find((u) => u.id === c?.unidad.id)

  const pestanas: PestanaFicha<Pestana>[] = c
    ? [
        { id: 'resumen', texto: 'Resumen', icono: LayoutGrid },
        { id: 'equipos', texto: 'Equipos a su cargo', icono: Router, cuenta: String(c.equipos_count ?? 0) },
      ]
    : []

  return (
    <VentanaFicha
      titulo={`Detalles de ${c?.nombre_completo ?? 'custodio'}`}
      abierta={abierta}
      alCerrar={alCerrar}
      cabecera={
        <CabeceraFicha
          {...CUSTODIO}
          titulo={c?.nombre_completo ?? 'Custodio'}
          subtitulo={c && ['Custodio', c.cargo].filter(Boolean).join(' · ')}
          estado={c && <EstadoActivo clase="custodio" id={c.id} nombre={c.nombre_completo} activo={c.activo} />}
          pestanas={pestanas}
          pestana={pestana}
          alElegir={setPestana}
          alCerrar={alCerrar}
          textoCerrar="Cerrar (Esc)"
          accion={
            c &&
            pestana === 'resumen' && (
              <Button size="sm" variant="outline" onClick={() => setDialogo({ modo: 'editar', custodio: c })}>
                <Pencil /> Editar
              </Button>
            )
          }
        />
      }
      encima={<DialogoCustodio abierto={dialogo} alCerrar={() => setDialogo(null)} />}
    >
      {!c ? (
        <p className="text-muted-foreground">
          {!error ? 'Cargando…' : isAxiosError(error) && error.response?.status === 404 ? 'Este custodio no existe.' : 'No se pudo cargar el custodio.'}
        </p>
      ) : pestana === 'equipos' ? (
        <Equipos custodioId={c.id} />
      ) : (
        <div className="grid grid-cols-[repeat(auto-fit,minmax(16rem,1fr))] gap-3">
          <TarjetaCambio
            icono={UNIDAD.icono}
            etiqueta="Unidad"
            valor={c.unidad.nombre}
            detalle={!c.unidad.activo ? 'Inactiva' : unidad && unidad.profundidad > 0 ? unidad.ruta : undefined}
            accion={{ texto: 'Cambiar', nombre: 'Cambiar unidad', alPresionar: () => setDialogo({ modo: 'unidad', custodio: c }) }}
          >
            <IconoEnlace texto={`Ver ${c.unidad.nombre}`} icono={Eye} enlace={<EnlaceDetalle clase="unidad" id={c.unidad.id} />} />
          </TarjetaCambio>
          <GrupoDatos
            titulo="Datos"
            datos={[
              ['Nombre', c.nombre_completo],
              ['Cargo', c.cargo],
            ]}
          />
        </div>
      )}
    </VentanaFicha>
  )
}

function Equipos({ custodioId }: { custodioId: number }) {
  const [page, setPage] = useState(1)
  const { data, isPending, isError } = useDispositivos({
    buscar: '',
    tipo_id: null,
    estado: null,
    pendientes: false,
    custodio_id: custodioId,
    vigentes: true,
    page,
    por_pagina: 25,
  })
  return (
    <>
      <ListaEquipos
        equipos={data?.data}
        cargando={isPending}
        error={isError}
        vacio="No tiene equipos a su cargo. Se asignan en los detalles de cada dispositivo."
      />
      {data && data.meta.last_page > 1 && (
        <Paginacion pagina={data.meta.current_page} ultima={data.meta.last_page} total={data.meta.total} alCambiar={setPage} />
      )}
    </>
  )
}
