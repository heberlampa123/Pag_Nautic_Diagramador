import { useEffect, useRef, useState, type DragEvent, type ReactNode } from 'react'
import { useMutation, useQueryClient } from '@tanstack/react-query'
import { GripVertical, PackageMinus, Search, X } from 'lucide-react'
import { toast } from 'sonner'
import { EnlaceFicha } from '@/funcionalidades/dispositivos/componentes/EnlaceFicha'
import { Button } from '@/componentes/ui/button'
import { Input } from '@/componentes/ui/input'
import { iconoDeTipo, ICONOS } from '@/funcionalidades/catalogo/iconos'
import { puertosDisponibles } from '@/funcionalidades/conexiones/api'
import { devolverAlmacen, montarDispositivo, obtenerDispositivo, ubicarDispositivo } from '@/funcionalidades/dispositivos/api'
import { useDispositivo, useDispositivos } from '@/funcionalidades/dispositivos/hooks'
import type { Dispositivo, EquipoMontado, FichaDispositivo } from '@/funcionalidades/dispositivos/tipos'
import { NoReversible, registrarDeshacer } from '../deshacer'
import { obtenerIp } from '../api'
import { refrescarTodo } from '../hooks'
import { mensajeError } from '@/funcionalidades/seguridad/errores'
import { type ColorPor } from '@/funcionalidades/vlans/colores'
import type { CableAColorear } from '@/funcionalidades/vlans/componentes/DialogoColorCable'
import { DialogoVlanPuerto, type PuertoConVlan } from '@/funcionalidades/vlans/componentes/DialogoVlanPuerto'
import { BotonOtroPiso } from './Cableado'
import { CablesRack, type PuertoVisto } from './CablesRack'
import type { ConexionAQuitar } from './DialogoQuitarConexion'
import { DialogoQuitarEquipo, type EquipoAQuitar } from './DialogoQuitarEquipo'
import { familiaDe, FRENTE, Puertos, Rejilla, Tornillos, type CableadoRack } from './FrenteEquipo'
import { PanelEquipo } from './PanelEquipo'

/** Lo que se arrastra dentro de la vista: un equipo del ambiente, del almacén o ya montado. */
interface Llevado {
  id: number
  nombre: string
  unidades: number
  origen: 'ambiente' | 'almacen' | 'rack'
}

/** Montar en una U (`posicion`) o desmontar (null). */
interface CambioRack {
  equipo: Llevado
  posicion: number | null
}

const TIPO = 'application/x-nautic-rack'
/** Un solo aviso a la vez, con «Deshacer», que es lo mismo que Ctrl+Z. */
const AVISO = 'cambio-rack'

interface Props {
  rackId: number
  puedeArmar: boolean
  cableado: CableadoRack
  /** Sin permiso para quitar cables, no se pasa. */
  alQuitar?: (conexion: ConexionAQuitar) => void
  alColorear?: (cable: CableAColorear) => void
  /** Los puertos con cable se pintan según su VLAN. */
  colorPor: ColorPor
  alCerrar: () => void
}

/**
 * Vista del rack, sobre el diagrama y sin bloquear el panel de cables: su frente, de la U más alta a la U1, con lo
 * montado y sus puertos. Se arma arrastrando equipos del ambiente o del almacén a una U libre; un montado se arrastra
 * a otra U o a la lista para desmontarlo. Con un cable en la mano, clic en un puerto y luego en el otro extremo.
 */
