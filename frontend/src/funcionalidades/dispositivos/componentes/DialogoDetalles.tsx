import { useState, type ReactNode } from 'react'
import { isAxiosError } from 'axios'
import { EthernetPort, Globe, History, LayoutGrid, Pencil, Server } from 'lucide-react'
import { useLocation } from 'react-router-dom'
import type { PestanaFicha } from '@/componentes/comunes/Ficha'
import { VentanaFicha } from '@/componentes/comunes/VentanaFicha'
import { Button } from '@/componentes/ui/button'
import { ListaPuertos } from '@/funcionalidades/conexiones/componentes/ListaPuertos'
import { useConexiones } from '@/funcionalidades/conexiones/hooks'
import { PanelIp } from '@/funcionalidades/topologia/componentes/PanelIp'
import { PanelWifi } from '@/funcionalidades/topologia/componentes/PanelWifi'
import { soloConsulta, useFicha, type PestanaEquipo as Pestana } from '../ficha'
import { useAdjuntos, useDispositivo } from '../hooks'
import { marcaYModelo } from '../textos'
import type { FichaDispositivo } from '../tipos'
import { DialogoEdicion } from './DialogoEdicion'
import { Historial } from './Historial'
import { ListaAdjuntos } from './ListaAdjuntos'
import { Mantenimientos } from './Mantenimientos'
import { CabeceraEquipo, DatosEquipo, EstadoFicha, SituacionEquipo } from './PartesFicha'
import { VistaRack } from './VistaRack'

/**
 * Detalles de un equipo en una ventana sobre cualquier pantalla (inventario, planos, topologías o buscador),
 * el estado, la ubicación, el custodio y el rack se cambian presionándolos y los datos con «Editar». Pasar a otro equipo desde un enlace conserva la pestaña.
 */
export default function DialogoDetalles({ id, alCerrar }: { id: number; alCerrar: () => void }) {
  const { data: d, error } = useDispositivo(id)
  const enTopologia = useLocation().pathname.startsWith('/topologia')
  const [pedida, setPestana] = useState<Pestana>(useFicha().pestana ?? 'resumen')
  const [editando, setEditando] = useState(false)

  const conexiones = useConexiones(id, false)

  const pestanas: PestanaFicha<Pestana>[] = []
  if (d) {
    const conCable = d.interfaces.filter((i) => i.medio !== 'inalambrico')
    const ocupados = new Set(conexiones.data?.map((c) => c.propio.interfaz_id)).size
    pestanas.push({ id: 'resumen', texto: 'Resumen', icono: LayoutGrid })
    if (d.ocupacion) pestanas.push({ id: 'rack', texto: 'Posiciones', icono: Server })
    if (d.interfaces.length > 0) {
      const cuenta = conexiones.data && conCable.length > 0 ? `${ocupados}/${conCable.length}` : undefined
      pestanas.push({ id: 'puertos', texto: 'Puertos', icono: EthernetPort, cuenta })
    }
    if (!d.tipo.es_pasivo && !d.tipo.es_rack) pestanas.push({ id: 'red', texto: 'Red', icono: Globe })
    pestanas.push({ id: 'historial', texto: 'Historial', icono: History })
  }
  const pestana = pestanas.some((p) => p.id === pedida) ? pedida : 'resumen'
  const codigo = isAxiosError(error) ? error.response?.status : undefined

  return (
    <VentanaFicha
      titulo={`Detalles de ${d?.nombre ?? 'dispositivo'}`}
      alCerrar={alCerrar}
      cabecera={
        <CabeceraEquipo
          icono={d?.tipo.icono ?? ''}
          titulo={d?.nombre ?? 'Dispositivo'}
          subtitulo={d && `${d.tipo.nombre} · ${marcaYModelo(d.marca.nombre, d.modelo.nombre)}`}
          estado={d && <EstadoFicha key={d.id} d={d} editable={!enTopologia} />}
          pestanas={pestanas}
          pestana={pestana}
          alElegir={setPestana}
          alCerrar={alCerrar}
          textoCerrar="Cerrar (Esc)"
          accion={
            // En las topologías los datos del equipo solo se consultan.
            d?.puede_editar && !enTopologia && pestana === 'resumen' && (
              <Button size="sm" variant="outline" onClick={() => setEditando(true)}>
                <Pencil /> Editar
              </Button>
            )
          }
        />
      }
      encima={d && <DialogoEdicion dispositivo={d} abierto={editando} alCerrar={() => setEditando(false)} />}
    >
      {d ? (
        <Contenido key={d.id} ficha={d} enTopologia={enTopologia} pestana={pestana} />
      ) : (
        <p className="text-muted-foreground">
          {!error ? 'Cargando…' : codigo === 403 ? 'Este equipo está fuera de su ámbito.' : codigo === 404 ? 'Este equipo no existe.' : 'No se pudo cargar la ficha.'}
        </p>
      )}
    </VentanaFicha>
  )
}

/** Dos columnas si hay lugar. */
const COLUMNAS = 'grid grid-cols-[minmax(0,1fr)] items-start gap-3 md:grid-cols-2'

function Contenido({ ficha, enTopologia, pestana }: { ficha: FichaDispositivo; enTopologia: boolean; pestana: Pestana }) {
  const d = enTopologia ? soloConsulta(ficha) : ficha

  return (
    <>
      {pestana === 'resumen' && <Resumen d={d} situacion={<SituacionEquipo d={ficha} enlaces soloEdificio={enTopologia} />} />}
      {pestana === 'rack' && d.ocupacion && d.capacidad_rack_u && (
        <div className="mx-auto grid max-w-md gap-4">
          <p className="px-2 text-xs text-muted-foreground">
            {d.ocupacion.u_libres} de {d.capacidad_rack_u} U libres
          </p>
          <VistaRack capacidad={d.capacidad_rack_u} equipos={d.ocupacion.equipos} />
        </div>
      )}
      {pestana === 'puertos' && <ListaPuertos d={d} />}
      {pestana === 'red' && (
        <div className="grid grid-cols-[repeat(auto-fit,minmax(18rem,1fr))] items-start gap-3">
          <PanelIp dispositivoId={d.id} />
          <PanelWifi dispositivoId={d.id} />
        </div>
      )}
      {pestana === 'historial' && (
        <div className={COLUMNAS}>
          <Mantenimientos dispositivoId={d.id} puedeOperar={d.puede_operar} />
          <Historial dispositivoId={d.id} />
        </div>
      )}
    </>
  )
}

function Resumen({ d, situacion }: { d: FichaDispositivo; situacion: ReactNode }) {
  const adjuntos = useAdjuntos(d.id)

  return (
    <div className="grid grid-cols-[minmax(0,1fr)] gap-3">
      {d.estado === 'dado_de_baja' && (
        <p className="rounded-lg border border-dashed p-2 text-xs text-muted-foreground">
          Dado de baja: ya no se modifica y conserva su historial.
          {d.referencia_baja && ` Trámite de activos fijos: ${d.referencia_baja}.`}
        </p>
      )}
      {situacion}
      <DatosEquipo d={d} />
      <section className="rounded-xl border bg-card p-3 shadow-xs">
        <ListaAdjuntos titulo="Fotos y documentos" dispositivoId={d.id} adjuntos={adjuntos.data ?? []} puedeModificar={d.puede_adjuntar} />
      </section>
    </div>
  )
}
