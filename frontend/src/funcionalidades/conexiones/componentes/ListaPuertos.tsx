import { formatearFecha } from '@/lib/fechas'
import { useState, type ReactNode } from 'react'
import { ArrowRight, ChevronDown, Plus, RefreshCw, Route, SlidersHorizontal, Tag, Tags, Unplug } from 'lucide-react'
import { Badge } from '@/componentes/ui/badge'
import { Button } from '@/componentes/ui/button'
import type { Medio } from '@/funcionalidades/catalogo/tipos'
import { DialogoPuerto } from '@/funcionalidades/dispositivos/componentes/DialogoPuerto'
import { EnlaceFicha } from '@/funcionalidades/dispositivos/componentes/EnlaceFicha'
import type { FichaDispositivo, Interfaz } from '@/funcionalidades/dispositivos/tipos'
import { DialogoRecorrido } from '@/funcionalidades/topologia/componentes/DialogoRecorrido'
import { DialogoVlanPuerto, type PuertoConVlan } from '@/funcionalidades/vlans/componentes/DialogoVlanPuerto'
import { EtiquetaVlan } from '@/funcionalidades/vlans/componentes/EtiquetaVlan'
import { ESTILO_FUNCION, rotulosFuncion } from '../funcionPuerto'
import { useConexiones, usePuertosDisponibles } from '../hooks'
import { TRAMOS, textoPuerto, type Conexion } from '../tipos'
import { DialogoConectar, type PropuestaConexion } from './DialogoConectar'
import { DialogoDatosCable } from './DialogoDatosCable'
import { DialogoDesconectar } from './DialogoDesconectar'

const MEDIOS: Record<Medio, string> = { cobre: 'Cobre', fibra: 'Fibra', inalambrico: 'Inalámbrico', consola: 'Consola' }

type Filtro = 'todos' | 'conectados' | 'libres' | 'anteriores'

const fecha = (iso: string) => formatearFecha(iso, false)

const textoCable = (c: Conexion) =>
  [
    [c.cable.tipo, c.cable.categoria].filter(Boolean).join(' '),
    c.tramo && TRAMOS[c.tramo],
    c.longitud_m !== null && `${c.longitud_m} m`,
    c.es_cruzado && 'cruzado',
    c.etiqueta && `etiqueta ${c.etiqueta}`,
  ]
    .filter(Boolean)
    .join(' · ')

/**
 * Puertos del equipo en una sola lista, con lo que tiene conectado cada uno (RF-18). Al presionar un puerto se ven su
 * cable y sus acciones. «Anteriores»: conexiones que ya terminaron (RF-38).
 */