export function PanelRack({ rackId, puedeArmar, cableado, alQuitar, alColorear, colorPor, alCerrar }: Props) {
  const cliente = useQueryClient()
  const { data: rack, isPending } = useDispositivo(rackId)
  const [buscar, setBuscar] = useState('')
  const [sobre, setSobre] = useState<number | null>(null)
  const [llevado, setLlevado] = useState<Llevado | null>(null)
  /** Puerto fijado con un clic y puerto bajo el cursor: se dibujan sus cables (el fijado manda). */
  const [fijado, setFijado] = useState<PuertoVisto | null>(null)
  const [apuntado, setApuntado] = useState<PuertoVisto | null>(null)
  const [puertoVlan, setPuertoVlan] = useState<PuertoConVlan | null>(null)
  const frente = useRef<HTMLDivElement>(null)
  /** Equipo montado cuya configuración se ve a la derecha, en lugar de la lista para montar. */
  const [abierto, setAbierto] = useState<number | null>(null)
  const [equipoAQuitar, setEquipoAQuitar] = useState<EquipoAQuitar | null>(null)
  const ambienteId = rack?.ubicacion?.ambiente_id ?? null
  const base = { buscar, tipo_id: null, estado: null, pendientes: false, page: 1, por_pagina: 100 }
  const delAmbiente = useDispositivos({ ...base, ambiente_id: ambienteId, montaje: 'sin_rack' }, puedeArmar && !!ambienteId)
  const delAlmacen = useDispositivos({ ...base, por_ubicar: true }, puedeArmar)
  const montable = (d: Dispositivo) => !d.tipo.es_rack && d.estado !== 'dado_de_baja'

  const montajeEn = (posicion: number | null, unidades: number) =>
    posicion === null ? { rack_id: null, posicion_rack_u: null, unidades_rack: null } : { rack_id: rackId, posicion_rack_u: posicion, unidades_rack: unidades }

  /** Para Ctrl+Z y el botón del aviso; sirve también con el rack ya cerrado. */
  function registrarCambio(d: FichaDispositivo, equipo: Llevado, antes: number | null, posicion: number | null) {
    const enRack = rack?.nombre
    const ambiente = ambienteId!
    const mover = (u: number | null, motivo: string) => montarDispositivo(d.id, { ...montajeEn(u, equipo.unidades), motivo })
    const luego = async (cambio: Promise<unknown>) => {
      toast.dismiss(AVISO)
      await cambio
      await refrescarTodo(cliente)
    }
    let version = d.version
    /** Volver al almacén quita cables, IP y custodio: solo si no se le hizo nada desde que se montó. */
    const devolver = async () => {
      const [actual, { puertos }, red] = await Promise.all([obtenerDispositivo(d.id), puertosDisponibles(d.id, null, null), obtenerIp(d.id)])
      if (actual.custodio !== null) throw new NoReversible('tiene custodio, o usted no puede verlo. Use «Quitar».')
      // Un pasivo (patch panel, ODF) no tiene red: llega null.
      const conRed = !!red && (red.por_wifi || red.configuracion.modo === 'estatica' || red.ipv6.modo !== 'ninguna')
      if (actual.version !== version || conRed || puertos.some((p) => p.conexiones.length)) throw new NoReversible('ya se conectó o se configuró. Use «Quitar».')
      await devolverAlmacen(d.id, `Se deshizo su montaje en ${enRack} (Ctrl+Z)`)
    }
    const volverAUbicar = async () => {
      version = (await ubicarDispositivo(d.id, { ambiente_id: ambiente, ...montajeEn(posicion, equipo.unidades) })).version
    }
    const delAlmacen = equipo.origen === 'almacen'
    return registrarDeshacer({
      descripcion: posicion === null ? `desmontar ${d.nombre}` : `montar ${d.nombre} en U${posicion}`,
      deshacer: () => luego(delAlmacen ? devolver() : mover(antes, `Se deshizo el cambio anterior en ${enRack} (Ctrl+Z)`)),
      rehacer: () => luego(delAlmacen ? volverAUbicar() : mover(posicion, `Se rehízo el cambio en ${enRack} (Ctrl+Y)`)),
    })
  }

  const cambio = useMutation({
    mutationFn: ({ equipo, posicion }: CambioRack) => {
      if (equipo.origen === 'almacen') return ubicarDispositivo(equipo.id, { ambiente_id: ambienteId!, ...montajeEn(posicion, equipo.unidades) })
      const motivo =
        posicion === null ? `Desmontado de ${rack?.nombre} desde la vista del rack` : `Montado en ${rack?.nombre}, U${posicion}, desde la vista del rack`
      return montarDispositivo(equipo.id, { ...montajeEn(posicion, equipo.unidades), motivo })
    },
    onMutate: ({ equipo }) => ({ antes: rack?.ocupacion?.equipos.find((e) => e.id === equipo.id)?.posicion ?? null }),
    onSuccess: async (d, { equipo, posicion }, { antes }) => {
      const deshacer = registrarCambio(d, equipo, antes, posicion)
      // Volver al almacén borra el custodio: si lo tiene (o no se sabe), se usa «Quitar», que lo advierte.
      const reversible = equipo.origen !== 'almacen' || d.custodio === null
      toast.success(posicion === null ? `${d.nombre} quedó sin montar.` : `${d.nombre} montado en ${d.montaje?.texto ?? `U${posicion}`}.`, {
        id: AVISO,
        duration: reversible ? 8000 : 4000,
        action: reversible ? { label: 'Deshacer', onClick: deshacer } : undefined,
      })
      // Solo se espera el rack; el diagrama, el plano y las listas se recargan en segundo plano.
      await cliente.invalidateQueries({ queryKey: ['dispositivos', 'ficha', rackId] })
      for (const raiz of ['dispositivos', 'topologia', 'infraestructura']) void cliente.invalidateQueries({ queryKey: [raiz] })
    },
    onError: (e) => toast.error(mensajeError(e)),
  })
  // Al cablear, quitar un equipo o cambiar de rack ya no se ofrece deshacer: desharía sobre algo distinto.
  const ocupado = !!cableado.cable || !!equipoAQuitar
  useEffect(() => {
    if (ocupado) toast.dismiss(AVISO)
  }, [ocupado])
  useEffect(() => () => void toast.dismiss(AVISO), [rackId])

  const marco = (contenido: ReactNode) => (
    <div
      className="absolute top-3 right-3 bottom-3 z-[5] flex w-[min(64rem,calc(100%-5rem))] flex-col gap-3 overflow-hidden rounded-lg border bg-background p-3 shadow-xl"
      role="dialog"
      aria-label="Vista del rack"
      data-atajos
    >
      {contenido}
    </div>
  )
  if (isPending || !rack) return marco(<p className="p-4 text-sm text-muted-foreground">Cargando…</p>)
  const capacidad = rack.capacidad_rack_u ?? 0
  const montados = rack.ocupacion?.equipos ?? []
  // Mientras se guarda, el equipo ya se ve en su nueva U (o fuera del rack, si se desmonta).
  const enCurso = cambio.isPending ? cambio.variables : undefined
  const ocupadas = new Map<number, number>()
  for (const e of montados) {
    if (e.id === enCurso?.equipo.id) continue
    for (let u = e.posicion; u < e.posicion + e.unidades; u++) ocupadas.set(u, e.id)
  }
  const nuevo = enCurso?.posicion != null ? { equipo: enCurso.equipo, desde: enCurso.posicion } : null
  if (nuevo) for (let u = nuevo.desde; u < nuevo.desde + nuevo.equipo.unidades; u++) ocupadas.set(u, nuevo.equipo.id)
  const libres = rack.ocupacion?.u_libres ?? capacidad

  // El equipo llevado ocuparía de la U elegida hacia arriba: ¿cabe sin chocar con otro?
  const cabe = (equipo: Llevado, desde: number) =>
    desde + equipo.unidades - 1 <= capacidad &&
    Array.from({ length: equipo.unidades }, (_, i) => ocupadas.get(desde + i)).every((id) => id === undefined || id === equipo.id)

  const tomar = (e: DragEvent, equipo: Llevado) => {
    e.dataTransfer.setData(TIPO, JSON.stringify(equipo))
    e.dataTransfer.effectAllowed = 'move'
    setLlevado(equipo)
  }
  const soltar = () => {
    setLlevado(null)
    setSobre(null)
  }
  const leer = (e: DragEvent): Llevado | null => {
    const texto = e.dataTransfer.getData(TIPO)
    return texto ? (JSON.parse(texto) as Llevado) : null
  }
  const soltarEnU = (e: DragEvent, u: number) => {
    e.preventDefault()
    const equipo = leer(e)
    soltar()
    if (!equipo || cambio.isPending) return
    if (!cabe(equipo, u)) {
      toast.error(`No cabe desde la U${u}: ${equipo.nombre} ocupa ${equipo.unidades} U.`)
      return
    }
    cambio.mutate({ equipo, posicion: u })
  }
  const soltarEnLista = (e: DragEvent) => {
    e.preventDefault()
    const equipo = leer(e)
    soltar()
    if (equipo?.origen === 'rack') cambio.mutate({ equipo, posicion: null })
  }

  const visto = cableado.cable || llevado ? null : (fijado ?? apuntado)
  const posiciones = Array.from({ length: capacidad }, (_, i) => capacidad - i)
  const vista = llevado && sobre !== null ? { desde: sobre, hasta: Math.min(sobre + llevado.unidades - 1, capacidad), ok: cabe(llevado, sobre) } : null

  const candidato = (d: Dispositivo, origen: 'ambiente' | 'almacen') => {
    const Icono = iconoDeTipo(d.tipo.icono)
    const unidades = d.modelo.unidades_rack ?? 1
    return (
      <div
        key={`${origen}${d.id}`}
        draggable
        onDragStart={(e) => tomar(e, { id: d.id, nombre: origen === 'almacen' ? `${d.tipo.nombre} ${d.modelo.nombre}` : d.nombre, unidades, origen })}
        onDragEnd={soltar}
        className="group flex cursor-grab items-center gap-2 border-b border-dashed py-1.5 text-xs last:border-0 active:cursor-grabbing"
        title="Arrástrelo a una U libre del rack"
      >
        <Icono className="size-4 shrink-0 text-muted-foreground group-hover:text-foreground" />
        <span className="min-w-0 flex-1">
          <span className="block truncate font-medium">{origen === 'almacen' ? `${d.tipo.nombre} · ${d.modelo.nombre}` : d.nombre}</span>
          <span className="block truncate font-mono text-[10px] text-muted-foreground">
            {origen === 'almacen' && <span className="text-amber-600">Almacén · </span>}
            {d.codigo_interno}
          </span>
        </span>
        <span className="font-mono text-[10px] text-muted-foreground" title={d.modelo.unidades_rack ? 'Altura del modelo' : 'El modelo no indica su altura: se monta como 1U'}>
          {unidades}U{d.modelo.unidades_rack ? '' : '?'}
        </span>
        <GripVertical className="size-3.5 shrink-0 text-muted-foreground/40" aria-hidden />
      </div>
    )
  }
  const enLista = (d: Dispositivo) => montable(d) && d.id !== enCurso?.equipo.id
  const detalle = montados.find((e) => e.id === abierto)
  const enAmbiente = (delAmbiente.data?.data ?? []).filter(enLista)
  const enAlmacen = (delAlmacen.data?.data ?? []).filter(enLista)

  return marco(
    <>
      <div className="flex items-start justify-between gap-2">
        <div className="min-w-0">
          <p className="truncate font-medium">{rack.nombre}</p>
          <p className="text-xs text-muted-foreground">
            {rack.modelo.nombre} · {capacidad} U · {libres} U libres · {rack.ubicacion?.nombre.split(' / ').slice(-1)[0]}
          </p>
        </div>
        <div className="flex shrink-0 items-center gap-1">
          {rack.puede_quitar && (
            <Button
              variant="outline"
              size="sm"
              className="text-destructive"
              disabled={montados.length > 0}
              title={montados.length ? 'Desmonte o quite primero sus equipos' : 'Devolver el rack al almacén'}
              onClick={() => setEquipoAQuitar({ id: rack.id, nombre: rack.nombre })}
            >
              <PackageMinus /> Quitar rack
            </Button>
          )}
          <Button variant="ghost" size="icon-sm" aria-label="Cerrar la vista del rack" onClick={alCerrar}>
            <X />
          </Button>
        </div>
      </div>
      <DialogoQuitarEquipo
        equipo={equipoAQuitar}
        alCerrar={() => setEquipoAQuitar(null)}
        alQuitado={() => equipoAQuitar?.id === rack.id && alCerrar()}
      />
      <DialogoVlanPuerto puerto={puertoVlan} alCerrar={() => setPuertoVlan(null)} />
      <Indicaciones cableado={cableado} puedeArmar={puedeArmar} colorPor={colorPor} />
      <div className={`grid min-h-0 flex-1 gap-3 ${detalle ? 'md:grid-cols-[minmax(0,1fr)_340px]' : 'md:grid-cols-[minmax(0,1fr)_15rem]'}`}>
        {/* Frente del rack: de la U más alta a la U1; los equipos con sus puertos, las U libres reciben lo que se suelta. */}
        <div className="min-h-0 overflow-auto rounded-lg border-x-[6px] border-y-2 border-zinc-500 bg-zinc-300">
          <div
            ref={frente}
            className="relative p-1.5 select-none"
            onClick={(e) => {
              if (!(e.target as Element).closest('button')) setFijado(null)
            }}
          >
            {posiciones.map((u) => {
              const id = ocupadas.get(u)
              if (nuevo && id === nuevo.equipo.id && id !== llevado?.id) {
                if (u !== nuevo.desde + nuevo.equipo.unidades - 1) return null
                return (
                  <div
                    key={`n${id}`}
                    className="mb-px flex items-center gap-2 rounded-[3px] border border-slate-950 bg-slate-800 px-5 text-xs text-white"
                    style={{ minHeight: `${nuevo.equipo.unidades * ALTO_U + (nuevo.equipo.unidades - 1)}px` }}
                  >
                    <span className="rounded-sm bg-black/50 px-1 font-mono text-[10px]">U{nuevo.desde}</span>
                    <span className="truncate font-semibold">{nuevo.equipo.nombre}</span>
                    <span className="text-slate-300">montando…</span>
                  </div>
                )
              }
              const m = id !== undefined && id !== llevado?.id ? montados.find((e) => e.id === id) : undefined
              if (m) {
                // Se dibuja una sola vez, en su U más alta.
                if (u !== m.posicion + m.unidades - 1) return null
                return <Placa key={`m${m.id}`} m={m} abierto={abierto === m.id} alAbrir={() => setAbierto(abierto === m.id ? null : m.id)} puedeArmar={puedeArmar} cableado={cableado} colorPor={colorPor} visto={visto} alVer={(v) => setFijado(fijado?.puerto.id === v.puerto.id ? null : v)} alApuntar={setApuntado} quitar={() => setEquipoAQuitar({ id: m.id, nombre: m.nombre })} llevar={tomar} soltar={soltar} desmontar={() => cambio.mutate({ equipo: { id: m.id, nombre: m.nombre, unidades: m.unidades, origen: 'rack' }, posicion: null })} />
              }
              const enVista = vista && u >= vista.desde && u <= vista.hasta
              return (
                <div
                  key={`l${u}`}
                  className={`mb-px flex h-8 items-center gap-2 rounded-[2px] border border-dashed px-2 font-mono text-xs ${
                    enVista ? (vista.ok ? 'border-emerald-600 bg-emerald-100 text-emerald-800' : 'border-red-500 bg-red-100 text-red-800') : 'border-zinc-400 text-zinc-600'
                  }`}
                  onDragOver={(e) => {
                    if (!puedeArmar || !e.dataTransfer.types.includes(TIPO)) return
                    e.preventDefault()
                    setSobre(u)
                  }}
                  onDrop={(e) => soltarEnU(e, u)}
                >
                  <span className="w-8 text-right">U{u}</span>
                  <span className="text-zinc-500">{enVista ? (vista.ok ? 'soltar aquí' : 'no cabe') : 'libre'}</span>
                </div>
              )
            })}
            {visto && (
              <CablesRack
                caja={frente}
                visto={visto}
                fijo={visto === fijado}
                colorPor={colorPor}
                // Se suelta el puerto: al guardar, sus datos cambian.
                alCambiarVlan={(p) => {
                  setFijado(null)
                  setPuertoVlan(p)
                }}
                alColorear={
                  alColorear &&
                  ((c) => {
                    setFijado(null)
                    alColorear(c)
                  })
                }
                alQuitar={
                  alQuitar &&
                  ((c) => {
                    setFijado(null)
                    setApuntado(null)
                    alQuitar(c)
                  })
                }
              />
            )}
          </div>
        </div>

        {detalle ? (
          <div className="min-h-0 overflow-auto rounded-lg border">
            <PanelEquipo
              enRack
              equipo={{
                id: detalle.id,
                nombre: detalle.nombre,
                tipo: ICONOS[detalle.icono]?.nombre ?? 'Equipo',
                icono: detalle.icono,
                estado: detalle.estado,
                detalle: detalle.codigo_interno,
              }}
              alCerrar={() => setAbierto(null)}
            />
          </div>
        ) : puedeArmar ? (
          <div
            className="flex min-h-0 flex-col gap-2 overflow-hidden rounded-lg border p-2 select-none"
            onDragOver={(e) => {
              if (llevado?.origen === 'rack') e.preventDefault()
            }}
            onDrop={soltarEnLista}
          >
            <div className="relative">
              <Search className="absolute top-2 left-2 size-4 text-muted-foreground" aria-hidden />
              <Input className="h-8 pl-7" placeholder="Buscar equipo" value={buscar} onChange={(e) => setBuscar(e.target.value)} aria-label="Buscar equipo para montar" />
            </div>
            {llevado?.origen === 'rack' && (
              <p className="rounded-md border border-dashed border-primary p-2 text-center text-xs text-primary">Suelte aquí para desmontarlo</p>
            )}
            <div className="min-h-0 flex-1 overflow-auto">
              <p className="mb-1 font-mono text-[10px] tracking-[.14em] text-muted-foreground uppercase">En este ambiente · {enAmbiente.length}</p>
              {enAmbiente.map((d) => candidato(d, 'ambiente'))}
              {!enAmbiente.length && <p className="pb-2 text-xs text-muted-foreground">Ningún equipo suelto en este ambiente.</p>}
              <p className="mt-3 mb-1 font-mono text-[10px] tracking-[.14em] text-muted-foreground uppercase">En almacén · {enAlmacen.length}</p>
              {enAlmacen.map((d) => candidato(d, 'almacen'))}
              {!enAlmacen.length && <p className="text-xs text-muted-foreground">No hay equipos en almacén.</p>}
            </div>
            <Button variant="outline" size="sm" nativeButton={false} render={<EnlaceFicha id={rack.id} />}>
              Ficha del rack
            </Button>
          </div>
        ) : (
          <p className="text-sm text-muted-foreground">Su rol no permite armar el rack.</p>
        )}
      </div>
    </>,
  )
}

