import { contar } from '@/lib/textos'
import { useEffect, useRef, useState, type MouseEvent as EventoRaton, type RefObject } from 'react'
import { ArrowUpDown } from 'lucide-react'
import { toast } from 'sonner'
import type { TipoCable } from '@/funcionalidades/catalogo/tipos'
import { useConectar, usePuertosDisponibles } from '@/funcionalidades/conexiones/hooks'
import { AYUDA_FUNCION, ESTILO_FUNCION, rotulosFuncion, type FuncionPuerto } from '@/funcionalidades/conexiones/funcionPuerto'
import { CARAS, textoPuerto, type Cara, type Conexion } from '@/funcionalidades/conexiones/tipos'
import { leerErrores } from '@/funcionalidades/seguridad/errores'
import { useCrearEnlaceLogico, usePuertosLogicos } from '../hooks'
import { COLOR_MEDIO } from './ElementosDiagrama'

interface Punto {
  x: number
  y: number
}

interface Extremo {
  dispositivo: { id: number; nombre: string }
  interfaz: number
  cara: Cara | null
  texto: string
  /** Dónde se hizo clic, para dibujar el cable mientras se elige el otro extremo. */
  punto: Punto
}

interface EquipoMontado {
  id: number
  nombre: string
  visible?: boolean
}

/** físico: crea cables (conexiones); lógico: crea enlaces lógicos, documentados aparte del cableado. */
type ModoCableado = 'fisico' | 'logico'

interface OpcionesCableado {
  /** Sin el rótulo flotante: otra vista abierta ya dice qué hacer. */
  sinGuia?: boolean
  /** Con el primer puerto elegido, ofrece llevar el cable a otro piso. */
  alOtroPiso?: () => void
  /** Se terminó una conexión física; sin esto se avisa con un mensaje. */
  alConectar?: (c: Conexion) => void
  /** Si falla, conserva el primer puerto para elegir otro destino. */
  conservarOrigen?: boolean
}

/**
 * Conectar paso a paso: con un cable elegido, clic en un equipo abre la lista de sus puertos;
 * se elige uno, luego clic en el otro equipo y su puerto, y queda creada la conexión o el enlace.
 */
