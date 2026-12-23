import { useEffect, useMemo, useState } from 'react'
import { ArrowUpDown, Check, ChevronDown, Plug, Search, Server, X } from 'lucide-react'
import { Link } from 'react-router-dom'
import { Button } from '@/componentes/ui/button'
import { Input } from '@/componentes/ui/input'
import { iconoDeTipo } from '@/funcionalidades/catalogo/iconos'
import { textoPuerto, type Conexion, type ExtremoConexion } from '@/funcionalidades/conexiones/tipos'
import { useDestinosCable } from '@/funcionalidades/mapa/hooks'
import type { DestinosPiso, GrupoDestino } from '@/funcionalidades/mapa/tipos'
import { siglaPiso } from '@/lib/siglas'
import { COLOR_MEDIO } from './ElementosDiagrama'
import { familiaDe, FRENTE, Puertos, type CableadoRack } from './FrenteEquipo'

/** Alto de un piso y ancho del ducto, en píxeles: el cable se dibuja con estas medidas. */
const PISO = 72
const DUCTO = 48
const VENTANAS = 8

const plural = (n: number, uno: string, varios: string) => `${n} ${n === 1 ? uno : varios}`

interface Props {
  edificioId: number
  pisoId: number
  origen: { equipo: string; puerto: string }
  cableado: CableadoRack & { guardando: boolean }
  hecha: Conexion | null
  alCerrar: () => void
}

/**
 * Conectar con otro piso: el edificio en corte con su ducto vertical. El cable en mano sube o baja al piso que se
 * señala; a la derecha, los equipos de ese piso que lo aceptan, con sus puertos para terminar la conexión.
 */
