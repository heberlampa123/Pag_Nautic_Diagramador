import { useState } from 'react'
import { AlertTriangle, Bookmark, BookmarkPlus, CircleDashed, LayoutGrid, Network, Pencil, Router, Trash2 } from 'lucide-react'
import { toast } from 'sonner'
import { BotonEliminar } from '@/componentes/comunes/BotonEliminar'
import { Confirmacion } from '@/componentes/comunes/Confirmacion'
import { CabeceraFicha, GrupoDatos, type PestanaFicha } from '@/componentes/comunes/Ficha'
import { FilaFicha, ListaFicha } from '@/componentes/comunes/ListaFicha'
import { VentanaFicha } from '@/componentes/comunes/VentanaFicha'
import { Button } from '@/componentes/ui/button'
import { tonoDeTipo } from '@/funcionalidades/catalogo/iconos'
import { EnlaceFicha } from '@/funcionalidades/dispositivos/componentes/EnlaceFicha'
import { useFicha } from '@/funcionalidades/dispositivos/ficha'
import { mensajeError } from '@/funcionalidades/seguridad/errores'
import { nombreVlan } from '@/funcionalidades/vlans/tipos'
import { useEliminarRed, useQuitarReserva, useRed } from '../hooks'
import type { DetalleRed, DireccionRed } from '../tipos'
import { DialogoRed, type ModoRed } from './DialogoRed'
import { DialogoReserva } from './DialogoReserva'
import { DialogoUsarRouter } from './DialogoUsarRouter'
import { EtiquetaOrigen } from './EtiquetaOrigen'

type Pestana = 'resumen' | 'ocupadas' | 'libres'

const TONO_RESERVA = { icono: 'text-violet-600 dark:text-violet-300', fondo: 'bg-violet-50 dark:bg-violet-950' }
const TONO_LIBRE = { icono: 'text-muted-foreground', fondo: 'bg-card' }
const numero = (n: number) => n.toLocaleString('es-BO')

/** Una red del plan: quién usa cada IP y cuáles quedan. */
export function DetallesRed({ id, puede, alCerrar }: { id: number; puede: boolean; alCerrar: () => void }) {
  const { data: r, isError } = useRed(id)
  const { fichaId } = useFicha()
  const [pestana, setPestana] = useState<Pestana>('resumen')
  const [editar, setEditar] = useState<ModoRed | null>(null)
  const [reservar, setReservar] = useState<string | null>(null)
  const [enRouter, setEnRouter] = useState(false)
  const eliminar = useEliminarRed()

  const pestanas: PestanaFicha<Pestana>[] = r
    ? [
        { id: 'resumen', texto: 'Resumen', icono: LayoutGrid },
        { id: 'ocupadas', texto: 'IP ocupadas', icono: Network, cuenta: numero(r.direcciones.length) },
        { id: 'libres', texto: 'IP libres', icono: CircleDashed, cuenta: numero(r.uso.libres) },
      ]
    : []
  // Mejor una que el DHCP no entrega.
  const propuesta = (r?.tramos_libres.find((t) => !t.dhcp) ?? r?.tramos_libres[0])?.desde

  return (
    <VentanaFicha
      titulo={`Red ${r?.red ?? ''}`}
      abierta={!fichaId}
      alCerrar={alCerrar}
      cabecera={
        <CabeceraFicha
          icono={Network}
          tono={tonoDeTipo('router')}
          titulo={r?.red ?? 'Red'}
          subtitulo={r && [r.vlan && nombreVlan(r.vlan), r.descripcion].filter(Boolean).join(' · ')}
          pestanas={pestanas}
          pestana={pestana}
          alElegir={setPestana}
          alCerrar={alCerrar}
          textoCerrar="Cerrar (Esc)"
          accion={
            r &&
            puede &&
            (pestana === 'resumen' ? (
              <>
                <BotonEliminar
                  id={r.id}
                  nombre={r.red}
                  descripcion="Sale del plan; los routers y equipos no cambian. Antes deben quitarse sus IP reservadas."
                  eliminar={eliminar}
                  alEliminar={alCerrar}
                />
                {r.propuesta && (
                  <Button size="sm" onClick={() => setEnRouter(true)}>
                    <Router /> Usar en un router
                  </Button>
                )}
                <Button size="sm" variant="outline" onClick={() => setEditar({ modo: 'editar', red: r })}>
                  <Pencil /> Editar
                </Button>
              </>
            ) : (
              propuesta && (
                <Button size="sm" variant="outline" onClick={() => setReservar(propuesta)}>
                  <BookmarkPlus /> Reservar IP
                </Button>
              )
            ))
          }
        />
      }
      encima={
        <>
          <DialogoRed abierto={editar} alCerrar={() => setEditar(null)} />
          {r && <DialogoUsarRouter abierto={enRouter} red={r} alCerrar={() => setEnRouter(false)} />}
          {r && <DialogoReserva red={r} ip={reservar} alCerrar={() => setReservar(null)} />}
        </>
      }
    >
      {r ? (
        <>
          {pestana === 'resumen' && <Resumen r={r} />}
          {pestana === 'ocupadas' && <Ocupadas direcciones={r.direcciones} puede={puede} />}
          {pestana === 'libres' && <Libres r={r} alReservar={puede ? setReservar : undefined} />}
        </>
      ) : (
        <p className="text-muted-foreground">{isError ? 'No se pudo cargar la red.' : 'Cargando…'}</p>
      )}
    </VentanaFicha>
  )
}

