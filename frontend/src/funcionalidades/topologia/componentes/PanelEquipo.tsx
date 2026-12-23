import { useState, type ReactNode } from 'react'
import { Maximize2, PackageMinus, Radio } from 'lucide-react'
import type { PestanaFicha } from '@/componentes/comunes/Ficha'
import { Button } from '@/componentes/ui/button'
import { EnlaceFicha } from '@/funcionalidades/dispositivos/componentes/EnlaceFicha'
import { Historial } from '@/funcionalidades/dispositivos/componentes/Historial'
import { CabeceraEquipo, DatosEquipo, EstadoFicha, SituacionEquipo } from '@/funcionalidades/dispositivos/componentes/PartesFicha'
import { soloConsulta } from '@/funcionalidades/dispositivos/ficha'
import { useDispositivo } from '@/funcionalidades/dispositivos/hooks'
import { marcaYModelo } from '@/funcionalidades/dispositivos/textos'
import type { EstadoDispositivo } from '@/funcionalidades/dispositivos/tipos'
import { PanelIp } from './PanelIp'
import { PanelWifi } from './PanelWifi'
import { PuertosEquipo } from './PuertosEquipo'

interface EquipoElegido {
  id: number
  nombre: string
  tipo: string
  icono: string
  estado: EstadoDispositivo
  detalle?: string | null
  visible?: boolean
}

type Pestana = 'resumen' | 'puertos' | 'red' | 'historial'

/**
 * Detalles de un equipo elegido en el plano o en la topología, organizados como su ficha: resumen, puertos, red e historial.
 * Aquí se cambian su red y, dentro del edificio, su ubicación y custodio; lo demás se edita en el inventario. Elegir otro equipo conserva la pestaña. Se cablea tomando un cable del panel izquierdo y llevándolo de un equipo a otro.
 */
export function PanelEquipo({
  equipo,
  alCerrar,
  alQuitar,
  alProbar,
  enRack = false,
  puertos,
  children,
}: {
  equipo: EquipoElegido
  alCerrar: () => void
  /** Quitarlo de su ambiente (vistas físicas); se ofrece solo a quien puede. */
  alQuitar?: () => void
  alProbar?: () => void
  /** En la vista del rack: abre en la red y los puertos no se repiten (ya están en el frente). */
  enRack?: boolean
  puertos?: ReactNode
  children?: ReactNode
}) {
  const visible = equipo.visible ?? true
  const { data: d, isError } = useDispositivo(visible ? equipo.id : 0)
  const [pedida, setPestana] = useState<Pestana>(enRack ? 'red' : 'resumen')

  const pestanas: PestanaFicha<Pestana>[] = [{ id: 'resumen', texto: 'Resumen' }]
  if (visible) {
    if (!enRack && (!d || d.interfaces.length > 0 || puertos)) pestanas.push({ id: 'puertos', texto: 'Puertos' })
    // Un patch panel, un ODF o un rack no tienen red que configurar.
    if (!d || (!d.tipo.es_pasivo && !d.tipo.es_rack)) pestanas.push({ id: 'red', texto: 'Red' })
    pestanas.push({ id: 'historial', texto: 'Historial' })
  }
  const pestana = pestanas.some((p) => p.id === pedida) ? pedida : 'resumen'

  return (
    <div className="min-h-full bg-background text-sm">
      <CabeceraEquipo
        icono={equipo.icono}
        titulo={equipo.nombre}
        subtitulo={[equipo.tipo, d ? marcaYModelo(d.marca.nombre, d.modelo.nombre) : equipo.detalle].filter(Boolean).join(' · ')}
        estado={d && <EstadoFicha d={d} />}
        pestanas={pestanas}
        pestana={pestana}
        alElegir={setPestana}
        alCerrar={alCerrar}
        textoCerrar="Cerrar"
        className="sticky top-0 z-10 bg-background"
      />
      <div key={equipo.id} className="grid grid-cols-[minmax(0,1fr)] gap-4 px-2 py-4">
        {pestana === 'resumen' && (
          <>
            {d ? (
              <SituacionEquipo d={d} soloEdificio />
            ) : (
              <p className="px-2 text-xs text-muted-foreground">
                {!visible ? 'Fuera de su ámbito.' : isError ? 'No se pudieron cargar sus datos.' : 'Cargando…'}
              </p>
            )}
            <div className="flex flex-wrap gap-2 empty:hidden">
              {visible && (
                <Button size="sm" variant="outline" title="Ver la ficha completa" nativeButton={false} render={<EnlaceFicha id={equipo.id} />}>
                  <Maximize2 /> Ficha completa
                </Button>
              )}
              {alProbar && d && !d.tipo.es_pasivo && !d.tipo.es_rack && (
                <Button size="sm" variant="outline" title="Ver si se comunica con otro equipo o con internet" onClick={alProbar}>
                  <Radio /> Probar conexión
                </Button>
              )}
              {children}
              {alQuitar && d?.puede_quitar && (
                <Button size="sm" variant="outline" className="text-destructive" title="Devolverlo al almacén" onClick={alQuitar}>
                  <PackageMinus /> Quitar
                </Button>
              )}
            </div>
            {d && <DatosEquipo d={soloConsulta(d)} soloLlenos />}
          </>
        )}
        {pestana === 'puertos' && (
          <div className="px-2 [&>:first-child]:mt-0">
            <PuertosEquipo dispositivoId={equipo.id} nombre={equipo.nombre} icono={equipo.icono} />
            {puertos}
          </div>
        )}
        {pestana === 'red' && (
          <div className="grid grid-cols-[minmax(0,1fr)] gap-3">
            <PanelIp dispositivoId={equipo.id} />
            <PanelWifi dispositivoId={equipo.id} />
          </div>
        )}
        {pestana === 'historial' && <Historial dispositivoId={equipo.id} />}
      </div>
    </div>
  )
}
