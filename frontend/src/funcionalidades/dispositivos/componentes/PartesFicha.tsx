import { formatearDia } from '@/lib/fechas'
import { useState } from 'react'
import { ChevronDown, Eye, Map, MapPin, Server, UserRound, Waypoints } from 'lucide-react'
import { Link } from 'react-router-dom'
import { CabeceraFicha, GrupoDatos, IconoEnlace, TarjetaCambio, type Dato, type PropsCabecera } from '@/componentes/comunes/Ficha'
import { Badge } from '@/componentes/ui/badge'
import { iconoDeTipo, tonoDeTipo } from '@/funcionalidades/catalogo/iconos'
import { lineasUbicacion } from '../textos'
import { ESTADOS, type AtributoConValor, type FichaDispositivo } from '../tipos'
import { DialogoMontaje } from './DialogoMontaje'
import { DialogosCicloVida, type Cambio } from './DialogosCicloVida'
import { EnlaceFicha } from './EnlaceFicha'
import { EtiquetaEstado, EtiquetaGarantia } from './EtiquetaEstado'

/* Piezas comunes a la ventana de detalles y al panel de detalles de los diagramas, para que se lean igual. */

function textoAtributo({ tipo_dato, valor }: AtributoConValor) {
  if (valor === null) return null
  if (tipo_dato === 'booleano') return valor ? 'Sí' : 'No'
  return tipo_dato === 'fecha' ? formatearDia(String(valor)) : String(valor)
}

export function CabeceraEquipo<P extends string>({ icono, ...props }: Omit<PropsCabecera<P>, 'icono' | 'tono'> & { icono: string }) {
  return <CabeceraFicha {...props} icono={iconoDeTipo(icono)} tono={tonoDeTipo(icono)} />
}

/** Estado del equipo junto a su nombre; con permiso, se presiona para cambiarlo. */
export function EstadoFicha({ d, editable = false }: { d: FichaDispositivo; editable?: boolean }) {
  const [cambiando, setCambiando] = useState(false)
  if (!editable || !d.puede_operar) return <EtiquetaEstado estado={d.estado} />
  return (
    <>
      <button
        type="button"
        title="Cambiar estado"
        aria-label={`Estado: ${ESTADOS[d.estado]}. Cambiar estado`}
        onClick={() => setCambiando(true)}
        className="group flex items-center gap-0.5 rounded-full pr-1 text-muted-foreground outline-none transition-colors hover:bg-accent hover:text-foreground focus-visible:ring-3 focus-visible:ring-ring/50"
      >
        <EtiquetaEstado estado={d.estado} />
        <ChevronDown className="size-3.5" aria-hidden />
      </button>
      <DialogosCicloVida dispositivo={d} cambio={cambiando ? 'estado' : null} alCerrar={() => setCambiando(false)} />
    </>
  )
}

/**
 * Ubicación, custodio y rack del equipo, cada uno en una tarjeta que se presiona para cambiarlo. `enlaces`: ir a su plano y a su topología.
 * `soloEdificio` (topologías): la ubicación y el custodio cambian solo dentro de su edificio, y el rack no.
 */