/** Qué hacer ahora, paso a paso, y qué significa cada color. */
function Indicaciones({ cableado, puedeArmar, colorPor }: { cableado: CableadoRack; puedeArmar: boolean; colorPor: ColorPor }) {
  const { cable, primero } = cableado
  const color = (c: string) => <span className={`inline-block size-3 rounded-[2px] ${c}`} />
  const puerto = (borde: string, dentro?: ReactNode) => (
    <span className={`inline-flex size-3.5 items-center justify-center rounded-[2px] border bg-slate-950 ${borde}`}>{dentro}</span>
  )
  const luz = (c: string, borde = 'border-black') => puerto(borde, <span className={`size-1.5 rounded-full ${c}`} />)
  return (
    <div className={`rounded-md border px-3 py-2 text-xs ${cable ? 'border-sky-400 bg-sky-50 dark:border-sky-700 dark:bg-sky-950/50' : 'bg-muted/40'}`}>
      {cable ? (
        <div className="flex flex-wrap items-center justify-between gap-2 font-medium">
          <p>
            <span className="mr-1.5 rounded bg-sky-600 px-1.5 py-0.5 text-[10px] text-white">Paso {primero ? 2 : 1} de 2</span>
          {primero
            ? 'Haga clic en el puerto de destino: otro equipo del rack o del diagrama. Esc cancela.'
            : `Cable ${cable.nombre} en la mano: haga clic en el puerto de origen (los celestes aceptan este cable).`}
          </p>
          {primero && cableado.alOtroPiso && <BotonOtroPiso onClick={cableado.alOtroPiso} />}
        </div>
      ) : (
        <p>
          <b>Para conectar:</b> tome un cable en la pestaña <b>Cables</b> del panel izquierdo y haga clic en un puerto.{' '}
          <b>Para ver un cable:</b> pase el cursor por un puerto con cable; con un clic queda fijo y puede desconectarlo, darle color o cambiar la VLAN del puerto. <b>Para configurar:</b> haga clic en el equipo.
          {puedeArmar && (
            <>
              {' '}
              <b>Para montar:</b> arrastre un equipo de la lista de la derecha a una U libre.
            </>
          )}
        </p>
      )}
      <p className="mt-1.5 flex flex-wrap gap-x-3 gap-y-1 text-muted-foreground *:inline-flex *:items-center *:gap-1">
        <span>{luz('bg-emerald-400')} Con cable{colorPor === 'vlan' && ' (sin VLAN; con VLAN, del color de ella)'}</span>
        <span>{luz('bg-slate-600')} Libre</span>
        <span>
          {puerto('border-black', <span className="h-2 w-2 rounded-[2px] bg-blue-500" />)} Con cable en un panel
        </span>
        <span>{luz('bg-red-500', 'border-red-500')} Inhabilitado</span>
        <span>{puerto('border-2 border-orange-500')} Fibra</span>
        {cable && <span>{color('bg-sky-500')} Acepta el cable</span>}
      </p>
    </div>
  )
}

