import { Fragment } from 'react'
import { Cable, CheckCircle2, TriangleAlert } from 'lucide-react'
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/componentes/ui/dialog'
import { iconoDeTipo } from '@/funcionalidades/catalogo/iconos'
import { TRAMOS, textoPuerto } from '@/funcionalidades/conexiones/tipos'
import { EnlaceFicha } from '@/funcionalidades/dispositivos/componentes/EnlaceFicha'
import { useRecorrido } from '../hooksRecorrido'

/** Color de cada medio, el mismo de los cables en los diagramas. */
const COLOR: Record<string, string> = { cobre: 'border-blue-500 text-blue-500', fibra: 'border-orange-500 text-orange-500' }

/** Recorrido de un enlace de punta a punta: equipo, cable, equipo… con el puerto por el que pasa (RF-21). */
export function DialogoRecorrido({ conexionId, alCerrar }: { conexionId: number | null; alCerrar: () => void }) {
  const { data: r, isPending, isError } = useRecorrido(conexionId)

  return (
    <Dialog open={conexionId !== null} onOpenChange={(abierto) => !abierto && alCerrar()}>
      <DialogContent className="sm:max-w-md">
        <DialogHeader>
          <DialogTitle>Recorrido del enlace</DialogTitle>
          <DialogDescription>
            {r
              ? `${r.elementos.length} equipos · ${r.cables.length} ${r.cables.length === 1 ? 'cable' : 'cables'}${r.longitud_total_m !== null ? ` · ${r.longitud_total_m} m en total` : ''}`
              : 'De un extremo al otro del cable.'}
          </DialogDescription>
        </DialogHeader>
        {isError ? (
          <p className="text-sm text-destructive">No se pudo obtener el recorrido.</p>
        ) : isPending || !r ? (
          <p className="text-sm text-muted-foreground">Cargando…</p>
        ) : (
          <div className="grid max-h-[65vh] grid-cols-[minmax(0,1fr)] gap-4 overflow-y-auto">
            <ol>
              {r.elementos.map((e, i) => {
                const Icono = iconoDeTipo(e.dispositivo.tipo.icono)
                const cable = r.cables[i]
                const puertos = [e.entrada, e.salida].flatMap((p) => (p ? [textoPuerto(p)] : []))
                return (
                  <Fragment key={`${e.dispositivo.id}-${i}`}>
                    <li className="flex items-center gap-3">
                      <span className="grid size-10 shrink-0 place-items-center rounded-xl border bg-muted">
                        <Icono className="size-5" aria-hidden />
                      </span>
                      <div className="min-w-0 flex-1 text-sm">
                        {e.dispositivo.visible ? (
                          <EnlaceFicha id={e.dispositivo.id} className="font-medium hover:underline">
                            {e.dispositivo.nombre}
                          </EnlaceFicha>
                        ) : (
                          <span className="italic">{e.dispositivo.nombre}</span>
                        )}
                        <p className="truncate text-xs text-muted-foreground" title={e.dispositivo.ubicacion ?? undefined}>
                          {[e.dispositivo.tipo.nombre, e.dispositivo.ubicacion].filter(Boolean).join(' · ')}
                        </p>
                      </div>
                      <span className="grid shrink-0 justify-items-end gap-1">
                        {puertos.map((p, j) => (
                          <span key={j} className="rounded-md bg-muted px-1.5 py-0.5 font-mono text-[11px]">
                            {p}
                          </span>
                        ))}
                      </span>
                    </li>
                    {cable && (
                      // La línea sale del centro del ícono, con el color del cable.
                      <li className={`my-1 ml-5 flex min-h-11 items-center gap-2 border-l-2 pl-8 text-xs ${COLOR[cable.medio] ?? 'border-slate-400 text-slate-400'}`}>
                        <Cable className="size-3.5 shrink-0" aria-hidden />
                        <span className="text-muted-foreground">
                          {[
                            [cable.tipo, cable.categoria].filter(Boolean).join(' '),
                            cable.tramo && TRAMOS[cable.tramo],
                            cable.longitud_m !== null && `${cable.longitud_m} m`,
                            cable.etiqueta,
                          ]
                            .filter(Boolean)
                            .join(' · ')}
                        </span>
                      </li>
                    )}
                  </Fragment>
                )
              })}
            </ol>
            <p className={`flex items-center gap-2 text-xs ${r.completo ? 'text-emerald-600 dark:text-emerald-400' : 'text-amber-600 dark:text-amber-400'}`}>
              {r.completo ? <CheckCircle2 className="size-4 shrink-0" aria-hidden /> : <TriangleAlert className="size-4 shrink-0" aria-hidden />}
              {r.completo ? 'Enlace completo entre los dos equipos.' : 'Incompleto: termina en un patch panel u otro elemento pasivo.'}
            </p>
          </div>
        )}
      </DialogContent>
    </Dialog>
  )
}
