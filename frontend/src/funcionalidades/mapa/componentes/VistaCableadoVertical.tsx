import { contar } from '@/lib/textos'
import { useMemo, useState } from 'react'
import { toPng } from 'html-to-image'
import { X } from 'lucide-react'
import { Badge } from '@/componentes/ui/badge'
import { Button } from '@/componentes/ui/button'
import { iconoDeTipo } from '@/funcionalidades/catalogo/iconos'
import { COLOR_MEDIO } from '@/funcionalidades/topologia/componentes/ElementosDiagrama'
import { descargar, fondoPagina, useRegistrarExportador } from '@/funcionalidades/topologia/exportar'
import { useCableadoVertical } from '../hooks'
import type { CableadoVertical, EnlaceVertical, RackVertical } from '../tipos'

const M = {
  exterior: 190, // a la izquierda, para los enlaces que salen a otros edificios
  techo: 50,
  conducto: 140, // distancia del conducto vertical al borde del edificio
  anchoConducto: 30,
  inicioRacks: 300,
  anchoRack: 190,
  separacionRacks: 50,
  cabecera: 28,
  fila: 24,
  altoMinPiso: 170,
  margenPiso: 46,
}

interface RackDibujo {
  rack: RackVertical
  piso: { id: number; nombre: string }
  x: number
  y: number
  alto: number
  /** Centro vertical de la fila de cada equipo montado. */
  filas: Map<number, number>
}

function armar(d: CableadoVertical) {
  // Los patch panels y ODF montados no se dibujan: el cable entra por la cabecera del rack.
  const pisos = [...d.pisos]
    .sort((a, b) => b.nivel - a.nivel)
    .map((p) => ({ ...p, racks: p.racks.map((r) => ({ ...r, equipos: r.equipos.filter((e) => !e.es_pasivo) })) }))
  const maxRacks = Math.max(1, ...pisos.map((p) => p.racks.length))
  const ancho = M.inicioRacks + maxRacks * (M.anchoRack + M.separacionRacks) + 20
  const racks = new Map<number, RackDibujo>()
  const franjas: { id: number; nombre: string; y: number; alto: number; vacio: boolean }[] = []
  let y = M.techo
  for (const p of pisos) {
    const altoRack = (r: RackVertical) => M.cabecera + Math.max(2, r.equipos.length) * M.fila + 10
    const alto = Math.max(M.altoMinPiso, ...p.racks.map((r) => altoRack(r) + M.margenPiso + 24))
    franjas.push({ id: p.id, nombre: p.nombre, y, alto, vacio: p.racks.length === 0 })
    p.racks.forEach((r, i) => {
      const x = M.exterior + M.inicioRacks + i * (M.anchoRack + M.separacionRacks)
      const top = y + M.margenPiso
      const filas = new Map(r.equipos.map((e, j) => [e.id, top + M.cabecera + j * M.fila + M.fila / 2 - 2]))
      racks.set(r.id, { rack: r, piso: { id: p.id, nombre: p.nombre }, x, y: top, alto: altoRack(r), filas })
    })
    y += alto
  }
  return { racks, franjas, ancho, suelo: y }
}

const recortar = (t: string, n: number) => (t.length > n ? `${t.slice(0, n - 1)}…` : t)

type Eleccion = { tipo: 'rack'; id: number } | { tipo: 'enlace'; id: string } | null

/**
 * Topología del edificio: el cableado vertical (backbone) como un corte del edificio, con los pisos apilados,
 * el rack de cada piso con sus equipos montados y los cables entre racks por el conducto vertical.
 * Fibra en naranja, cobre en azul; los cables a otros edificios salen por abajo a la izquierda.
 */