export function SituacionEquipo({ d, enlaces = false, soloEdificio = false }: { d: FichaDispositivo; enlaces?: boolean; soloEdificio?: boolean }) {
  const [cambio, setCambio] = useState<Cambio | null>(null)
  const [montando, setMontando] = useState(false)
  const [cerca, general] = lineasUbicacion(d.ubicacion?.nombre ?? '')
  const operar = (c: Cambio, nombre: string, texto = 'Cambiar') =>
    d.puede_operar && (!soloEdificio || d.ubicacion) ? { texto, nombre, alPresionar: () => setCambio(c) } : undefined

  return (
    <>
      <div className="grid grid-cols-[repeat(auto-fit,minmax(13rem,1fr))] gap-3">
        <TarjetaCambio
          icono={MapPin}
          etiqueta="Ubicación"
          valor={d.ubicacion ? cerca : 'Por ubicar'}
          detalle={d.ubicacion ? general : 'Arrástrelo a un ambiente en Topología física'}
          accion={operar('ubicacion', 'Cambiar ubicación')}
          compacta={soloEdificio}
        >
          {enlaces && d.ubicacion && d.estado !== 'dado_de_baja' && (
            <>
              <IconoEnlace
                texto="Ver en el plano"
                icono={Map}
                enlace={<Link to={`/infraestructura/piso/${d.ubicacion.piso_id}/plano?ambiente=${d.ubicacion.ambiente_id}`} />}
              />
              <IconoEnlace
                texto="Ver en la topología"
                icono={Waypoints}
                enlace={<Link to={`/topologia-fisica/${d.ubicacion.edificio_id}?piso=${d.ubicacion.piso_id}`} />}
              />
            </>
          )}
        </TarjetaCambio>
        {d.custodio !== undefined && (
          <TarjetaCambio
            icono={UserRound}
            etiqueta="Custodio"
            valor={d.custodio?.nombre_completo ?? 'Sin custodio'}
            detalle={d.custodio && !d.custodio.activo ? 'Inactivo' : undefined}
            accion={operar('custodio', d.custodio ? 'Cambiar custodio' : 'Asignar custodio', d.custodio ? 'Cambiar' : 'Asignar')}
            compacta={soloEdificio}
          />
        )}
        {!d.tipo.es_rack && (
          <TarjetaCambio
            icono={Server}
            etiqueta="Rack"
            valor={d.montaje?.rack.nombre ?? 'Sin montar'}
            detalle={d.montaje?.texto}
            accion={
              d.puede_editar && !soloEdificio
                ? { texto: d.montaje ? 'Cambiar' : 'Montar', nombre: d.montaje ? 'Cambiar rack' : 'Montar en rack', alPresionar: () => setMontando(true) }
                : undefined
            }
            compacta={soloEdificio}
          >
            {d.montaje && <IconoEnlace texto={`Ver ${d.montaje.rack.nombre}`} icono={Eye} enlace={<EnlaceFicha id={d.montaje.rack.id} />} />}
          </TarjetaCambio>
        )}
      </div>
      <DialogosCicloVida dispositivo={d} cambio={cambio} alCerrar={() => setCambio(null)} soloEdificio={soloEdificio} />
      {!d.tipo.es_rack && <DialogoMontaje dispositivo={d} abierto={montando} alCerrar={() => setMontando(false)} />}
    </>
  )
}

/** Identificación, compra y especificaciones. `soloLlenos`: omite los datos vacíos (paneles de los diagramas). */
export function DatosEquipo({ d, soloLlenos = false }: { d: FichaDispositivo; soloLlenos?: boolean }) {
  const ver = (datos: Dato[]) => datos.filter(([, valor]) => !soloLlenos || valor)

  return (
    <div className="grid grid-cols-[repeat(auto-fit,minmax(16rem,1fr))] gap-3">
      <GrupoDatos
        titulo="Identificación"
        datos={ver([
          ['Código interno', d.codigo_interno],
          ['Patrimonial', d.pendiente_codigo ? <Badge variant="outline">Pendiente</Badge> : d.codigo_patrimonial],
          ['Serie', d.numero_serie],
          d.tipo.es_rack ? ['Capacidad', `${d.capacidad_rack_u} U`] : ['MAC', d.direccion_mac],
          ...(d.nombre_stack ? [['Stack', d.nombre_stack] as Dato] : []),
          ...(d.modelo.estado_revision === 'por_revisar' ? [['Modelo', <Badge variant="outline">Por revisar</Badge>] as Dato] : []),
        ])}
      />
      <GrupoDatos
        titulo="Compra y garantía"
        datos={ver([
          ['Adquisición', formatearDia(d.fecha_adquisicion)],
          ['Proveedor', d.proveedor],
          ['Garantía hasta', formatearDia(d.garantia_hasta)],
          ...(d.garantia_hasta ? [['Garantía', <EtiquetaGarantia hasta={d.garantia_hasta} />] as Dato] : []),
        ])}
      />
      <GrupoDatos ancho titulo="Especificaciones" datos={ver(d.atributos.map((a) => [a.etiqueta, textoAtributo(a)]))} />
    </div>
  )
}
