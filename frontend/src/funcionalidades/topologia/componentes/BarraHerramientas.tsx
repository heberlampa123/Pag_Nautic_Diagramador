import { useContext, useState, type DragEvent } from 'react'
import { createPortal } from 'react-dom'
import { Cable as IconoCable, GripVertical, Search, Zap } from 'lucide-react'
import { Input } from '@/componentes/ui/input'
import { useTipos, useTiposCable } from '@/funcionalidades/catalogo/hooks'
import { iconoDeTipo, tonoDeTipo } from '@/funcionalidades/catalogo/iconos'
import { marcaYModelo } from '@/funcionalidades/dispositivos/textos'
import type { TipoCable } from '@/funcionalidades/catalogo/tipos'
import { useDispositivos } from '@/funcionalidades/dispositivos/hooks'
import { RanuraHerramientas } from '../ranuras'
import { COLOR_MEDIO } from './ElementosDiagrama'

/** Lo que viaja al arrastrar un equipo de la barra al diagrama. */
interface EquipoArrastrado {
  id: number
  nombre: string
  /** Null: por ubicar; al soltarlo en un ambiente toma ese ambiente, su nombre y el estado «En uso». */
  ambiente_id: number | null
}

const TIPO = 'application/x-nautic-equipo'

const SIGLA_MEDIO: Record<string, string> = { cobre: 'Cu', fibra: 'FO', consola: 'RS-232' }

export function leerEquipoArrastrado(e: DragEvent): EquipoArrastrado | null {
  const texto = e.dataTransfer.getData(TIPO)
  return texto ? (JSON.parse(texto) as EquipoArrastrado) : null
}

export const llevaEquipo = (e: DragEvent) => e.dataTransfer.types.includes(TIPO)

interface Props {
  /** Puede arrastrar equipos registrados (traslado). */
  puedeMover: boolean
  /** Puede elegir cables y conectar. */
  puedeConectar: boolean
  cable: TipoCable | null
  alElegirCable: (c: TipoCable | null) => void
  /** Qué pasa al soltar un equipo: traslado físico o solo agregarlo al diagrama lógico. */
  alSoltar?: 'trasladar' | 'agregar'
}

/**
 * Barra inferior del diagramador: a la izquierda los tipos de equipo y las conexiones;
 * a la derecha los equipos registrados de ese tipo (se arrastran al área de trabajo) o los cables.
 * Solo hay equipos reales: el administrador los registra en el inventario.
 */