export function ListaPuertos({ d }: { d: FichaDispositivo }) {
  const [filtro, setFiltro] = useState<Filtro>('todos')
  const [abierto, setAbierto] = useState<number | null>(null)
  const { data: conexiones, isPending, isError } = useConexiones(d.id, false)
  const puertos = usePuertosDisponibles(d.id, null, null)
  const [propuesta, setPropuesta] = useState<PropuestaConexion | null>(null)
  const [datos, setDatos] = useState<Conexion | null>(null)
  const [desconectar, setDesconectar] = useState<Conexion | null>(null)
  const [recorrido, setRecorrido] = useState<number | null>(null)
  const [ajuste, setAjuste] = useState<Interfaz | null>(null)
  const [puertoVlan, setPuertoVlan] = useState<PuertoConVlan | null>(null)

  if (isPending) return <p className="text-sm text-muted-foreground">Cargando…</p>
  if (isError) return <p className="text-sm text-destructive">No se pudieron cargar las conexiones.</p>

  const origen = { id: d.id, nombre: d.nombre, ubicacion: d.ubicacion?.nombre ?? 'Por ubicar' }
  const conectar = (puertoId?: number) => setPropuesta({ origen, puertoId })
  const de = (i: Interfaz) => conexiones.filter((c) => c.propio.interfaz_id === i.id)
  const libre = (i: Interfaz) => i.habilitada && i.medio !== 'inalambrico' && de(i).length === 0
  const grupos: Record<Exclude<Filtro, 'anteriores'>, Interfaz[]> = {
    todos: d.interfaces,
    conectados: d.interfaces.filter((i) => de(i).length > 0),
    libres: d.interfaces.filter(libre),
  }
  const filtros: [Filtro, string, number?][] = [
    ['todos', 'Todos', grupos.todos.length],
    ['conectados', 'Conectados', grupos.conectados.length],
    ['libres', 'Libres', grupos.libres.length],
    ['anteriores', 'Anteriores'],
  ]
  const rotulos = rotulosFuncion(puertos.data?.puertos ?? [])
  const funciones = new Map(puertos.data?.puertos.map((p) => [p.id, p.funcion]))
  const deVlan = new Map(puertos.data?.puertos.map((p) => [p.id, p]))

  return (
    <div className="grid grid-cols-[minmax(0,1fr)] gap-3">
      <div className="flex flex-wrap items-center gap-1.5">
        {filtros.map(([f, texto, cuenta]) => (
          <button
            key={f}
            type="button"
            aria-pressed={f === filtro}
            title={f === 'anteriores' ? 'Conexiones que ya terminaron' : undefined}
            onClick={() => setFiltro(f)}
            className={`flex h-7 items-center gap-1.5 rounded-full border px-3 text-xs transition-colors outline-none focus-visible:ring-3 focus-visible:ring-ring/50 ${
              f === filtro ? 'border-primary/50 bg-primary/10 font-medium text-primary' : 'text-muted-foreground hover:bg-accent hover:text-foreground'
            }`}
          >
            {texto}
            {cuenta !== undefined && <span className="tabular-nums opacity-70">{cuenta}</span>}
          </button>
        ))}
        {d.puede_conectar && (
          <Button size="sm" variant="outline" className="ml-auto" onClick={() => conectar()}>
            <Plus /> Conectar
          </Button>
        )}
      </div>

      {filtro === 'anteriores' ? (
        <Anteriores dispositivoId={d.id} />
      ) : grupos[filtro].length === 0 ? (
        <Vacio>{filtro === 'conectados' ? 'Ningún puerto conectado.' : 'No quedan puertos libres.'}</Vacio>
      ) : (
        <ul className="divide-y overflow-hidden rounded-xl border bg-card shadow-xs">
          {grupos[filtro].map((i) => {
            const suyas = de(i)
            const funcion = funciones.get(i.id)
            const desplegado = abierto === i.id
            const vlan = deVlan.get(i.id)?.vlan ?? null
            const asignable = !!puertos.data?.puede_vlan && !!deVlan.get(i.id)?.admite_vlan
            const extras = (
              <>
                {/* Patch panel u ODF con una de sus dos caras todavía libre. */}
                {d.puede_conectar && i.habilitada && i.tiene_caras && suyas.length === 1 && (
                  <Button variant="outline" size="sm" onClick={() => conectar(i.id)}>
                    <Plus /> Conectar la cara {suyas[0].propio.cara === 'frontal' ? 'posterior' : 'frontal'}
                  </Button>
                )}
                {asignable && (
                  <Button variant="outline" size="sm" onClick={() => setPuertoVlan({ dispositivo: d, id: i.id, nombre: i.nombre, vlan })}>
                    <Tags /> {vlan ? 'Cambiar VLAN' : 'Asignar VLAN'}
                  </Button>
                )}
                {d.puede_editar && (
                  <Button variant="outline" size="sm" onClick={() => setAjuste(i)}>
                    <SlidersHorizontal /> Ajustar puerto
                  </Button>
                )}
              </>
            )
            return (
              <li key={i.id}>
                <div className={`relative flex min-h-11 items-center gap-3 px-3 py-1.5 text-sm transition-colors hover:bg-primary/5 ${desplegado ? 'bg-primary/5' : ''}`}>
                  {/* Toda la fila despliega el puerto; «Conectar» queda por encima. */}
                  <button
                    type="button"
                    aria-expanded={desplegado}
                    aria-label={`Puerto ${i.nombre}`}
                    onClick={() => setAbierto(desplegado ? null : i.id)}
                    className="absolute inset-0 cursor-pointer outline-none focus-visible:ring-3 focus-visible:ring-ring/50 focus-visible:ring-inset"
                  />
                  <span
                    className={`size-2 shrink-0 rounded-full ${suyas.length ? 'bg-emerald-500' : !i.habilitada ? 'bg-red-500' : 'border border-muted-foreground/60'}`}
                    aria-hidden
                  />
                  <span className="w-2/5 min-w-0 shrink-0 sm:w-56">
                    <span className="flex items-center gap-1.5">
                      <span className="truncate font-medium">{i.nombre}</span>
                      {funcion && <span className={`shrink-0 rounded px-1 text-[10px] ${ESTILO_FUNCION[funcion].insignia}`}>{rotulos.get(i.id)}</span>}
                    </span>
                    <span className="block truncate text-xs text-muted-foreground">{[MEDIOS[i.medio], i.transceptor].filter(Boolean).join(' · ')}</span>
                  </span>
                  <span className="min-w-0 flex-1">
                    {suyas.map((c) => (
                      <span key={c.id} className="flex items-center gap-1.5">
                        <ArrowRight className="size-3.5 shrink-0 text-muted-foreground" aria-label="conectado a" />
                        <span className="truncate">
                          {c.propio.cara !== 'unica' && <span className="text-muted-foreground">{c.propio.cara}: </span>}
                          <span className="font-medium">{c.otro.dispositivo.nombre}</span>
                          <span className="text-muted-foreground"> · {textoPuerto(c.otro)}</span>
                        </span>
                        {c.incompleta && <Badge variant="outline">Datos pendientes</Badge>}
                      </span>
                    ))}
                    {suyas.length === 0 && (
                      <span className={i.habilitada ? 'text-muted-foreground' : 'text-destructive'}>
                        {!i.habilitada ? 'Inhabilitado' : i.medio === 'inalambrico' ? 'Se conecta en la pestaña Red' : 'Libre'}
                      </span>
                    )}
                  </span>
                  {vlan && <EtiquetaVlan vlan={vlan} corta />}
                  {d.puede_conectar && libre(i) && (
                    <Button
                      variant="ghost"
                      size="sm"
                      className="relative z-10 text-muted-foreground hover:text-primary"
                      aria-label={`Conectar ${i.nombre}`}
                      onClick={() => conectar(i.id)}
                    >
                      Conectar
                    </Button>
                  )}
                  <ChevronDown className={`size-4 shrink-0 text-muted-foreground transition-transform ${desplegado ? 'rotate-180' : ''}`} aria-hidden />
                </div>
                {desplegado && (
                  <div className="grid gap-3 border-t bg-background/50 p-3 pl-8 text-sm">
                    {i.direccion_mac && (
                      <p className="text-xs text-muted-foreground">
                        MAC <span className="font-mono text-foreground">{i.direccion_mac}</span>
                      </p>
                    )}
                    {suyas.map((c, n) => (
                      <div key={c.id} className="grid gap-1">
                        <p>
                          {c.propio.cara !== 'unica' && <span className="text-muted-foreground">Cara {c.propio.cara}: </span>}
                          <EnlaceFicha id={c.otro.dispositivo.id} className="font-medium text-primary hover:underline">
                            {c.otro.dispositivo.nombre}
                          </EnlaceFicha>{' '}
                          <span className="text-muted-foreground">en {c.otro.dispositivo.ubicacion}</span>
                        </p>
                        <p className="text-xs text-muted-foreground">
                          Cable: {textoCable(c)} · desde el {fecha(c.inicio_en)}
                        </p>
                        <div className="mt-1 flex flex-wrap gap-1.5">
                          <Button variant="outline" size="sm" onClick={() => setRecorrido(c.id)}>
                            <Route /> Ver recorrido
                          </Button>
                          {c.puede_gestionar && (
                            <>
                              <Button variant="outline" size="sm" onClick={() => setDatos(c)}>
                                <Tag /> Datos del cable
                              </Button>
                              <Button variant="outline" size="sm" onClick={() => setPropuesta({ origen, reemplaza: c })}>
                                <RefreshCw /> Reemplazar
                              </Button>
                              <Button variant="outline" size="sm" className="text-destructive hover:text-destructive" onClick={() => setDesconectar(c)}>
                                <Unplug /> Desconectar
                              </Button>
                            </>
                          )}
                          {n === suyas.length - 1 && extras}
                        </div>
                      </div>
                    ))}
                    {suyas.length === 0 && (
                      <p className="text-xs text-muted-foreground">
                        {!i.habilitada
                          ? 'Un puerto inhabilitado no admite conexiones.'
                          : i.medio === 'inalambrico'
                            ? 'Este puerto usa Wi-Fi: no lleva cable.'
                            : 'No tiene ningún cable conectado.'}
                      </p>
                    )}
                    {suyas.length === 0 && (d.puede_editar || asignable) && <div className="flex flex-wrap gap-1.5">{extras}</div>}
                  </div>
                )}
              </li>
            )
          })}
        </ul>
      )}

      <DialogoConectar propuesta={propuesta} alCerrar={() => setPropuesta(null)} alConectar={(c) => c.incompleta && setDatos(c)} />
      <DialogoDatosCable conexion={datos} alCerrar={() => setDatos(null)} />
      <DialogoRecorrido conexionId={recorrido} alCerrar={() => setRecorrido(null)} />
      <DialogoDesconectar conexion={desconectar} alCerrar={() => setDesconectar(null)} />
      <DialogoVlanPuerto puerto={puertoVlan} alCerrar={() => setPuertoVlan(null)} />
      <DialogoPuerto dispositivoId={d.id} puerto={ajuste} alCerrar={() => setAjuste(null)} />
    </div>
  )
}