export function DuctoPisos({ edificioId, pisoId, origen, cableado, hecha, alCerrar }: Props) {
  // El cable se conserva al terminar, aunque se suelte con Esc.
  const [cable] = useState(cableado.cable)
  const { data, isPending, isError } = useDestinosCable(edificioId, cable?.id ?? null)
  const [elegido, setElegido] = useState<number | null>(null)
  const [apuntado, setApuntado] = useState<number | null>(null)
  const color = COLOR_MEDIO[cable?.medio ?? ''] ?? '#64748b'
  // Del piso más alto al más bajo, como se ve el edificio.
  const pisos = useMemo(() => [...(data ?? [])].reverse(), [data])
  const piso = pisos.find((p) => p.id === elegido) ?? null
  const hayDestino = pisos.some((p) => p.id !== pisoId && p.puertos_libres > 0)
  const paso = hecha ? 4 : piso ? 3 : 2

  useEffect(() => {
    if (!hecha) return
    const tecla = (e: KeyboardEvent) => e.key === 'Escape' && alCerrar()
    window.addEventListener('keydown', tecla)
    return () => window.removeEventListener('keydown', tecla)
  }, [hecha, alCerrar])

  return (
    <div
      className="absolute inset-3 z-[15] flex animate-in flex-col overflow-hidden rounded-xl border bg-background shadow-2xl duration-200 fade-in slide-in-from-bottom-4 motion-reduce:animate-none"
      role="dialog"
      aria-label="Conectar con otro piso"
    >
      <div className="flex flex-wrap items-center gap-x-4 gap-y-2 border-b px-4 py-3">
        <span className="flex size-9 items-center justify-center rounded-lg" style={{ background: `${color}22`, color }}>
          <ArrowUpDown className="size-5" aria-hidden />
        </span>
        <div className="min-w-0 flex-1">
          <p className="font-medium">Conectar con otro piso</p>
          <p className="truncate text-xs text-muted-foreground">
            <span className="font-medium" style={{ color }}>
              {cable?.nombre}
            </span>{' '}
            desde {origen.puerto} de {origen.equipo}
          </p>
        </div>
        <ol className="flex items-center gap-2 text-xs">
          {['Origen', 'Piso', 'Puerto'].map((texto, i) => {
            const hecho = paso > i + 1
            const actual = paso === i + 1
            return (
              <li key={texto} aria-current={actual ? 'step' : undefined} className={`flex items-center gap-1.5 ${actual ? 'font-medium' : 'text-muted-foreground'}`}>
                {i > 0 && <span className="h-px w-5 bg-border" aria-hidden />}
                <span
                  className={`flex size-5 items-center justify-center rounded-full text-[11px] ${
                    hecho ? 'bg-emerald-600 text-white' : actual ? 'bg-primary text-primary-foreground' : 'border'
                  }`}
                >
                  {hecho ? <Check className="size-3" aria-label="Listo" /> : i + 1}
                </span>
                {texto}
              </li>
            )
          })}
        </ol>
        <Button variant="ghost" size="icon-sm" aria-label="Cerrar" onClick={alCerrar}>
          <X />
        </Button>
      </div>

      {isPending ? (
        <p className="p-4 text-sm text-muted-foreground">Cargando los pisos…</p>
      ) : isError ? (
        <p className="p-4 text-sm text-destructive">No se pudieron cargar los pisos. Cierre e intente de nuevo.</p>
      ) : (
        <div className="grid min-h-0 flex-1 grid-cols-1 grid-rows-[minmax(0,2fr)_minmax(0,3fr)] md:grid-cols-[20rem_minmax(0,1fr)] md:grid-rows-1">
          <div className="min-h-0 overflow-auto border-b bg-canvas p-4 md:border-r md:border-b-0">
            <div className="mx-3 h-2 rounded-t-md bg-muted-foreground/40" aria-hidden />
            <div className="relative overflow-hidden rounded-md border-2 border-muted-foreground/40 bg-card">
              {pisos.map((p) => (
                <FilaPiso
                  key={p.id}
                  piso={p}
                  origen={p.id === pisoId ? origen : null}
                  elegido={p.id === elegido}
                  color={color}
                  bloqueado={!!hecha || cableado.guardando}
                  alElegir={() => setElegido(p.id)}
                  alApuntar={(si) => setApuntado(si ? p.id : null)}
                />
              ))}
              <CableDucto
                total={pisos.length}
                desde={pisos.findIndex((p) => p.id === pisoId)}
                hasta={pisos.findIndex((p) => p.id === (hecha ? elegido : (apuntado ?? elegido)))}
                color={color}
              />
            </div>
            <div className="h-1.5 rounded-b bg-muted-foreground/40" aria-hidden />
          </div>

          {hecha ? (
            <Resultado conexion={hecha} color={color} edificioId={edificioId} alCerrar={alCerrar} />
          ) : piso ? (
            <EquiposPiso key={piso.id} piso={piso} cableado={cableado} />
          ) : (
            <div className="flex flex-col items-center justify-center gap-2 p-6 text-center">
              <ArrowUpDown className="size-8 text-muted-foreground" aria-hidden />
              <p className="font-medium">{hayDestino ? '¿A qué piso va el cable?' : 'Ningún otro piso puede recibir este cable'}</p>
              <p className="max-w-sm text-sm text-muted-foreground">
                {hayDestino
                  ? 'Elija un piso en el edificio. Las ventanas encendidas son equipos con puertos libres para este cable.'
                  : `No hay puertos libres de ${cable?.medio ?? 'ese tipo'} donde usted puede conectar. Pruebe con otro cable o instale un equipo en el otro piso.`}
              </p>
            </div>
          )}
        </div>
      )}
    </div>
  )
}

/** Un piso del edificio; cada ventana encendida es un equipo que acepta el cable. */
function FilaPiso({
  piso,
  origen,
  elegido,
  color,
  bloqueado,
  alElegir,
  alApuntar,
}: {
  piso: DestinosPiso
  /** El cable sale de este piso. */
  origen: { equipo: string } | null
  elegido: boolean
  color: string
  bloqueado: boolean
  alElegir: () => void
  alApuntar: (si: boolean) => void
}) {
  const equipos = piso.grupos.reduce((n, g) => n + g.equipos.length, 0)
  const sirve = !origen && piso.puertos_libres > 0
  const activo = sirve && !bloqueado
  return (
    <button
      type="button"
      disabled={!activo}
      aria-pressed={elegido}
      onClick={alElegir}
      onMouseEnter={() => activo && alApuntar(true)}
      onMouseLeave={() => alApuntar(false)}
      onFocus={() => activo && alApuntar(true)}
      onBlur={() => alApuntar(false)}
      className={`flex w-full items-center gap-3 border-b-2 border-muted-foreground/30 pr-3 text-left transition-colors last:border-b-0 focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-ring ${
        elegido ? 'bg-accent' : activo ? 'cursor-pointer hover:bg-accent/60' : ''
      }`}
      style={{ height: PISO, paddingLeft: DUCTO + 12 }}
    >
      <span
        className={`flex size-9 shrink-0 items-center justify-center rounded-md font-mono text-xs font-semibold ${
          elegido ? 'bg-primary text-primary-foreground' : 'border bg-background'
        } ${sirve || origen ? '' : 'opacity-50'}`}
      >
        {siglaPiso(piso.nivel)}
      </span>
      <span className="min-w-0 flex-1">
        <span className={`block truncate text-sm font-medium ${sirve || origen ? '' : 'text-muted-foreground'}`}>{piso.nombre}</span>
        <span className="block truncate text-xs text-muted-foreground" title={origen?.equipo}>
          {origen ? `Aquí sale: ${origen.equipo}` : sirve ? plural(piso.puertos_libres, 'puerto libre', 'puertos libres') : 'Sin puertos para este cable'}
        </span>
        {!origen && (
          <span className="mt-1 flex gap-1" aria-hidden>
            {Array.from({ length: VENTANAS }, (_, i) => (
              <span key={i} className="h-1.5 w-3 rounded-[1px] bg-muted-foreground/20" style={i < equipos ? { background: color } : undefined} />
            ))}
          </span>
        )}
      </span>
    </button>
  )
}

