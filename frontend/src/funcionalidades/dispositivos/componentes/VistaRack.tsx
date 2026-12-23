import { iconoDeTipo } from '@/funcionalidades/catalogo/iconos'
import type { EquipoMontado } from '../tipos'
import { EnlaceFicha } from './EnlaceFicha'

interface Props {
  capacidad: number
  equipos: EquipoMontado[]
  /** El equipo que se está moviendo: su lugar cuenta como libre. */
  excluirId?: number
  /** Lugar elegido, que se dibuja encima: rojo si no cabe o choca. */
  seleccion?: { posicion: number; unidades: number } | null
  /** Con esto, cada U libre se puede elegir como posición inferior. */
  alElegir?: (posicion: number) => void
}

/** Frente del rack, de la U más alta a la U1, con las posiciones ocupadas y libres (RF-06). */
export function VistaRack({ capacidad, equipos, excluirId, seleccion, alElegir }: Props) {
  const montados = equipos.filter((e) => e.id !== excluirId)
  const ocupadas = new Set(montados.flatMap((e) => Array.from({ length: e.unidades }, (_, i) => e.posicion + i)))
  const posiciones = Array.from({ length: capacidad }, (_, i) => capacidad - i)
  // Fila de la cuadrícula: la U más alta va arriba.
  const fila = (u: number) => capacidad - u + 1
  const bloque = (desde: number, unidades: number) => `${fila(desde + unidades - 1)} / span ${unidades}`

  const arriba = seleccion ? Math.min(seleccion.posicion + seleccion.unidades - 1, capacidad) : 0
  const choca =
    !!seleccion &&
    (seleccion.posicion + seleccion.unidades - 1 > capacidad ||
      Array.from({ length: seleccion.unidades }, (_, i) => seleccion.posicion + i).some((u) => ocupadas.has(u)))

  return (
    <div
      className="@container grid w-full max-w-md grid-cols-[2.5rem_1fr] gap-x-2 rounded-lg border bg-muted/40 p-2"
      style={{ gridTemplateRows: `repeat(${capacidad}, 1.5rem)` }}
    >
      {posiciones.map((u) => (
        <span key={`u${u}`} className="col-start-1 self-center text-right text-xs text-muted-foreground tabular-nums" style={{ gridRow: fila(u) }}>
          U{u}
        </span>
      ))}
      {posiciones
        .filter((u) => !ocupadas.has(u))
        .map((u) =>
          alElegir ? (
            <button
              key={u}
              type="button"
              onClick={() => alElegir(u)}
              className="col-start-2 m-px rounded-sm border border-dashed text-xs text-muted-foreground hover:bg-accent"
              style={{ gridRow: fila(u) }}
              aria-label={`Montar desde la U${u}`}
            >
              Libre
            </button>
          ) : (
            <div key={u} className="col-start-2 m-px rounded-sm border border-dashed" style={{ gridRow: fila(u) }} />
          ),
        )}
      {montados.map((e) => {
        const Icono = iconoDeTipo(e.icono)
        const texto = e.unidades === 1 ? `U${e.posicion}` : `U${e.posicion}–U${e.posicion + e.unidades - 1}`
        return (
          <EnlaceFicha
            key={e.id}
            id={e.id}
            title={`${e.nombre} · ${e.codigo_interno} · ${texto}`}
            className="col-start-2 m-px flex items-center gap-2 overflow-hidden rounded-sm border bg-card px-2 text-sm hover:bg-accent"
            style={{ gridRow: bloque(e.posicion, e.unidades) }}
          >
            <Icono className="size-4 shrink-0 text-muted-foreground" aria-hidden />
            <span className="truncate font-medium">{e.nombre}</span>
            <span className="ml-auto hidden shrink-0 text-xs text-muted-foreground @xs:inline">{e.codigo_interno}</span>
          </EnlaceFicha>
        )
      })}
      {seleccion && seleccion.posicion <= capacidad && (
        <div
          className={`pointer-events-none col-start-2 m-px rounded-sm border-2 ${choca ? 'border-destructive bg-destructive/15' : 'border-primary bg-primary/15'}`}
          style={{ gridRow: bloque(seleccion.posicion, arriba - seleccion.posicion + 1) }}
        />
      )}
    </div>
  )
}