export function BarraHerramientas({ puedeMover, puedeConectar, cable, alElegirCable, alSoltar = 'trasladar' }: Props) {
  const tipos = useTipos(null)
  const cables = useTiposCable()
  const [grupo, setGrupo] = useState<number | 'cables' | null>(puedeConectar ? 'cables' : null)
  const [buscar, setBuscar] = useState('')
  const tipoId = typeof grupo === 'number' ? grupo : null
  const conPorUbicar = alSoltar === 'trasladar' && puedeMover
  // Para agregar al diagrama lógico solo sirven los ya ubicados; en la física, «Todo» incluye el almacén.
  const equipos = useDispositivos({ buscar, tipo_id: tipoId, estado: null, pendientes: false, ubicados: !conPorUbicar, page: 1, por_pagina: 60 })
  // Registrados sin ubicación: se ubican arrastrándolos a un ambiente (solo en la topología física).
  const porUbicar = useDispositivos(
    { buscar: '', tipo_id: tipoId, estado: null, pendientes: false, por_ubicar: true, page: 1, por_pagina: 60 },
    conPorUbicar,
  )
  const pendientes = conPorUbicar ? (porUbicar.data?.data ?? []) : []
  /** Equipos sueltos o gabinetes (racks): los racks registrados se arrastran a su ambiente igual que un equipo. */
  const [clase, setClase] = useState<'dispositivos' | 'gabinetes'>('dispositivos')
  const gabinetes = useDispositivos(
    { buscar, tipo_id: null, estado: null, pendientes: false, es_rack: true, page: 1, por_pagina: 60 },
    conPorUbicar && clase === 'gabinetes',
  )
  // Sin racks (no se arrastran) ni pasivos.
  const visibles = (tipos.data ?? []).filter((t) => !t.es_rack && !t.es_pasivo)
  const ranura = useContext(RanuraHerramientas)

  if (!puedeMover && !puedeConectar) return null
  const ayuda =
    grupo === 'cables'
      ? cable
        ? `${cable.nombre}: haga clic en un equipo y elija su puerto, luego en el otro equipo. Esc cancela.`
        : 'Elija un cable.'
      : tipoId
        ? alSoltar === 'agregar'
          ? 'Arrastre un equipo al área de trabajo para agregarlo al diagrama (no cambia su ubicación).'
          : 'Arrastre un equipo a un ambiente para llevarlo allí (traslado con motivo).'
        : 'Elija un tipo de equipo o las conexiones.'

  const grupos = (
    <>
      {puedeConectar && (
        <BotonGrupo activo={grupo === 'cables'} titulo="Conexiones (cables)" onClick={() => setGrupo('cables')}>
          <Zap className="size-5 text-amber-500" />
        </BotonGrupo>
      )}
      {puedeMover &&
        visibles.map((t) => {
          const Icono = iconoDeTipo(t.icono)
          return (
            <BotonGrupo
              key={t.id}
              activo={grupo === t.id}
              titulo={t.nombre}
              onClick={() => {
                setGrupo(t.id)
                alElegirCable(null)
              }}
            >
              <Icono className="size-5" />
            </BotonGrupo>
          )
        })}
    </>
  )
  const arrastrar = (e: DragEvent, d: { id: number; nombre: string; ubicacion: { ambiente_id: number } | null }) => {
    const equipo: EquipoArrastrado = { id: d.id, nombre: d.nombre, ambiente_id: d.ubicacion?.ambiente_id ?? null }
    e.dataTransfer.setData(TIPO, JSON.stringify(equipo))
    e.dataTransfer.effectAllowed = 'move'
  }
  const sinEquipos = equipos.data && !equipos.data.data.length && (
    <p className="p-2 text-xs text-muted-foreground">No hay equipos registrados de este tipo.</p>
  )

  if (ranura) {
    // En el panel izquierdo: pestañas Cables / Equipos. Los cables se «toman» y se llevan
    // de un equipo a otro; los equipos se arrastran a su ambiente.
    const enCables = grupo === 'cables'
    const fila = (d: (typeof pendientes)[number], porUbicar: boolean) => {
      const Icono = iconoDeTipo(d.tipo.icono)
      return (
        <div
          key={d.id}
          draggable
          onDragStart={(e) => arrastrar(e, d)}
          className="group flex cursor-grab items-center gap-2.5 rounded-md border-b border-dashed px-1 py-1.5 text-xs transition-colors last:border-0 hover:bg-muted/60 active:cursor-grabbing"
          title={porUbicar ? `${d.tipo.nombre} ${marcaYModelo(d.marca.nombre, d.modelo.nombre)}: arrástrelo a un ambiente para ubicarlo` : `${d.nombre} · ${d.ubicacion?.nombre ?? ''}`}
        >
          <span className={`flex size-7 shrink-0 items-center justify-center rounded-md border ${tonoDeTipo(d.tipo.icono).fondo}`}>
            <Icono className={`size-4 ${tonoDeTipo(d.tipo.icono).icono}`} />
          </span>
          <span className="min-w-0 flex-1">
            <span className="block truncate font-medium">{porUbicar ? `${d.tipo.nombre} · ${d.modelo.nombre}` : d.nombre}</span>
            <span className="block truncate font-mono text-[10px] text-muted-foreground">
              {porUbicar ? (
                <>
                  <span className="text-amber-600 dark:text-amber-400">Almacén</span> · {d.codigo_interno}
                </>
              ) : (
                d.ubicacion?.nombre.split(' / ').slice(-1)[0]
              )}
            </span>
          </span>
          <GripVertical className="size-3.5 shrink-0 text-muted-foreground/40 group-hover:text-muted-foreground" aria-hidden />
        </div>
      )
    }
    return createPortal(
      <div className="flex flex-col gap-3 text-sm">
        {puedeConectar && puedeMover && (
          <div className="flex border-b" role="tablist" aria-label="Herramientas">
            {(
              [
                [true, 'Cables'],
                [false, 'Equipos'],
              ] as const
            ).map(([cables, texto]) => (
              <button
                key={texto}
                type="button"
                role="tab"
                aria-selected={enCables === cables}
                onClick={() => {
                  if (cables) setGrupo('cables')
                  else {
                    setGrupo(visibles[0]?.id ?? null)
                    alElegirCable(null)
                  }
                }}
                className={`-mb-px flex flex-1 items-center justify-center gap-1.5 border-b-2 pb-1.5 font-mono text-[11px] tracking-[.14em] uppercase transition-colors ${
                  enCables === cables ? 'border-foreground text-foreground' : 'border-transparent text-muted-foreground hover:text-foreground'
                }`}
              >
                {texto}
                {!cables && pendientes.length > 0 && <span className="rounded-sm bg-amber-500 px-1 text-[10px] leading-4 text-black">{pendientes.length}</span>}
              </button>
            ))}
          </div>
        )}

        {enCables ? (
          <>
            <div className="grid gap-0.5">
              {(cables.data ?? []).map((c) => {
                const enMano = cable?.id === c.id
                const color = COLOR_MEDIO[c.medio] ?? '#64748b'
                return (
                  <button
                    key={c.id}
                    type="button"
                    onClick={() => alElegirCable(enMano ? null : c)}
                    aria-pressed={enMano}
                    title={enMano ? 'Soltar el cable' : `Tomar un cable ${c.nombre}`}
                    className="group flex items-center gap-2.5 rounded-md px-1.5 py-1.5 text-left text-xs transition-colors hover:bg-muted/60"
                    style={enMano ? { background: `${color}1a`, boxShadow: `inset 3px 0 0 ${color}` } : undefined}
                  >
                    <Conector color={color} medio={c.medio} enMano={enMano} />
                    <span className="min-w-0 flex-1 truncate font-medium">{c.nombre}</span>
                    <span className="font-mono text-[10px] text-muted-foreground">{enMano ? 'EN MANO' : SIGLA_MEDIO[c.medio] ?? c.medio}</span>
                  </button>
                )
              })}
            </div>
            <p className="border-t border-dashed pt-2 font-mono text-[11px] leading-relaxed text-muted-foreground">
              <span className="text-primary">› </span>
              {cable ? (
                <>
                  <b className="font-semibold text-foreground">{cable.nombre}</b> en mano: lleve el cable a un equipo, elija su puerto y luego el otro extremo. Esc lo suelta.
                </>
              ) : (
                'Tome un cable para empezar a conectar.'
              )}
            </p>
          </>
        ) : (
          <>
            <div className="grid grid-cols-3 gap-px overflow-hidden rounded-md border bg-border">
              {visibles.map((t) => {
                const Icono = iconoDeTipo(t.icono)
                const activo = grupo === t.id && clase === 'dispositivos'
                return (
                  <button
                    key={t.id}
                    type="button"
                    title={t.nombre}
                    aria-pressed={activo}
                    onClick={() => {
                      // Otro clic en el tipo elegido vuelve a mostrar todos los tipos.
                      setGrupo(activo && conPorUbicar && clase === 'dispositivos' ? null : t.id)
                      setClase('dispositivos')
                      alElegirCable(null)
                    }}
                    className={`flex flex-col items-center gap-1 px-1 py-2 text-[10px] leading-tight transition-colors ${
                      activo ? 'bg-foreground text-background' : 'bg-background text-muted-foreground hover:text-foreground'
                    }`}
                  >
                    <Icono className={`size-[18px] ${activo ? '' : tonoDeTipo(t.icono).icono}`} />
                    <span className="w-full truncate text-center">{t.nombre}</span>
                  </button>
                )
              })}
            </div>
            {(tipoId || conPorUbicar) && (
              <div className="grid gap-1">
                <div className="relative">
                  <Search className="absolute top-2 left-2 size-4 text-muted-foreground" aria-hidden />
                  <Input
                    className="h-8 pl-7"
                    placeholder={`Buscar ${clase === 'gabinetes' ? 'gabinete' : tipoId ? (visibles.find((t) => t.id === tipoId)?.nombre.toLowerCase() ?? '') : 'equipo'}`}
                    value={buscar}
                    onChange={(e) => setBuscar(e.target.value)}
                    aria-label="Buscar equipo"
                  />
                </div>
                {/* Debajo del buscador: equipos sueltos o gabinetes (racks). */}
                {conPorUbicar && (
                  <div className="grid grid-cols-2 border-b text-xs font-medium" role="radiogroup" aria-label="Qué ver">
                    {(
                      [
                        ['dispositivos', 'Dispositivos'],
                        ['gabinetes', 'Gabinetes'],
                      ] as const
                    ).map(([valor, texto]) => (
                      <button
                        key={valor}
                        type="button"
                        role="radio"
                        aria-checked={clase === valor}
                        title={valor === 'gabinetes' ? 'Racks y gabinetes registrados' : 'Equipos que no son racks'}
                        onClick={() => setClase(valor)}
                        className={`-mb-px min-w-0 truncate border-b-2 px-1 py-1.5 text-center transition-colors ${
                          clase === valor ? 'border-foreground text-foreground' : 'border-transparent text-muted-foreground hover:text-foreground'
                        }`}
                      >
                        {texto}
                      </button>
                    ))}
                  </div>
                )}
                {clase === 'gabinetes' && conPorUbicar ? (
                  <>
                    <div>{gabinetes.data?.data.map((d) => fila(d, !d.ubicacion))}</div>
                    {gabinetes.data && !gabinetes.data.data.length && (
                      <p className="p-2 text-xs text-muted-foreground">No hay gabinetes registrados: regístrelos en Dispositivos.</p>
                    )}
                  </>
                ) : (
                  <>
                    <div>{equipos.data?.data.filter((d) => !d.tipo.es_rack).map((d) => fila(d, conPorUbicar && !d.ubicacion))}</div>
                    {sinEquipos}
                  </>
                )}
              </div>
            )}
            <p className="border-t border-dashed pt-2 font-mono text-[11px] leading-relaxed text-muted-foreground">
              <span className="text-primary">› </span>
              {conPorUbicar && clase === 'gabinetes'
                ? 'Arrastre un gabinete a un ambiente: desde el almacén toma su nombre; si ya está ubicado, es un traslado con sus equipos montados.'
                : conPorUbicar
                ? `Arrastre un equipo a un ambiente: si está en almacén toma su nombre y queda «En uso»; si ya está ubicado, es un traslado.${tipoId ? ' Clic de nuevo en el tipo para ver todos.' : ''}`
                : ayuda}
            </p>
          </>
        )}
      </div>,
      ranura,
    )
  }

  return (
    <div className="flex h-32 shrink-0 border-t bg-background text-sm">
      <div className="flex w-72 shrink-0 flex-wrap content-start gap-1 overflow-auto border-r p-2">{grupos}</div>
      <div className="flex min-w-0 flex-1 flex-col">
        <div className="flex min-h-0 flex-1 items-start gap-1 overflow-x-auto p-2">
          {pendientes.map((d) => {
            const Icono = iconoDeTipo(d.tipo.icono)
            return (
              <div
                key={d.id}
                draggable
                onDragStart={(e) => arrastrar(e, d)}
                className="flex w-24 shrink-0 cursor-grab flex-col items-center gap-1 rounded-md border border-dashed border-amber-500/60 p-1 text-center text-[11px] leading-tight hover:bg-muted active:cursor-grabbing"
                title="Por ubicar: arrástrelo a un ambiente"
              >
                <Icono className="size-7" />
                <span className="w-full truncate">{d.modelo.nombre}</span>
                <span className="w-full truncate text-amber-600 dark:text-amber-400">Por ubicar</span>
              </div>
            )
          })}
          {grupo === 'cables' &&
            (cables.data ?? []).map((c) => (
              <button
                key={c.id}
                type="button"
                onClick={() => alElegirCable(cable?.id === c.id ? null : c)}
                className={`flex w-24 shrink-0 flex-col items-center gap-1 rounded-md border-2 p-1 text-center text-[11px] leading-tight ${
                  cable?.id === c.id ? 'border-primary bg-primary/10' : 'border-transparent hover:bg-muted'
                }`}
                title={`${c.nombre} (${c.medio})`}
              >
                <IconoCable className="size-7" style={{ color: COLOR_MEDIO[c.medio] ?? '#64748b' }} />
                <span className="line-clamp-2">{c.nombre}</span>
              </button>
            ))}
          {tipoId && (
            <>
              <Input className="h-8 w-40 shrink-0" placeholder="Buscar" value={buscar} onChange={(e) => setBuscar(e.target.value)} />
              {equipos.data?.data.map((d) => {
                const Icono = iconoDeTipo(d.tipo.icono)
                return (
                  <div
                    key={d.id}
                    draggable
                    onDragStart={(e) => arrastrar(e, d)}
                    className="flex w-24 shrink-0 cursor-grab flex-col items-center gap-1 rounded-md p-1 text-center text-[11px] leading-tight hover:bg-muted active:cursor-grabbing"
                    title={`${d.nombre} · ${d.ubicacion?.nombre ?? ''}`}
                  >
                    <Icono className="size-7" />
                    <span className="w-full truncate">{d.nombre}</span>
                    <span className="w-full truncate text-muted-foreground">{d.ubicacion?.nombre.split(' / ').slice(-1)[0]}</span>
                  </div>
                )
              })}
              {sinEquipos}
            </>
          )}
        </div>
        <p className="border-t px-2 py-1 text-center text-xs text-muted-foreground">{ayuda}</p>
      </div>
    </div>
  )
}