function Resumen({ r }: { r: DetalleRed }) {
  return (
    <div className="grid grid-cols-[minmax(0,1fr)] gap-3">
      {r.avisos.length > 0 && (
        <ul className="grid gap-1 rounded-xl border border-amber-500/40 bg-amber-500/10 p-3 text-sm">
          {r.avisos.map((a) => (
            <li key={a} className="flex gap-2">
              <AlertTriangle className="mt-0.5 size-4 shrink-0 text-amber-600 dark:text-amber-400" aria-hidden /> {a}
            </li>
          ))}
        </ul>
      )}
      <div className="grid grid-cols-[repeat(auto-fit,minmax(16rem,1fr))] gap-3">
        <GrupoDatos
          titulo="Red"
          datos={[
            ['Máscara', r.mascara],
            ['Puerta de enlace', r.puerta_enlace],
            ['VLAN', r.vlan ? nombreVlan(r.vlan) : 'Sin VLAN'],
            [r.routers.length > 1 ? 'Routers' : 'Router', r.routers.map((x) => x.nombre).join(', ') || 'Ninguno la usa'],
            ['DHCP', r.rangos_dhcp.map((x) => `${x.desde} – ${x.hasta}`).join(', ') || 'Sin DHCP'],
          ]}
        />
        <GrupoDatos
          titulo="Uso"
          datos={[
            ['Anotadas (reales)', numero(r.uso.anotadas)],
            ['Simuladas (DHCP)', numero(r.uso.simuladas)],
            ['Reservadas', numero(r.uso.reservadas)],
            ['Libres', numero(r.uso.libres)],
            ['Total', numero(r.uso.total)],
          ]}
        />
      </div>
    </div>
  )
}

function Ocupadas({ direcciones, puede }: { direcciones: DireccionRed[]; puede: boolean }) {
  return (
    <ListaFicha vacio="Ninguna IP ocupada todavía." mostrados={direcciones.length}>
      {direcciones.map((d) => {
        const equipo = d.equipo?.id
        return (
          <FilaFicha
            // Dos equipos pueden tener la misma IP si están en redes separadas.
            key={`${d.ip}-${d.origen}-${equipo ?? d.reserva_id ?? d.equipo?.nombre}`}
            icono={d.reserva_id ? Bookmark : Network}
            tono={d.reserva_id ? TONO_RESERVA : tonoDeTipo(d.origen === 'router' ? 'router' : 'generico')}
            nombre={d.ip}
            detalle={d.equipo?.nombre ?? d.motivo}
            estado={<EtiquetaOrigen origen={d.origen} />}
            enlace={
              equipo
                ? (className, contenido) => (
                    <EnlaceFicha id={equipo} className={className}>
                      {contenido}
                    </EnlaceFicha>
                  )
                : undefined
            }
            accion={puede && d.reserva_id && <QuitarReserva id={d.reserva_id} ip={d.ip} />}
          />
        )
      })}
    </ListaFicha>
  )
}

function QuitarReserva({ id, ip }: { id: number; ip: string }) {
  const quitar = useQuitarReserva()
  return (
    <Confirmacion
      disparador={
        <Button variant="ghost" size="icon-sm" className="text-muted-foreground hover:text-destructive" title="Quitar reserva" aria-label={`Quitar la reserva de ${ip}`} disabled={quitar.isPending} />
      }
      titulo={`Quitar la reserva de «${ip}»`}
      descripcion="La IP queda libre para cualquier equipo."
      confirmar="Quitar"
      peligroso
      alConfirmar={() => quitar.mutate(id, { onSuccess: () => toast.success(`IP ${ip} libre.`), onError: (e) => toast.error(mensajeError(e)) })}
    >
      <Trash2 />
    </Confirmacion>
  )
}

function Libres({ r, alReservar }: { r: DetalleRed; alReservar?: (ip: string) => void }) {
  return (
    <ListaFicha vacio="No quedan IP libres en esta red." mostrados={r.tramos_libres.length}>
      {r.tramos_libres.map((t) => (
        <FilaFicha
          key={t.desde}
          icono={CircleDashed}
          tono={TONO_LIBRE}
          nombre={t.cantidad === 1 ? t.desde : `${t.desde} – ${t.hasta}`}
          detalle={t.dhcp ? 'Las entrega el DHCP' : 'Fuera del DHCP: para anotar o reservar'}
          estado={<span className="text-xs text-muted-foreground tabular-nums">{t.cantidad === 1 ? '1 libre' : `${numero(t.cantidad)} libres`}</span>}
          enlace={
            alReservar &&
            ((className, contenido) => (
              <button type="button" title="Reservar una IP" className={`${className} cursor-pointer text-left`} onClick={() => alReservar(t.desde)}>
                {contenido}
              </button>
            ))
          }
        />
      ))}
    </ListaFicha>
  )
}