export function useCableado(contenedor: RefObject<HTMLDivElement | null>, modo: ModoCableado = 'fisico', opciones: OpcionesCableado = {}) {
  const [cable, setCableEstado] = useState<TipoCable | null>(null)
  const [primero, setPrimero] = useState<Extremo | null>(null)
  const [menu, setMenu] = useState<{ dispositivo: { id: number; nombre: string }; punto: Punto } | null>(null)
  const [raton, setRaton] = useState<Punto | null>(null)
  // Rack elegido: se elige cuál de sus equipos montados conectar.
  const [menuRack, setMenuRack] = useState<{ nombre: string; equipos: EquipoMontado[]; punto: Punto } | null>(null)
  const conectar = useConectar()
  const enlazar = useCrearEnlaceLogico()
  const guardando = conectar.isPending || enlazar.isPending

  const relativo = (e: { clientX: number; clientY: number }): Punto => {
    const r = contenedor.current?.getBoundingClientRect()
    return { x: e.clientX - (r?.left ?? 0), y: e.clientY - (r?.top ?? 0) }
  }

  function cancelar() {
    setPrimero(null)
    setMenu(null)
    setMenuRack(null)
  }

  function setCable(c: TipoCable | null) {
    setCableEstado(c)
    cancelar()
  }

  useEffect(() => {
    const tecla = (e: KeyboardEvent) => {
      if (e.key !== 'Escape') return
      if (menu || menuRack || primero) cancelar()
      else setCableEstado(null)
    }
    window.addEventListener('keydown', tecla)
    return () => window.removeEventListener('keydown', tecla)
  }, [menu, menuRack, primero])

  /** Devuelve true si el clic se usó para conectar. */
  function clicEnEquipo(dispositivo: { id: number; nombre: string; visible?: boolean }, e: EventoRaton): boolean {
    if (!cable) return false
    if (dispositivo.visible === false) {
      toast.error('Ese equipo es de otro ámbito.')
      return true
    }
    if (primero?.dispositivo.id === dispositivo.id) {
      toast.info('Elija otro equipo para el otro extremo.')
      return true
    }
    setMenu({ dispositivo: { id: dispositivo.id, nombre: dispositivo.nombre }, punto: relativo(e) })
    return true
  }

  /** El rack es un solo ícono: clic en él lista sus equipos montados y se elige cuál conectar. */
  function clicEnRack(rack: { nombre: string; equipos: EquipoMontado[] }, e: EventoRaton): boolean {
    if (!cable) return false
    if (!rack.equipos.length) {
      toast.info(`${rack.nombre} no tiene equipos montados.`)
      return true
    }
    setMenu(null)
    setMenuRack({ ...rack, punto: relativo(e) })
    return true
  }

  function elegirDelRack(equipo: EquipoMontado) {
    if (!menuRack) return
    const punto = menuRack.punto
    setMenuRack(null)
    if (equipo.visible === false) {
      toast.error('Ese equipo es de otro ámbito.')
      return
    }
    if (primero?.dispositivo.id === equipo.id) {
      toast.info('Elija otro equipo para el otro extremo.')
      return
    }
    setMenu({ dispositivo: { id: equipo.id, nombre: equipo.nombre }, punto })
  }

  function alFallar(err: unknown) {
    const errores = leerErrores(err)
    toast.error(errores.general ?? Object.values(errores.campos)[0] ?? 'No se pudo conectar.')
    if (!opciones.conservarOrigen) setPrimero(null)
  }

  function elegirPuerto(interfaz: number, cara: Cara | null, texto: string) {
    if (!menu || !cable) return
    setMenu(null)
    usarExtremo({ dispositivo: menu.dispositivo, interfaz, cara, texto, punto: menu.punto })
  }

  /** Clic directo en un puerto dibujado (vista del rack): sin pasar por la lista de puertos. */
  function clicEnPuerto(dispositivo: { id: number; nombre: string }, interfaz: number, cara: Cara | null, texto: string, e: EventoRaton) {
    if (!cable) return
    if (primero?.dispositivo.id === dispositivo.id) {
      toast.info('Elija un puerto de otro equipo para el otro extremo.')
      return
    }
    setMenu(null)
    setMenuRack(null)
    usarExtremo({ dispositivo, interfaz, cara, texto, punto: relativo(e) })
  }

  function usarExtremo(extremo: Extremo) {
    if (!cable) return
    const { interfaz, cara } = extremo
    if (!primero) {
      setPrimero(extremo)
      return
    }
    if (modo === 'logico') {
      enlazar.mutate(
        { tipo_cable_id: cable.id, a: primero.interfaz, b: interfaz },
        {
          onSuccess: (e) => {
            toast.success(`${e.a.dispositivo} ${e.a.puerto} ↔ ${e.b.dispositivo} ${e.b.puerto} enlazados.`)
            setPrimero(null)
          },
          onError: alFallar,
        },
      )
      return
    }
    conectar.mutate(
      {
        reemplaza: null,
        datos: {
          tipo_cable_id: cable.id,
          tramo: null,
          a: { interfaz_id: primero.interfaz, cara: primero.cara },
          b: { interfaz_id: interfaz, cara },
        },
      },
      {
        onSuccess: (c) => {
          if (opciones.alConectar) opciones.alConectar(c)
          else
            toast.success(
              `${c.propio.dispositivo.nombre} ${textoPuerto(c.propio)} ↔ ${c.otro.dispositivo.nombre} ${textoPuerto(c.otro)} conectados.`,
            )
          setPrimero(null)
        },
        onError: alFallar,
      },
    )
  }

  const color = cable ? (COLOR_MEDIO[cable.medio] ?? '#64748b') : '#64748b'
  const capa = cable && (
    <>
      {primero && raton && (
        <svg className="pointer-events-none absolute inset-0 z-10 size-full">
          <line
            x1={primero.punto.x}
            y1={primero.punto.y}
            x2={raton.x}
            y2={raton.y}
            stroke={color}
            strokeWidth={2.5}
            strokeDasharray="6 4"
          />
        </svg>
      )}
      {!opciones.sinGuia && (
        <div className="pointer-events-none absolute top-2 left-1/2 z-10 flex -translate-x-1/2 items-center gap-2 rounded-full border bg-background/95 px-3 py-1 text-xs shadow">
          <span>
            <span className="font-medium" style={{ color }}>
              {cable.nombre}
            </span>
            {' · '}
            {guardando
              ? 'Guardando…'
              : primero
                ? `${primero.dispositivo.nombre} ${primero.texto} → clic en el otro equipo`
                : 'clic en el primer equipo'}
          </span>
          {primero && !guardando && opciones.alOtroPiso && <BotonOtroPiso onClick={opciones.alOtroPiso} />}
        </div>
      )}
      {menuRack && (
        <div
          className="absolute z-20 grid w-56 gap-0.5 rounded-md border bg-popover p-1 text-sm shadow-md"
          style={{ left: menuRack.punto.x + 8, top: menuRack.punto.y + 8 }}
          role="menu"
        >
          <p className="px-2 py-1 text-xs text-muted-foreground">{menuRack.nombre}: elija el equipo</p>
          {menuRack.equipos.map((e) => (
            <button
              key={e.id}
              type="button"
              role="menuitem"
              className="rounded-sm px-2 py-1 text-left hover:bg-accent"
              onClick={() => elegirDelRack(e)}
            >
              {e.nombre}
            </button>
          ))}
        </div>
      )}
      {menu && (
        <MenuPuertos
          dispositivo={menu.dispositivo}
          cable={cable}
          modo={modo}
          punto={menu.punto}
          alElegir={elegirPuerto}
          alCerrar={() => setMenu(null)}
        />
      )}
    </>
  )

  return {
    cable,
    setCable,
    clicEnEquipo,
    clicEnRack,
    clicEnPuerto,
    /** Primer extremo ya elegido (para resaltarlo). */
    primero: primero && { dispositivoId: primero.dispositivo.id, interfaz: primero.interfaz, equipo: primero.dispositivo.nombre, puerto: primero.texto },
    guardando,
    capa,
    /** Para el contenedor: el cable sigue al ratón. */
    alMoverRaton: (e: EventoRaton) => primero && setRaton(relativo(e)),
  }
}