function BotonGrupo({
  activo,
  titulo,
  onClick,
  children,
}: {
  activo: boolean
  titulo: string
  onClick: () => void
  children: React.ReactNode
}) {
  return (
    <button
      type="button"
      title={titulo}
      aria-label={titulo}
      onClick={onClick}
      className={`flex size-10 items-center justify-center rounded-md border-2 ${activo ? 'border-primary bg-primary/10' : 'border-transparent hover:bg-muted'}`}
    >
      {children}
    </button>
  )
}

/** Punta de cable dibujada: el conector (RJ45, fibra o consola) y un tramo del cable de su color. */
function Conector({ color, medio, enMano }: { color: string; medio: string; enMano: boolean }) {
  return (
    <svg viewBox="0 0 40 14" className={`h-3.5 w-10 shrink-0 transition-transform ${enMano ? 'translate-x-1' : 'group-hover:translate-x-0.5'}`} aria-hidden>
      <path d="M0 7 C 8 3, 14 11, 22 7" fill="none" stroke={color} strokeWidth="3" strokeLinecap="round" />
      {medio === 'fibra' ? (
        <>
          <rect x="22" y="3.5" width="12" height="7" rx="1.5" fill={color} />
          <rect x="34" y="5.5" width="5" height="3" rx="1" fill="currentColor" className="text-muted-foreground" />
        </>
      ) : (
        <>
          <rect x="22" y="2.5" width="14" height="9" rx="1.5" fill={color} />
          <path d="M26 4.5v5M29 4.5v5M32 4.5v5" stroke="white" strokeOpacity=".7" strokeWidth="1" />
        </>
      )}
    </svg>
  )
}
