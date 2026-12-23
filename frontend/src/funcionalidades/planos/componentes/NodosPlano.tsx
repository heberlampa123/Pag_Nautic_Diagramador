import { memo, useContext } from 'react'
import { NodeResizer, type Node, type NodeProps } from '@xyflow/react'
import { iconoDeTipo, tonoDeTipo } from '@/funcionalidades/catalogo/iconos'
import type { EstadoDispositivo } from '@/funcionalidades/dispositivos/tipos'
import { ContextoPlano } from '../contexto'
import type { CapaPlano } from '../tipos'

/** `conFondo`: los muros los pone la imagen o el dibujo. `guia`: se marca su borde, para dibujar los muros siguiéndolo. */
export type NodoAmbiente = Node<
  { nombre: string; codigo: string | null; tipo: string; editable: boolean; enfocado: boolean; conteo: number; alejado: boolean; conFondo?: boolean; guia?: boolean },
  'ambiente'
>
/** Imagen de fondo del piso: va debajo de todo; con `ajustable`, se arrastra y cambia de tamaño (manteniendo la proporción). */
export type NodoFondo = Node<{ url: string; ajustable?: boolean; opacidad?: number }, 'fondo'>
export type NodoDispositivo = Node<
  {
    nombre: string
    codigo: string
    icono: string
    tipo: string
    estado: EstadoDispositivo
    capa: CapaPlano
    ambienteId: number
    montados: number | null
  },
  'dispositivo'
>

/** Mantenimiento o avería: borde de color (RN-45). */
const BORDE_ESTADO: Partial<Record<EstadoDispositivo, string>> = {
  en_mantenimiento: 'border-amber-500',
  averiado: 'border-red-600',
  en_almacen: 'border-dashed border-muted-foreground',
}

/** Contenedor de un ambiente: se arrastra y redimensiona si el usuario edita el plano (RF-34). */
export const Ambiente = memo(function Ambiente({ data, selected }: NodeProps<NodoAmbiente>) {
  const { alCambiar } = useContext(ContextoPlano)
  return (
    <>
      <NodeResizer
        isVisible={data.editable && selected}
        minWidth={80}
        minHeight={60}
        color="var(--color-primary)"
        onResizeEnd={alCambiar}
      />
      {/* Con plano (imagen o dibujo), los muros los pone el plano: el ambiente es transparente y solo se marca al elegirlo. */}
      <div
        className={`flex size-full flex-col rounded-md border-2 p-2 text-left ${data.conFondo ? 'border-dashed' : 'bg-background/70'} ${
          data.enfocado ? 'border-primary' : selected ? 'border-primary/70' : data.guia ? 'border-foreground/25' : data.conFondo ? 'border-transparent' : 'border-foreground/30'
        }`}
      >
        {/* Solo el nombre, como en la topología física: el tipo se ve en el panel de la derecha. */}
        <span className="truncate text-[10px] leading-tight font-medium" title={`${data.tipo}${data.codigo ? ` · ${data.codigo}` : ''}`}>
          {data.nombre}
        </span>
        {data.alejado && (
          <span className="m-auto rounded-full bg-primary px-3 py-1 text-2xl font-semibold text-primary-foreground" title="Dispositivos">
            {data.conteo}
          </span>
        )}
      </div>
    </>
  )
})

export const Dispositivo = memo(function Dispositivo({ data, selected }: NodeProps<NodoDispositivo>) {
  const Icono = iconoDeTipo(data.icono)
  const tono = tonoDeTipo(data.icono)
  return (
    <div className="flex w-16 flex-col items-center gap-0.5" title={`${data.nombre} · ${data.tipo}`}>
      <span
        className={`relative flex size-10 items-center justify-center rounded-xl border-2 shadow-sm ${tono.fondo} ${
          selected ? 'border-primary' : (BORDE_ESTADO[data.estado] ?? 'border-transparent')
        }`}
      >
        <Icono className={`size-6 ${tono.icono}`} aria-hidden />
        {data.montados !== null && data.montados > 0 && (
          <span className="absolute -top-2 -right-2 rounded-full bg-secondary px-1 text-[10px] font-medium">{data.montados}</span>
        )}
      </span>
      <span className="max-w-16 truncate rounded bg-canvas/80 px-0.5 text-[10px] leading-tight font-medium">{data.nombre}</span>
    </div>
  )
})

/** Imagen de referencia debajo de todo (sin escala real, RF-07). */
export const Fondo = memo(function Fondo({ data, selected }: NodeProps<NodoFondo>) {
  const { alCambiar } = useContext(ContextoPlano)
  return (
    <>
      <NodeResizer isVisible={!!data.ajustable && selected} keepAspectRatio minWidth={100} color="var(--color-primary)" onResizeEnd={alCambiar} />
      <img
        src={data.url}
        alt=""
        // Ocupa el ancho del nodo: sin ancho guardado, el nodo toma el tamaño natural de la imagen al cargarla.
        className={`pointer-events-none block h-auto w-full max-w-none select-none dark:hue-rotate-180 dark:invert ${data.ajustable ? 'outline-2 outline-primary/60 outline-dashed' : ''}`}
        style={{ opacity: data.opacidad ?? 0.6 }}
        draggable={false}
      />
    </>
  )
})