const Vacio = ({ children }: { children: ReactNode }) => (
  <p className="rounded-xl border border-dashed p-6 text-center text-sm text-muted-foreground">{children}</p>
)

function Anteriores({ dispositivoId }: { dispositivoId: number }) {
  const { data, isPending, isError } = useConexiones(dispositivoId, true)
  if (isPending) return <p className="text-sm text-muted-foreground">Cargando…</p>
  if (isError) return <p className="text-sm text-destructive">No se pudieron cargar las conexiones.</p>
  const terminadas = data.filter((c) => c.fin_en)
  if (terminadas.length === 0) return <Vacio>No hay conexiones anteriores.</Vacio>
  return (
    <ul className="divide-y rounded-xl border bg-card shadow-xs">
      {terminadas.map((c) => (
        <li key={c.id} className="px-3 py-2 text-sm">
          <p className="flex flex-wrap items-center gap-x-1.5">
            {textoPuerto(c.propio)}
            <ArrowRight className="size-3.5 text-muted-foreground" aria-label="conectado a" />
            <EnlaceFicha id={c.otro.dispositivo.id} className="font-medium hover:underline">
              {c.otro.dispositivo.nombre}
            </EnlaceFicha>
            <span className="text-muted-foreground">· {textoPuerto(c.otro)}</span>
          </p>
          <p className="text-xs text-muted-foreground">
            {fecha(c.inicio_en)} – {fecha(c.fin_en!)} · {textoCable(c)}
            {c.motivo_fin && ` · ${c.motivo_fin}`}
          </p>
        </li>
      ))}
    </ul>
  )
}