export function BotonOtroPiso({ onClick }: { onClick: () => void }) {
  return (
    <button
      type="button"
      onClick={onClick}
      className="pointer-events-auto inline-flex shrink-0 cursor-pointer items-center gap-1.5 rounded-full bg-primary px-2.5 py-1 text-xs font-medium text-primary-foreground transition-opacity hover:opacity-90 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
    >
      <ArrowUpDown className="size-3.5" aria-hidden /> Llevar a otro piso
    </button>
  )
}

interface Opcion {
  id: number
  cara: Cara | null
  texto: string
  disponible: boolean
  detalle: string
  motivo: string | null
  funcion: FuncionPuerto
  /** «WAN» o «LAN1»…, como en el frente del router. */
  rotulo: string | null
}

/** Lista de puertos del equipo junto al clic; los que no sirven se ven con su motivo. */
function MenuPuertos({
  dispositivo,
  cable,
  modo,
  punto,
  alElegir,
  alCerrar,
}: {
  dispositivo: { id: number; nombre: string }
  cable: TipoCable
  modo: ModoCableado
  punto: Punto
  alElegir: (interfaz: number, cara: Cara | null, texto: string) => void
  alCerrar: () => void
}) {
  const fisicos = usePuertosDisponibles(modo === 'fisico' ? dispositivo.id : null, cable.id, null)
  const logicos = usePuertosLogicos(modo === 'logico' ? dispositivo.id : null, cable.id)
  const cargando = modo === 'fisico' ? fisicos.isPending : logicos.isPending
  const ref = useRef<HTMLDivElement>(null)

  useEffect(() => {
    const fuera = (e: MouseEvent) => !ref.current?.contains(e.target as Node) && alCerrar()
    // Tras el clic que lo abrió.
    const t = setTimeout(() => window.addEventListener('mousedown', fuera))
    return () => {
      clearTimeout(t)
      window.removeEventListener('mousedown', fuera)
    }
  }, [alCerrar])

  const lista = modo === 'logico' ? (logicos.data ?? []) : (fisicos.data?.puertos ?? [])
  const rotulos = rotulosFuncion(lista)
  const funcion = (p: { id: number; funcion: FuncionPuerto }) => ({ funcion: p.funcion, rotulo: rotulos.get(p.id) ?? null })
  const opciones: Opcion[] = (
    modo === 'logico'
      ? (logicos.data ?? []).map((p) => ({
          ...funcion(p),
          id: p.id,
          cara: null,
          texto: p.nombre,
          disponible: p.disponible,
          detalle: p.clase === 'logica' ? 'lógica' : p.medio,
          motivo: p.motivo,
        }))
      : (fisicos.data?.puertos ?? []).flatMap((p) => {
          const base = { id: p.id, disponible: p.disponible, detalle: p.medio, motivo: p.motivo, ...funcion(p) }
          // En los pasivos con dos caras libres se elige la cara; si no, la propuesta.
          if (p.disponible && p.tiene_caras && p.caras_libres.length > 1 && !p.cara_propuesta)
            return p.caras_libres.map((c) => ({ ...base, cara: c as Cara | null, texto: `${p.nombre} (${CARAS[c]})` }))
          const cara = p.cara_propuesta
          return [{ ...base, cara, texto: cara && cara !== 'unica' ? `${p.nombre} (${CARAS[cara]})` : p.nombre }]
        })
  ).sort((a, b) => Number(b.funcion === 'wan') - Number(a.funcion === 'wan'))
  const libres = opciones.filter((o) => o.disponible).length

  return (
    <div
      ref={ref}
      className="absolute z-20 max-h-72 w-64 overflow-auto rounded-md border bg-popover py-1 text-sm shadow-lg"
      style={{ left: punto.x + 8, top: punto.y + 8 }}
      role="menu"
      aria-label={`Puertos de ${dispositivo.nombre}`}
    >
      <p className="border-b px-3 pb-1 text-xs font-medium text-muted-foreground">
        {dispositivo.nombre} · {contar(libres, 'libre', 'libres')}
      </p>
      {cargando && <p className="px-3 py-1 text-xs text-muted-foreground">Cargando puertos…</p>}
      {!cargando && !opciones.length && <p className="px-3 py-1 text-xs text-muted-foreground">Este equipo no tiene puertos.</p>}
      {opciones.map((o) => (
        <button
          key={`${o.id}-${o.cara}`}
          type="button"
          role="menuitem"
          disabled={!o.disponible}
          onClick={() => alElegir(o.id, o.cara, o.texto)}
          className="flex w-full items-center justify-between gap-2 px-3 py-1 text-left hover:bg-muted disabled:cursor-not-allowed disabled:opacity-45 disabled:hover:bg-transparent"
          title={o.motivo ?? undefined}
        >
          <span className="flex min-w-0 items-center gap-2">
            <span className={`size-2 shrink-0 rounded-full ${o.disponible ? 'bg-emerald-500' : 'bg-muted-foreground/50'}`} aria-hidden />
            {o.funcion && (
              <span className={`shrink-0 rounded px-1 text-[10px] font-semibold ${ESTILO_FUNCION[o.funcion].insignia}`}>{o.rotulo}</span>
            )}
            <span className="truncate">{o.texto}</span>
          </span>
          <span className="truncate text-[11px] text-muted-foreground">{o.motivo ?? (o.funcion ? AYUDA_FUNCION[o.funcion] : o.detalle)}</span>
        </button>
      ))}
    </div>
  )
}
