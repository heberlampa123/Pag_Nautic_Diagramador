import { CircleDot, History } from 'lucide-react'
import { TarjetaPanel } from '@/componentes/comunes/TarjetaPanel'
import { formatearFecha } from '@/lib/fechas'
import { useEventos } from '../hooks'
import { EVENTOS } from '../eventos'
import type { Evento } from '../tipos'

/** «Diciembre de 2026» */
function mes(iso: string) {
  const texto = new Date(iso).toLocaleDateString('es-BO', { month: 'long', year: 'numeric' })
  return texto.charAt(0).toUpperCase() + texto.slice(1)
}

/** Movimientos seguidos del mismo mes, en el orden en que llegan. */
function porMes(eventos: Evento[]) {
  const grupos: { mes: string; eventos: Evento[] }[] = []
  for (const e of eventos) {
    const m = mes(e.ocurrido_en)
    const ultimo = grupos.at(-1)
    if (ultimo?.mes === m) ultimo.eventos.push(e)
    else grupos.push({ mes: m, eventos: [e] })
  }
  return grupos
}

export function Historial({ dispositivoId }: { dispositivoId: number }) {
  const { data, isPending, isError } = useEventos(dispositivoId)

  return (
    <TarjetaPanel titulo="Movimientos" icono={History}>
      {isPending && <p className="text-muted-foreground">Cargando…</p>}
      {isError && <p className="text-destructive">No se pudo cargar el historial.</p>}
      {data?.length === 0 && <p className="text-muted-foreground">Sin movimientos registrados.</p>}
      <div className="grid gap-4">
        {porMes(data ?? []).map((g) => (
          <section key={g.eventos[0].id}>
            <h4 className="mb-2 text-xs font-medium text-muted-foreground">{g.mes}</h4>
            <ol className="grid gap-3">
              {g.eventos.map((e) => {
                const Icono = EVENTOS[e.tipo_evento]?.icono ?? CircleDot
                return (
                  <li key={e.id} className="flex gap-2.5">
                    <span className="flex size-7 shrink-0 items-center justify-center rounded-full bg-muted text-muted-foreground">
                      <Icono className="size-3.5" aria-hidden />
                    </span>
                    <div className="min-w-0 break-words">
                      <p className="leading-snug">{e.descripcion}</p>
                      {e.motivo && <p className="text-xs">Motivo: {e.motivo}</p>}
                      <p className="text-xs text-muted-foreground">
                        {formatearFecha(e.ocurrido_en)} · {e.realizado_por ?? 'Sistema'}
                      </p>
                    </div>
                  </li>
                )
              })}
            </ol>
          </section>
        ))}
      </div>
    </TarjetaPanel>
  )
}
