import { useState } from 'react'
import { isAxiosError } from 'axios'
import { BadgeCheck, EthernetPort, Eye, LayoutGrid, Merge, Pencil, Router } from 'lucide-react'
import { toast } from 'sonner'
import { BotonEliminar } from '@/componentes/comunes/BotonEliminar'
import { Confirmacion } from '@/componentes/comunes/Confirmacion'
import { EnlaceDetalle } from '@/componentes/comunes/EnlaceDetalle'
import { CabeceraFicha, GrupoDatos, IconoEnlace, TarjetaCambio, type PestanaFicha } from '@/componentes/comunes/Ficha'
import { Paginacion } from '@/componentes/comunes/Paginacion'
import { VentanaFicha } from '@/componentes/comunes/VentanaFicha'
import { Button } from '@/componentes/ui/button'
import { ListaEquipos } from '@/funcionalidades/dispositivos/componentes/ListaEquipos'
import { useDispositivos } from '@/funcionalidades/dispositivos/hooks'
import { marcaYModelo } from '@/funcionalidades/dispositivos/textos'
import { mensajeError } from '@/funcionalidades/seguridad/errores'
import { useTienePermiso } from '@/funcionalidades/seguridad/hooks/usePermisos'
import { contar } from '@/lib/textos'
import { MARCA, MODELO, TIPO } from '../estilos'
import { useAprobarModelo, useEliminarModelo, useModelo } from '../hooks'
import { iconoDeTipo, tonoDeTipo } from '../iconos'
import { MEDIOS_PUERTO, type Medio, type ModeloDispositivo, type Puerto } from '../tipos'
import { DialogoFusion } from './DialogoFusion'
import { DialogoModelo } from './DialogoModelo'
import { EtiquetaRevision } from './TablaModelos'
import type { PropsDetalles } from './VentanaDetalle'

type Pestana = 'resumen' | 'puertos' | 'equipos'

/** Detalles de un modelo: sus puertos y los equipos que hay de él. Si falta revisarlo, aquí se aprueba, corrige o fusiona. */
export function DetallesModelo({ id, abierta, alCerrar }: PropsDetalles) {
  const { data: m, error } = useModelo(id)
  const eliminar = useEliminarModelo()
  const gestiona = useTienePermiso()('catalogo.gestionar')
  const [pestana, setPestana] = useState<Pestana>('resumen')
  const [editando, setEditando] = useState(false)
  const nombre = m ? marcaYModelo(m.marca.nombre, m.nombre) : 'Modelo'

  const pestanas: PestanaFicha<Pestana>[] = m
    ? [
        { id: 'resumen', texto: 'Resumen', icono: LayoutGrid },
        { id: 'puertos', texto: 'Puertos', icono: EthernetPort, cuenta: String(m.puertos?.length ?? 0) },
        { id: 'equipos', texto: 'Equipos', icono: Router, cuenta: String(m.dispositivos_count ?? 0) },
      ]
    : []

  return (
    <VentanaFicha
      titulo={`Detalles de ${nombre}`}
      abierta={abierta}
      alCerrar={alCerrar}
      cabecera={
        <CabeceraFicha
          icono={m ? iconoDeTipo(m.tipo.icono) : MODELO}
          tono={tonoDeTipo(m?.tipo.icono ?? '')}
          titulo={nombre}
          subtitulo={m && `Modelo · ${m.tipo.nombre}`}
          estado={m?.estado_revision === 'por_revisar' && <EtiquetaRevision modelo={m} />}
          pestanas={pestanas}
          pestana={pestana}
          alElegir={setPestana}
          alCerrar={alCerrar}
          textoCerrar="Cerrar (Esc)"
          accion={
            m &&
            gestiona &&
            pestana !== 'equipos' && (
              <>
                <Button size="sm" variant="outline" onClick={() => setEditando(true)}>
                  <Pencil /> Editar
                </Button>
                <BotonEliminar id={m.id} nombre={nombre} descripcion="Solo puede eliminarse si no tiene equipos registrados." eliminar={eliminar} alEliminar={alCerrar} />
              </>
            )
          }
        />
      }
      encima={m && <DialogoModelo modelo={m} abierto={editando} alCerrar={() => setEditando(false)} />}
    >
      {!m ? (
        <p className="text-muted-foreground">
          {!error ? 'Cargando…' : isAxiosError(error) && error.response?.status === 404 ? 'Este modelo no existe.' : 'No se pudo cargar el modelo.'}
        </p>
      ) : pestana === 'puertos' ? (
        <Puertos puertos={m.puertos ?? []} />
      ) : pestana === 'equipos' ? (
        <Equipos modeloId={m.id} />
      ) : (
        <div className="grid grid-cols-[repeat(auto-fit,minmax(16rem,1fr))] gap-3">
          {m.estado_revision === 'por_revisar' && <Revision modelo={m} nombre={nombre} />}
          <TarjetaCambio icono={MARCA.icono} etiqueta="Marca" valor={m.marca.nombre}>
            {gestiona && <IconoEnlace texto={`Ver ${m.marca.nombre}`} icono={Eye} enlace={<EnlaceDetalle clase="marca" id={m.marca.id} />} />}
          </TarjetaCambio>
          <TarjetaCambio icono={TIPO} etiqueta="Tipo" valor={m.tipo.nombre}>
            {gestiona && <IconoEnlace texto={`Ver ${m.tipo.nombre}`} icono={Eye} enlace={<EnlaceDetalle clase="tipo" id={m.tipo.id} />} />}
          </TarjetaCambio>
          <GrupoDatos
            titulo="Datos"
            ancho
            datos={[
              ['Nombre', m.nombre],
              ['Altura en rack', m.unidades_rack ? `${m.unidades_rack} U` : 'No se indica'],
              ['Puertos', resumenPuertos(m.puertos ?? [])],
              ['Registrado por', m.creado_por],
            ]}
          />
        </div>
      )}
    </VentanaFicha>
  )
}