export function VistaCableadoVertical({
  edificioId,
  alAbrirPiso,
  alPresionarFondo,
}: {
  edificioId: number
  alAbrirPiso: (pisoId: number) => void
  alPresionarFondo: () => void
}) {
  const { data, isPending } = useCableadoVertical(edificioId)
  const dibujo = useMemo(() => (data ? armar(data) : null), [data])
  const [eleccion, setEleccion] = useState<Eleccion>(null)
  // Exportar a PNG: el corte del edificio tal como se ve (con los estilos ya aplicados).
  const [lienzo, setLienzo] = useState<SVGSVGElement | null>(null)
  const exportador = useMemo(
    () =>
      lienzo
        ? async (nombre: string) => {
            const caja = lienzo.viewBox.baseVal
            const url = await toPng(lienzo as unknown as HTMLElement, {
              backgroundColor: fondoPagina(),
              width: caja.width,
              height: caja.height,
              pixelRatio: 2,
              style: { width: `${caja.width}px`, height: `${caja.height}px` },
            })
            descargar(url, nombre)
          }
        : null,
    [lienzo],
  )
  useRegistrarExportador(exportador)

  if (isPending) return <p className="p-4 text-sm text-muted-foreground">Cargando…</p>
  if (!data || !dibujo) return null
  const { racks, franjas, ancho, suelo } = dibujo
  const x0 = M.exterior
  const conductoX = x0 + M.conducto
  const externos = data.externos.filter((e) => racks.has(e.rack))
  const alto = suelo + 40 + externos.length * 18
  const sinRacks = racks.size === 0

  /** Punto donde el cable entra al rack: la fila de su equipo o el centro de la cabecera. */
  const punto = (rackId: number, equipoId?: number) => {
    const r = racks.get(rackId)!
    return { x: r.x, y: (equipoId !== undefined && r.filas.get(equipoId)) || r.y + M.cabecera / 2 }
  }

  function ruta(e: EnlaceVertical, i: number) {
    const ra = racks.get(e.a)!
    const rb = racks.get(e.b)!
    const a = punto(e.a, e.detalle[0]?.equipo_a)
    const b = punto(e.b, e.detalle[0]?.equipo_b)
    if (ra.piso.id === rb.piso.id) {
      // Mismo piso: por arriba de los racks.
      const arriba = Math.min(ra.y, rb.y) - 14 - (i % 3) * 5
      return { d: `M ${a.x} ${a.y} H ${a.x - 10} V ${arriba} H ${b.x - 10} V ${b.y} H ${b.x}`, etiqueta: { x: (a.x + b.x) / 2, y: arriba - 4 }, vertical: false }
    }
    // Entre pisos: por el conducto vertical, cada enlace en su carril.
    const carril = conductoX + 5 + ((i * 6) % (M.anchoConducto - 8))
    // La etiqueta va junto a la entrada del rack de arriba, donde no se junta con las demás.
    const alto = a.y < b.y ? a : b
    return { d: `M ${a.x} ${a.y} H ${carril} V ${b.y} H ${b.x}`, etiqueta: { x: alto.x - 6, y: alto.y - 5 }, vertical: true }
  }

  const rackElegido = eleccion?.tipo === 'rack' ? racks.get(eleccion.id) : undefined
  const enlaceElegido = eleccion?.tipo === 'enlace' ? data.enlaces.find((e) => e.id === eleccion.id) : undefined
  const nombreRack = (id: number) => {
    const r = racks.get(id)
    return r ? `${r.rack.nombre} (${r.piso.nombre})` : '—'
  }

  return (
    <div className="relative size-full overflow-hidden bg-muted/30">
      {sinRacks && (
        <p className="absolute top-3 left-3 z-10 rounded-md border bg-background/90 p-2 text-sm text-muted-foreground">
          El edificio no tiene racks registrados: registre los racks de cada piso y monte en ellos sus equipos.
        </p>
      )}
      <svg
        ref={setLienzo}
        viewBox={`0 0 ${x0 + ancho + 40} ${alto}`}
        className="size-full select-none"
        role="img"
        aria-label={`Cableado vertical de ${data.edificio.nombre}`}
        onClick={() => {
          setEleccion(null)
          alPresionarFondo()
        }}
      >
        {/* Edificio: techo, pisos y conducto vertical */}
        <rect x={x0} y={M.techo - 16} width={ancho} height={suelo - M.techo + 16} className="fill-background stroke-foreground/40" strokeWidth={2} />
        <rect x={x0 - 8} y={M.techo - 24} width={ancho + 16} height={10} className="fill-muted-foreground/40" />
        {franjas.map((f) => (
          <g key={f.id}>
            <line x1={x0} x2={x0 + ancho} y1={f.y + f.alto} y2={f.y + f.alto} className="stroke-foreground/40" strokeWidth={4} />
            <text x={x0 + 14} y={f.y + 26} className="fill-foreground text-[14px] font-semibold">
              {f.nombre}
            </text>
            {f.vacio && (
              <text x={x0 + 14} y={f.y + 44} className="fill-muted-foreground text-[11px]">
                Sin rack
              </text>
            )}
          </g>
        ))}
        <rect
          x={conductoX}
          y={M.techo}
          width={M.anchoConducto}
          height={suelo - M.techo + 24}
          rx={4}
          className="fill-muted stroke-foreground/25"
          strokeDasharray="4 3"
        />
        <text
          x={conductoX - 6}
          y={M.techo + 10}
          transform={`rotate(-90 ${conductoX - 6} ${M.techo + 10})`}
          textAnchor="end"
          className="fill-muted-foreground text-[11px]"
        >
          Conducto vertical
        </text>
        <line x1={0} x2={x0 + ancho + 40} y1={suelo + 24} y2={suelo + 24} className="stroke-foreground/30" strokeWidth={2} />

        {/* Cables entre racks */}
        {data.enlaces
          .filter((e) => racks.has(e.a) && racks.has(e.b))
          .map((e, i) => {
            const { d, etiqueta, vertical } = ruta(e, i)
            const color = COLOR_MEDIO[e.medio] ?? '#64748b'
            const elegido = eleccion?.tipo === 'enlace' && eleccion.id === e.id
            return (
              <g
                key={e.id}
                className="cursor-pointer"
                onClick={(ev) => {
                  ev.stopPropagation()
                  setEleccion({ tipo: 'enlace', id: e.id })
                }}
              >
                <title>{`${e.tipo} ×${e.cables}: ${nombreRack(e.a)} ↔ ${nombreRack(e.b)}`}</title>
                <path d={d} fill="none" stroke="transparent" strokeWidth={12} />
                <path d={d} fill="none" stroke={color} strokeWidth={elegido ? 5 : 3} strokeLinejoin="round" />
                <text x={etiqueta.x} y={etiqueta.y} className="text-[10px]" style={{ fill: color }} textAnchor={vertical ? 'end' : 'middle'}>
                  {`${e.tipo} ×${e.cables}`}
                </text>
              </g>
            )
          })}

        {/* Cables hacia otros edificios: salen por abajo a la izquierda */}
        {externos.map((e, i) => {
          const a = punto(e.rack)
          const salida = suelo + 40 + i * 18
          const carril = conductoX + M.anchoConducto - 4 - ((i * 5) % 12)
          const color = COLOR_MEDIO[e.medio] ?? '#64748b'
          return (
            <g key={`${e.rack}-${e.destino.nombre}-${e.tipo}`}>
              <title>{`${e.tipo} ×${e.cables} hacia ${e.destino.nombre}`}</title>
              <path d={`M ${a.x} ${a.y} H ${carril} V ${salida} H 14`} fill="none" stroke={color} strokeWidth={3} strokeDasharray="8 4" />
              <text x={16} y={salida - 4} className="text-[10px]" style={{ fill: color }}>
                {recortar(`↗ ${e.destino.nombre} · ${e.tipo} ×${e.cables}`, 48)}
              </text>
            </g>
          )
        })}

        {/* Racks con sus equipos montados */}
        {[...racks.values()].map((r) => {
          const elegido = rackElegido?.rack.id === r.rack.id
          return (
            <g
              key={r.rack.id}
              className="cursor-pointer"
              onClick={(ev) => {
                ev.stopPropagation()
                setEleccion({ tipo: 'rack', id: r.rack.id })
              }}
            >
              <title>{`${r.rack.nombre} · ${r.rack.ambiente.nombre}`}</title>
              <text x={r.x} y={r.y - 22} className="fill-muted-foreground text-[11px]">
                {recortar(r.rack.ambiente.nombre, 30)}
              </text>
              <text x={r.x} y={r.y - 8} className="fill-foreground text-[12px] font-medium">
                {recortar(r.rack.nombre, 26)}
              </text>
              {r.rack.ambiente.es_principal && (
                <text x={r.x + M.anchoRack} y={r.y - 8} textAnchor="end" className="fill-amber-500 text-[11px] font-semibold">
                  MDF
                </text>
              )}
              <rect
                x={r.x}
                y={r.y}
                width={M.anchoRack}
                height={r.alto}
                rx={4}
                className={`fill-muted ${elegido ? 'stroke-primary' : 'stroke-foreground/50'}`}
                strokeWidth={elegido ? 3 : 2}
              />
              <rect x={r.x + 4} y={r.y + 4} width={M.anchoRack - 8} height={M.cabecera - 8} rx={2} className="fill-foreground/10" />
              <text x={r.x + 10} y={r.y + 18} className="fill-muted-foreground text-[10px]">
                {r.rack.capacidad_u ? `Rack ${r.rack.capacidad_u} U` : 'Rack'} · {contar(r.rack.equipos.length, 'equipo', 'equipos')}
              </text>
              {r.rack.equipos.map((e) => {
                const Icono = iconoDeTipo(e.icono)
                const centro = r.filas.get(e.id)!
                return (
                  <g key={e.id}>
                    <rect x={r.x + 8} y={centro - M.fila / 2 + 2} width={M.anchoRack - 16} height={M.fila - 4} rx={3} className="fill-background stroke-foreground/30" />
                    <Icono x={r.x + 13} y={centro - 7} width={14} height={14} className="text-foreground" />
                    <text x={r.x + 32} y={centro + 4} className="fill-foreground text-[11px]">
                      {recortar(e.nombre, 22)}
                    </text>
                  </g>
                )
              })}
              {!r.rack.visible && (
                <text x={r.x + 10} y={r.y + M.cabecera + 16} className="fill-muted-foreground text-[11px] italic">
                  Fuera de su ámbito
                </text>
              )}
            </g>
          )
        })}
      </svg>

      <div className="absolute bottom-3 left-3 flex gap-3 rounded-md border bg-background/90 px-2 py-1 text-xs text-muted-foreground">
        {(['fibra', 'cobre'] as const).map((m) => (
          <span key={m} className="flex items-center gap-1">
            <span className="inline-block h-0.5 w-4" style={{ background: COLOR_MEDIO[m] }} /> {m}
          </span>
        ))}
        <span>· Clic en un rack o un cable para ver su detalle</span>
      </div>

      {(rackElegido || enlaceElegido) && (
        <div className="absolute top-3 right-3 max-h-[calc(100%-1.5rem)] w-72 overflow-auto rounded-md border bg-background p-3 text-sm shadow-md">
          <div className="mb-2 flex items-start justify-between gap-2">
            <div>
              <p className="font-medium">{rackElegido ? rackElegido.rack.nombre : `${enlaceElegido!.tipo} ×${enlaceElegido!.cables}`}</p>
              <p className="text-xs text-muted-foreground">
                {rackElegido
                  ? `${rackElegido.piso.nombre} · ${rackElegido.rack.ambiente.nombre}`
                  : `${nombreRack(enlaceElegido!.a)} ↔ ${nombreRack(enlaceElegido!.b)}`}
              </p>
            </div>
            <Button variant="ghost" size="icon-sm" aria-label="Cerrar" onClick={() => setEleccion(null)}>
              <X />
            </Button>
          </div>
          {rackElegido && (
            <>
              {rackElegido.rack.ambiente.es_principal && <Badge className="mb-2 bg-amber-500 text-black">Rack principal (MDF)</Badge>}
              <p className="mt-1 mb-1 text-xs font-medium text-muted-foreground uppercase">Equipos montados</p>
              {rackElegido.rack.equipos.length === 0 && <p className="text-xs text-muted-foreground">Sin equipos montados.</p>}
              {rackElegido.rack.equipos.map((e) => (
                <p key={e.id} className="text-xs">
                  {e.posicion ? `U${e.posicion} · ` : ''}
                  <b>{e.nombre}</b> · {e.tipo}
                </p>
              ))}
              <p className="mt-2 mb-1 text-xs font-medium text-muted-foreground uppercase">Enlaces</p>
              {data.enlaces
                .filter((e) => e.a === rackElegido.rack.id || e.b === rackElegido.rack.id)
                .map((e) => (
                  <button
                    key={e.id}
                    type="button"
                    className="flex w-full items-center gap-2 rounded px-1 py-0.5 text-left text-xs hover:bg-muted"
                    onClick={() => setEleccion({ tipo: 'enlace', id: e.id })}
                  >
                    <span className="inline-block h-1 w-3 rounded" style={{ background: COLOR_MEDIO[e.medio] ?? '#64748b' }} />
                    {nombreRack(e.a === rackElegido.rack.id ? e.b : e.a)} · {e.tipo} ×{e.cables}
                  </button>
                ))}
              {data.externos
                .filter((e) => e.rack === rackElegido.rack.id)
                .map((e) => (
                  <p key={`${e.destino.nombre}-${e.tipo}`} className="text-xs">
                    ↗ {e.destino.nombre} · {e.tipo} ×{e.cables}
                  </p>
                ))}
              <Button size="sm" variant="outline" className="mt-3" onClick={() => alAbrirPiso(rackElegido.piso.id)}>
                Abrir su piso
              </Button>
            </>
          )}
          {enlaceElegido && (
            <ul className="grid gap-1">
              {enlaceElegido.detalle.map((c, i) => (
                <li key={i} className="rounded border p-1.5 text-xs">
                  {c.a} ↔ {c.b}
                </li>
              ))}
            </ul>
          )}
        </div>
      )}
    </div>
  )
}