/** El ducto con el cable: sale del piso de origen y llega al piso señalado. */
function CableDucto({ total, desde, hasta, color }: { total: number; desde: number; hasta: number; color: string }) {
  const y = (i: number) => i * PISO + PISO / 2
  const x = DUCTO / 2
  const llega = hasta >= 0 && hasta !== desde
  const trazo = llega ? `M${DUCTO} ${y(desde)} H${x} V${y(hasta)} H${DUCTO}` : `M${DUCTO} ${y(desde)} H${x} v14`
  return (
    <svg className="pointer-events-none absolute top-0 left-0" width={DUCTO + 12} height={total * PISO} aria-hidden>
      <rect x={10} width={DUCTO - 20} height={total * PISO} className="fill-muted" />
      <path d={`M10 0V${total * PISO}M${DUCTO - 10} 0V${total * PISO}`} className="stroke-muted-foreground/40" strokeDasharray="4 4" />
      {desde >= 0 && (
        // La clave repite el tendido cada vez que cambia el piso.
        <g key={hasta} fill="none" strokeLinejoin="round" strokeLinecap="round">
          <path d={trazo} pathLength={1} stroke={color} strokeWidth={5} className="cable-rack" />
          {llega && (
            <path
              d={trazo}
              pathLength={100}
              stroke="white"
              strokeWidth={2}
              strokeDasharray="4 96"
              className="motion-reduce:hidden"
              style={{ animation: 'pulso 1.6s linear infinite' }}
            />
          )}
          <circle cx={DUCTO + 3} cy={y(desde)} r={5} fill={color} />
          {llega && <circle cx={DUCTO + 3} cy={y(hasta)} r={5} fill={color} />}
        </g>
      )}
    </svg>
  )
}

/** Equipos del piso que aceptan el cable: primero los racks, con sus puertos a la vista. */
function EquiposPiso({ piso, cableado }: { piso: DestinosPiso; cableado: Props['cableado'] }) {
  const [buscar, setBuscar] = useState('')
  const termino = buscar.trim().toLowerCase()
  const grupos = piso.grupos
    .map((g) => ({
      ...g,
      equipos: g.equipos.filter((e) => [e.nombre, e.codigo_interno, g.rack, g.ambiente].some((t) => t?.toLowerCase().includes(termino))),
    }))
    .filter((g) => g.equipos.length)
  return (
    <div className="flex min-h-0 flex-col">
      <div className="flex flex-wrap items-center gap-3 border-b px-4 py-2.5">
        <p className="min-w-0 flex-1 text-sm">
          <b className="font-medium">{piso.nombre}:</b>{' '}
          {cableado.guardando ? (
            'conectando…'
          ) : (
            <>
              presione un puerto <span className="inline-block size-3 rounded-[2px] bg-sky-500 align-[-1px]" aria-hidden /> celeste para terminar
            </>
          )}
        </p>
        <div className="relative w-52">
          <Search className="absolute top-2 left-2 size-4 text-muted-foreground" aria-hidden />
          <Input className="h-8 pl-7" placeholder="Buscar equipo" value={buscar} onChange={(e) => setBuscar(e.target.value)} aria-label="Buscar equipo en el piso" />
        </div>
      </div>
      <div
        className={`grid min-h-0 flex-1 animate-in content-start gap-4 overflow-auto p-4 duration-300 fade-in slide-in-from-left-4 motion-reduce:animate-none ${
          cableado.guardando ? 'pointer-events-none opacity-60' : ''
        }`}
      >
        {grupos.map((g) => (
          <Grupo key={g.id} grupo={g} cableado={cableado} />
        ))}
        {!grupos.length && <p className="text-sm text-muted-foreground">{termino ? 'Sin resultados.' : 'Este piso ya no tiene puertos libres para este cable.'}</p>}
      </div>
    </div>
  )
}