/** «24 de cobre y 4 de fibra». */
function resumenPuertos(puertos: Puerto[]) {
  const cuentas = (Object.keys(MEDIOS_PUERTO) as Medio[]).map((m) => [puertos.filter((p) => p.medio === m).length, m] as const).filter(([n]) => n > 0)
  return cuentas.map(([n, m]) => `${n} ${MEDIOS_PUERTO[m].toLowerCase()}`).join(', ') || 'Sin puertos'
}

/** Lo creó un técnico al registrar un equipo y espera al administrador (RF-50). */
function Revision({ modelo, nombre }: { modelo: ModeloDispositivo; nombre: string }) {
  const tienePermiso = useTienePermiso()
  const aprobacion = useAprobarModelo()
  const [fusionando, setFusionando] = useState(false)
  if (!tienePermiso('modelos.validar')) return null

  return (
    <section className="col-span-full flex flex-wrap items-center gap-3 rounded-xl border border-amber-500/40 bg-amber-500/10 p-3">
      <div className="min-w-60 flex-1 text-sm">
        <h3 className="font-semibold">Falta revisarlo</h3>
        <p className="text-muted-foreground">
          Lo creó {modelo.creado_por ?? 'otro usuario'} y {contar(modelo.dispositivos_count ?? 0, 'equipo lo usa', 'equipos lo usan')}. Apruébelo, corríjalo con «Editar» o, si ya existía con
          otro nombre, fusiónelo.
        </p>
      </div>
      <div className="flex gap-2">
        <Button size="sm" variant="outline" onClick={() => setFusionando(true)}>
          <Merge /> Fusionar
        </Button>
        <Confirmacion
          disparador={<Button size="sm" disabled={aprobacion.isPending} />}
          titulo="Aprobar modelo"
          descripcion={`«${nombre}» quedará en el catálogo tal como está.`}
          confirmar="Aprobar"
          alConfirmar={() =>
            aprobacion.mutate(modelo.id, { onSuccess: () => toast.success(`«${nombre}» aprobado.`), onError: (e) => toast.error(mensajeError(e)) })
          }
        >
          <BadgeCheck /> Aprobar
        </Confirmacion>
      </div>
      <DialogoFusion modelo={modelo} abierto={fusionando} alCerrar={() => setFusionando(false)} />
    </section>
  )
}

const COLOR_MEDIO: Record<Medio, string> = {
  cobre: 'bg-blue-500',
  fibra: 'bg-orange-500',
  inalambrico: 'bg-violet-500',
  consola: 'bg-zinc-400',
}

function Puertos({ puertos }: { puertos: Puerto[] }) {
  if (puertos.length === 0) return <p className="rounded-xl border border-dashed p-4 text-center text-sm text-muted-foreground">Sin puertos.</p>
  const medios = (Object.keys(MEDIOS_PUERTO) as Medio[]).filter((m) => puertos.some((p) => p.medio === m))
  return (
    <>
      <div className="mb-3 flex flex-wrap gap-4 text-xs text-muted-foreground">
        {medios.map((m) => (
          <span key={m} className="flex items-center gap-1.5">
            <span className={`size-2 rounded-full ${COLOR_MEDIO[m]}`} aria-hidden /> {MEDIOS_PUERTO[m]}
          </span>
        ))}
        {puertos[0].tiene_caras && <span>Con cara frontal y posterior</span>}
      </div>
      <ol className="grid grid-cols-[repeat(auto-fill,minmax(7rem,1fr))] gap-2">
        {puertos.map((p) => (
          <li key={p.id} title={`${p.nombre} · ${MEDIOS_PUERTO[p.medio]}`} className="flex items-center gap-2 rounded-lg border bg-card px-2.5 py-1.5 text-sm shadow-xs">
            <span className={`size-2 shrink-0 rounded-full ${COLOR_MEDIO[p.medio]}`} aria-label={MEDIOS_PUERTO[p.medio]} />
            <span className="truncate">{p.nombre}</span>
          </li>
        ))}
      </ol>
      <p className="mt-3 text-xs text-muted-foreground">Se copian a cada equipo al registrarlo; cambiarlos aquí no afecta a los ya registrados.</p>
    </>
  )
}

function Equipos({ modeloId }: { modeloId: number }) {
  const [page, setPage] = useState(1)
  const { data, isPending, isError } = useDispositivos({ buscar: '', tipo_id: null, estado: null, pendientes: false, modelo_id: modeloId, page, por_pagina: 25 })
  return (
    <>
      <ListaEquipos equipos={data?.data} cargando={isPending} error={isError} vacio="No hay equipos de este modelo." />
      {data && data.meta.last_page > 1 && (
        <Paginacion pagina={data.meta.current_page} ultima={data.meta.last_page} total={data.meta.total} alCambiar={setPage} />
      )}
    </>
  )
}
