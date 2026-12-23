import { useState } from 'react'
import { isAxiosError } from 'axios'
import { Eye, LayoutGrid, ListChecks, Pencil, Plus } from 'lucide-react'
import { BotonEliminar } from '@/componentes/comunes/BotonEliminar'
import { EnlaceDetalle } from '@/componentes/comunes/EnlaceDetalle'
import { CabeceraFicha, GrupoDatos, IconoEnlace, TarjetaCambio, type PestanaFicha } from '@/componentes/comunes/Ficha'
import { VentanaFicha } from '@/componentes/comunes/VentanaFicha'
import { Button } from '@/componentes/ui/button'
import { contar } from '@/lib/textos'
import { CATEGORIA, MODELO, TIPO } from '../estilos'
import { useEliminarTipo, useTipo } from '../hooks'
import { iconoDeTipo, tonoDeTipo } from '../iconos'
import { claseDeTipo, TIPOS_DATO, type Atributo } from '../tipos'
import { DialogoModelo } from './DialogoModelo'
import { DialogoTipo } from './DialogoTipo'
import { ListaModelos } from './ListaModelos'
import type { PropsDetalles } from './VentanaDetalle'

type Pestana = 'resumen' | 'atributos' | 'modelos'

export function DetallesTipo({ id, abierta, alCerrar }: PropsDetalles) {
  const { data: t, error } = useTipo(id)
  const eliminar = useEliminarTipo()
  const [pestana, setPestana] = useState<Pestana>('resumen')
  const [dialogo, setDialogo] = useState<'editar' | 'modelo' | null>(null)
  const atributos = t?.atributos ?? []

  const pestanas: PestanaFicha<Pestana>[] = t
    ? [
        { id: 'resumen', texto: 'Resumen', icono: LayoutGrid },
        { id: 'atributos', texto: 'Atributos técnicos', icono: ListChecks, cuenta: String(atributos.length) },
        { id: 'modelos', texto: 'Modelos', icono: MODELO, cuenta: String(t.modelos_count ?? 0) },
      ]
    : []

  return (
    <VentanaFicha
      titulo={`Detalles de ${t?.nombre ?? 'tipo'}`}
      abierta={abierta}
      alCerrar={alCerrar}
      cabecera={
        <CabeceraFicha
          icono={t ? iconoDeTipo(t.icono) : TIPO}
          tono={tonoDeTipo(t?.icono ?? '')}
          titulo={t?.nombre ?? 'Tipo'}
          subtitulo={t && `Tipo de dispositivo · ${t.categoria.nombre}`}
          pestanas={pestanas}
          pestana={pestana}
          alElegir={setPestana}
          alCerrar={alCerrar}
          textoCerrar="Cerrar (Esc)"
          accion={
            t &&
            (pestana === 'modelos' ? (
              <Button size="sm" variant="outline" onClick={() => setDialogo('modelo')}>
                <Plus /> Registrar modelo
              </Button>
            ) : (
              <>
                <Button size="sm" variant="outline" onClick={() => setDialogo('editar')}>
                  <Pencil /> Editar
                </Button>
                <BotonEliminar id={t.id} nombre={t.nombre} descripcion="Solo puede eliminarse si no tiene modelos registrados." eliminar={eliminar} alEliminar={alCerrar} />
              </>
            ))
          }
        />
      }
      encima={
        t && (
          <>
            <DialogoTipo tipo={t} abierto={dialogo === 'editar'} alCerrar={() => setDialogo(null)} />
            <DialogoModelo tipoId={t.id} abierto={dialogo === 'modelo'} alCerrar={() => setDialogo(null)} />
          </>
        )
      }
    >
      {!t ? (
        <p className="text-muted-foreground">
          {!error ? 'Cargando…' : isAxiosError(error) && error.response?.status === 404 ? 'Este tipo no existe.' : 'No se pudo cargar el tipo.'}
        </p>
      ) : pestana === 'modelos' ? (
        <ListaModelos tipoId={t.id} vacio="No tiene modelos registrados." />
      ) : pestana === 'atributos' ? (
        <Atributos atributos={atributos} />
      ) : (
        <div className="grid grid-cols-[repeat(auto-fit,minmax(16rem,1fr))] gap-3">
          <TarjetaCambio icono={CATEGORIA.icono} etiqueta="Categoría" valor={t.categoria.nombre}>
            <IconoEnlace texto={`Ver ${t.categoria.nombre}`} icono={Eye} enlace={<EnlaceDetalle clase="categoria" id={t.categoria.id} />} />
          </TarjetaCambio>
          <TarjetaCambio
            icono={MODELO}
            etiqueta="Modelos"
            valor={contar(t.modelos_count ?? 0, 'modelo', 'modelos')}
            accion={{ texto: 'Ver', nombre: 'Ver sus modelos', alPresionar: () => setPestana('modelos') }}
          />
          <GrupoDatos
            titulo="Datos"
            ancho
            datos={[
              ['Nombre', t.nombre],
              ['Clase', claseDeTipo(t)],
              ['Prefijo en los nombres', t.prefijo_nombre],
              ['Se piden al registrarlo', contar(atributos.length, 'atributo técnico', 'atributos técnicos')],
            ]}
          />
        </div>
      )}
    </VentanaFicha>
  )
}

function Atributos({ atributos }: { atributos: Atributo[] }) {
  if (atributos.length === 0) {
    return <p className="rounded-xl border border-dashed p-4 text-center text-sm text-muted-foreground">No pide atributos técnicos. Se agregan con «Editar».</p>
  }
  return (
    <>
      <ol className="divide-y overflow-hidden rounded-xl border bg-card shadow-xs">
        {atributos.map((a) => (
          <li key={a.id} className="flex items-center gap-3 px-3 py-2 text-sm">
            <div className="min-w-0 flex-1">
              <p className="font-medium break-words">{a.etiqueta}</p>
              <p className="text-xs break-words text-muted-foreground">
                {TIPOS_DATO[a.tipo_dato]}
                {!!a.opciones?.length && `: ${a.opciones.join(', ')}`}
              </p>
            </div>
            <span className="text-xs text-muted-foreground">{a.obligatorio ? 'Obligatorio' : 'Opcional'}</span>
          </li>
        ))}
      </ol>
      <p className="mt-2 text-xs text-muted-foreground">Se piden en este orden al registrar un equipo.</p>
    </>
  )
}