function Grupo({ grupo, cableado }: { grupo: GrupoDestino; cableado: CableadoRack }) {
  return (
    <section className="grid gap-1.5">
      <h3 className="flex items-center gap-1.5 text-xs text-muted-foreground">
        {grupo.rack && <Server className="size-3.5" aria-hidden />}
        {grupo.rack && <b className="shrink-0 font-medium text-foreground">{grupo.rack}</b>}
        <span className="truncate">{grupo.ambiente}</span>
      </h3>
      {grupo.equipos.map((e) => (
        // Los montados se ven abiertos; los sueltos pueden ser muchos y se abren al presionarlos.
        <EquipoDestino key={e.id} equipo={e} abierto={!!grupo.rack} cableado={cableado} />
      ))}
    </section>
  )
}

function EquipoDestino({ equipo, abierto: inicial, cableado }: { equipo: GrupoDestino['equipos'][number]; abierto: boolean; cableado: CableadoRack }) {
  const [abierto, setAbierto] = useState(inicial)
  const Icono = iconoDeTipo(equipo.icono)
  return (
    <div className={`overflow-hidden rounded-md border ${FRENTE[familiaDe(equipo.icono)]}`}>
      <button
        type="button"
        aria-expanded={abierto}
        onClick={() => setAbierto(!abierto)}
        className="flex w-full cursor-pointer items-center gap-2 px-2.5 py-2 text-left text-xs hover:bg-white/10"
      >
        <Icono className="size-4 shrink-0" aria-hidden />
        <span className="truncate font-semibold">{equipo.nombre}</span>
        <span className="hidden font-mono text-[10px] text-slate-400 sm:inline">{equipo.codigo_interno}</span>
        <span className="ml-auto shrink-0 text-slate-300">{plural(equipo.puertos_libres, 'libre', 'libres')}</span>
        <ChevronDown className={`size-4 shrink-0 text-slate-300 transition-transform ${abierto ? 'rotate-180' : ''}`} aria-hidden />
      </button>
      {abierto && (
        <div className="px-2.5 pb-2">
          <Puertos equipo={equipo} cableado={cableado} colorPor="tipo" visto={null} alVer={() => {}} alApuntar={() => {}} />
        </div>
      )}
    </div>
  )
}

function Resultado({ conexion, color, edificioId, alCerrar }: { conexion: Conexion; color: string; edificioId: number; alCerrar: () => void }) {
  const extremo = (e: ExtremoConexion) => (
    <div className="flex items-center gap-3 rounded-lg border bg-card p-3">
      <span className="flex size-9 shrink-0 items-center justify-center rounded-md" style={{ background: `${color}22`, color }}>
        <Plug className="size-4" aria-hidden />
      </span>
      <span className="min-w-0">
        <span className="block text-sm font-medium break-words">
          {e.dispositivo.nombre} · {textoPuerto(e)}
        </span>
        <span className="block truncate text-xs text-muted-foreground" title={e.dispositivo.ubicacion}>
          {e.dispositivo.ubicacion.split(' / ').slice(-2).join(' · ')}
        </span>
      </span>
    </div>
  )
  return (
    <div className="flex min-h-0 flex-col items-center justify-center overflow-auto p-6" role="status">
      <div className="w-full max-w-md animate-in duration-300 fade-in zoom-in-95 motion-reduce:animate-none">
        <p className="mb-4 flex items-center justify-center gap-2 text-lg font-medium">
          <span className="flex size-7 items-center justify-center rounded-full bg-emerald-600 text-white">
            <Check className="size-4" aria-hidden />
          </span>
          Pisos conectados
        </p>
        {extremo(conexion.propio)}
        <span className="ml-[29px] block h-8 w-1" style={{ background: color }} aria-hidden />
        {extremo(conexion.otro)}
        <div className="mt-5 flex justify-center gap-2">
          <Button variant="outline" nativeButton={false} render={<Link to={`/topologia-fisica/${edificioId}?vista=topologia`} />}>
            Ver en el edificio
          </Button>
          <Button onClick={alCerrar}>Listo</Button>
        </div>
      </div>
    </div>
  )
}