function Placa({
  m,
  abierto,
  alAbrir,
  puedeArmar,
  cableado,
  colorPor,
  visto,
  alVer,
  alApuntar,
  quitar,
  llevar,
  soltar,
  desmontar,
}: {
  m: EquipoMontado
  abierto: boolean
  alAbrir: () => void
  puedeArmar: boolean
  cableado: CableadoRack
  colorPor: ColorPor
  visto: PuertoVisto | null
  alVer: (v: PuertoVisto) => void
  alApuntar: (v: PuertoVisto | null) => void
  quitar: () => void
  llevar: (e: DragEvent, equipo: Llevado) => void
  soltar: () => void
  desmontar: () => void
}) {
  const Icono = iconoDeTipo(m.icono)
  const familia = familiaDe(m.icono)
  // Se ven al señalar el equipo, al abrirlo o con el teclado; en pantallas táctiles, siempre.
  const acciones = abierto ? '' : 'opacity-0 transition-opacity group-hover:opacity-100 group-focus-within:opacity-100 [@media(hover:none)]:opacity-100'
  const texto = m.unidades === 1 ? `U${m.posicion}` : `U${m.posicion}–U${m.posicion + m.unidades - 1}`
  return (
    <div
      draggable={puedeArmar && !cableado.cable}
      onDragStart={(e) => llevar(e, { id: m.id, nombre: m.nombre, unidades: m.unidades, origen: 'rack' })}
      onDragEnd={soltar}
      // Todo el equipo abre sus detalles, salvo sus botones y puertos; con un cable en la mano, nada: se está cableando.
      onClick={(e) => !cableado.cable && !(e.target as Element).closest('button') && alAbrir()}
      title={cableado.cable ? undefined : `Clic: ver sus detalles${puedeArmar ? ' · Arrastre: cambiar de U' : ''}`}
      className={`group relative mb-px rounded-[3px] border px-5 py-1.5 transition-shadow ${FRENTE[familia]} ${
        abierto ? 'ring-2 ring-blue-500' : cableado.cable ? '' : 'hover:ring-2 hover:ring-blue-400/70'
      } ${cableado.cable ? '' : 'cursor-pointer'}`}
      style={{ minHeight: `${m.unidades * ALTO_U + (m.unidades - 1)}px` }}
    >
      <Tornillos />
      <div className="flex items-center gap-2 text-xs">
        <span className="shrink-0 rounded-sm bg-black/50 px-1 font-mono text-[10px] whitespace-nowrap text-zinc-100">{texto}</span>
        <span className={`size-2 shrink-0 rounded-full ${m.estado === 'averiado' ? 'bg-red-500' : m.estado === 'en_mantenimiento' ? 'bg-amber-500' : 'bg-emerald-500'}`} title="Estado" />
        <button
          type="button"
          aria-pressed={abierto}
          disabled={!!cableado.cable}
          onClick={alAbrir}
          className={`flex min-w-0 items-center gap-1.5 rounded-sm px-1 py-0.5 font-semibold ${cableado.cable ? '' : 'cursor-pointer'}`}
        >
          <Icono className="size-4 shrink-0" aria-hidden />
          <span className="truncate">{m.nombre}</span>
        </button>
        <span className="truncate font-mono text-[10px] text-slate-400">{m.codigo_interno}</span>
        {puedeArmar && (
          <button
            type="button"
            className={`ml-auto flex shrink-0 items-center gap-0.5 rounded-sm px-1 text-[10px] text-slate-200 hover:bg-white/15 ${acciones}`}
            title="Desmontar: queda suelto en el ambiente"
            onClick={desmontar}
          >
            <X className="size-3" /> Desmontar
          </button>
        )}
        {puedeArmar && (
          <button
            type="button"
            className={`flex shrink-0 items-center gap-0.5 rounded-sm px-1 text-[10px] text-red-300 hover:bg-red-500/25 ${acciones}`}
            title="Quitar: vuelve al almacén"
            onClick={quitar}
          >
            <PackageMinus className="size-3" /> Quitar
          </button>
        )}
      </div>
      <div className="flex items-end gap-3">
        <Puertos equipo={m} cableado={cableado} colorPor={colorPor} visto={visto} alVer={alVer} alApuntar={alApuntar} />
        {familia === 'otro' && <Rejilla />}
      </div>
    </div>
  )
}

/** Alto en píxeles de una U (h-8). */
const ALTO_U = 32
