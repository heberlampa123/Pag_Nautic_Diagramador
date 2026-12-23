import { useState } from 'react'
import { createPortal } from 'react-dom'
import { ArrowDownUp, Check, CircleAlert, Globe, Lightbulb, RotateCcw, Search, X } from 'lucide-react'
import { Button } from '@/componentes/ui/button'
import { Input } from '@/componentes/ui/input'
import { iconoDeTipo, tonoDeTipo } from '@/funcionalidades/catalogo/iconos'
import { EnlaceFicha } from '@/funcionalidades/dispositivos/componentes/EnlaceFicha'
import { useDiferido } from '@/hooks/useDiferido'
import { cn } from '@/lib/utils'
import { useDestinosPing } from '../hooks'
import { COLUMNA_TOPOLOGIA, type Prueba } from '../prueba'
import type { ExtremoPrueba, PasoPing, ResultadoPing } from '../tipos'

/**
 * Prueba de conexión: se elige desde qué equipo y hacia dónde (clic en el diagrama, por nombre o IP, o internet)
 * y se dice en palabras simples si se comunican y, si no, dónde se corta y cómo arreglarlo.
 */
export function PanelPrueba({ prueba, alCerrar }: { prueba: Prueba; alCerrar: () => void }) {
  const { origen, destino, rack, resultado: r } = prueba
  const falta = !origen ? 'origen' : !destino ? 'destino' : null
  const columna = document.getElementById(COLUMNA_TOPOLOGIA)
  if (!columna) return null
  return createPortal(
    <section data-prueba aria-label="Probar conexión" className="grid grid-cols-[minmax(0,1fr)] gap-3 text-sm">
      <header className="flex items-start justify-between gap-2">
        <div>
          <h2 className="text-base font-semibold">Probar conexión</h2>
          <p className="text-xs text-muted-foreground">Vea si dos equipos se comunican.</p>
        </div>
        <Button variant="ghost" size="icon-sm" aria-label="Cerrar" onClick={alCerrar}>
          <X />
        </Button>
      </header>

      <div className="relative grid grid-cols-[minmax(0,1fr)] gap-1.5">
        <Extremo titulo="Desde" extremo={origen} activo={falta === 'origen'} alQuitar={() => prueba.quitar('origen')} />
        <Extremo titulo="Hacia" extremo={destino} activo={falta === 'destino'} alQuitar={() => prueba.quitar('destino')} />
        {origen && destino?.id && (
          <Button
            variant="outline"
            size="icon-sm"
            className="absolute top-1/2 right-10 -translate-y-1/2 rounded-full bg-background"
            title="Probar al revés"
            aria-label="Probar al revés"
            onClick={prueba.invertir}
          >
            <ArrowDownUp />
          </Button>
        )}
      </div>

      {rack ? (
        <div className="grid gap-1">
          <p className="text-xs text-muted-foreground">Elija un equipo de {rack.nombre}:</p>
          {rack.equipos.map((e) => (
            <Opcion key={e.id} icono={e.icono} nombre={e.nombre} detalle={e.detalle} alElegir={() => prueba.elegir(e)} />
          ))}
        </div>
      ) : (
        falta && <Buscador key={falta} falta={falta} prueba={prueba} />
      )}

      {!falta && prueba.error && <p className="text-destructive">{prueba.error}</p>}
      {!falta && !r && !prueba.error && <p className="text-muted-foreground">Probando…</p>}
      {!falta && r && <Resultado r={r} alRepetir={prueba.repetir} alLimpiar={prueba.limpiar} />}

      <p className="border-t pt-2 text-[11px] leading-snug text-muted-foreground">
        Se calcula con los cables e IP registrados aquí. No envía nada a los equipos reales.
      </p>
    </section>,
    columna,
  )
}

function Extremo({ titulo, extremo, activo, alQuitar }: { titulo: string; extremo: ExtremoPrueba | null; activo: boolean; alQuitar: () => void }) {
  const Icono = !extremo ? null : extremo.icono ? iconoDeTipo(extremo.icono) : Globe
  return (
    <div className={cn('flex min-h-12 items-center gap-2 rounded-lg border px-2.5 py-1.5', activo && 'border-primary bg-primary/5 ring-1 ring-primary', !extremo && !activo && 'border-dashed')}>
      <span className="w-10 shrink-0 text-xs text-muted-foreground">{titulo}</span>
      {extremo && Icono ? (
        <>
          <Icono className={cn('size-5 shrink-0', extremo.icono ? tonoDeTipo(extremo.icono).icono : 'text-primary')} aria-hidden />
          <span className="min-w-0 flex-1 truncate font-medium" title={extremo.nombre}>
            {extremo.nombre}
          </span>
          <Button variant="ghost" size="icon-sm" aria-label={`Cambiar «${titulo}»`} title="Cambiar" onClick={alQuitar}>
            <X />
          </Button>
        </>
      ) : (
        <span className={activo ? 'font-medium text-primary' : 'text-muted-foreground'}>{activo ? 'Haga clic en un equipo' : 'Después, el otro equipo'}</span>
      )}
    </div>
  )
}

function Buscador({ falta, prueba }: { falta: 'origen' | 'destino'; prueba: Prueba }) {
  const [buscar, setBuscar] = useState('')
  const termino = useDiferido(buscar.trim())
  const { data, isPending } = useDestinosPing(termino)
  const opciones = (data ?? []).filter((d) => d.id !== prueba.origen?.id)
  return (
    <div className="grid grid-cols-[minmax(0,1fr)] gap-1.5">
      <div className="relative">
        <Search className="absolute top-2.5 left-2 size-4 text-muted-foreground" aria-hidden />
        <Input className="pl-7" placeholder="O búsquelo por nombre o IP" aria-label="Buscar equipo por nombre o IP" value={buscar} onChange={(e) => setBuscar(e.target.value)} />
      </div>
      {termino.length >= 2 &&
        (opciones.length ? (
          opciones.map((d) => (
            <Opcion key={d.id} icono={d.icono} nombre={d.nombre} detalle={[d.ip, d.lugar].filter(Boolean).join(' · ')} alElegir={() => prueba.elegir(d)} />
          ))
        ) : (
          <p className="px-1 text-xs text-muted-foreground">{isPending ? 'Buscando…' : 'Ningún equipo con ese nombre o IP.'}</p>
        ))}
      {falta === 'destino' && termino.length < 2 && (
        <Opcion icono={null} nombre="Internet" detalle="Ver si puede salir a internet" alElegir={() => prueba.elegir({ id: null, nombre: 'Internet', icono: null })} />
      )}
    </div>
  )
}

function Opcion({ icono, nombre, detalle, alElegir }: { icono: string | null; nombre: string; detalle?: string | null; alElegir: () => void }) {
  const Icono = icono ? iconoDeTipo(icono) : Globe
  return (
    <button
      type="button"
      onClick={alElegir}
      className="flex w-full cursor-pointer items-center gap-2 rounded-lg border bg-card px-2.5 py-1.5 text-left transition-colors hover:border-primary/60 hover:bg-primary/5"
    >
      <Icono className={cn('size-5 shrink-0', icono ? tonoDeTipo(icono).icono : 'text-primary')} aria-hidden />
      <span className="min-w-0">
        <span className="block truncate font-medium">{nombre}</span>
        {detalle && <span className="block truncate text-xs text-muted-foreground">{detalle}</span>}
      </span>
    </button>
  )
}

function Resultado({ r, alRepetir, alLimpiar }: { r: ResultadoPing; alRepetir: () => void; alLimpiar: () => void }) {
  const pisos = [...new Map(r.camino.flatMap((c) => (c.piso ? [[c.piso.id, c.piso.nombre] as const] : []))).values()]
  return (
    <div className="grid gap-3" aria-live="polite">
      <div
        className={cn(
          'flex gap-2.5 rounded-xl border p-3',
          r.llega
            ? 'border-emerald-500/40 bg-emerald-500/10 text-emerald-900 dark:text-emerald-100'
            : 'border-red-500/40 bg-red-500/10 text-red-900 dark:text-red-100',
        )}
      >
        <span className={cn('flex size-8 shrink-0 items-center justify-center rounded-full text-white', r.llega ? 'bg-emerald-600' : 'bg-red-600')}>
          {r.llega ? <Check className="size-5" aria-hidden /> : <X className="size-5" aria-hidden />}
        </span>
        <div className="min-w-0">
          <p className="text-base leading-8 font-semibold">{r.llega ? 'Sí hay conexión' : 'No hay conexión'}</p>
          <p className="break-words">{r.resumen}</p>
        </div>
      </div>

      {r.solucion && (
        <div className="grid gap-2 rounded-xl border bg-card p-3">
          <p className="flex items-center gap-1.5 font-semibold">
            <Lightbulb className="size-4 text-amber-500" aria-hidden /> Qué puede hacer
          </p>
          <p className="break-words">{r.solucion}</p>
          {r.arreglar && (
            <Button size="sm" className="justify-self-start" nativeButton={false} render={<EnlaceFicha id={r.arreglar.id} />}>
              <span className="max-w-60 truncate">Abrir {r.arreglar.nombre}</span>
            </Button>
          )}
        </div>
      )}

      <div>
        <h3 className="mb-1.5 font-semibold">Paso a paso</h3>
        <ol className="grid gap-2">
          {r.pasos.map((p, i) => (
            <Paso key={i} paso={p} />
          ))}
        </ol>
      </div>

      {r.camino.length > 1 && (
        <details>
          <summary className="cursor-pointer text-muted-foreground">
            Puertos por los que pasa{pisos.length > 1 ? ` · ${pisos.join(' y ')}` : ''}
          </summary>
          <ol className="mt-1.5 grid gap-1 border-l-2 pl-3">
            {r.camino.map((c, i) => (
              <li key={i}>
                <span className="font-medium break-words">{c.nombre}</span>
                <span className="block text-xs text-muted-foreground">
                  {[c.entra && `entra por ${c.entra}`, c.sale && `sale por ${c.sale}`, pisos.length > 1 && c.piso?.nombre].filter(Boolean).join(' · ')}
                </span>
              </li>
            ))}
          </ol>
        </details>
      )}

      <div className="flex flex-wrap gap-2">
        <Button size="sm" variant="outline" onClick={alRepetir}>
          <RotateCcw /> Ver de nuevo
        </Button>
        <Button size="sm" variant="outline" onClick={alLimpiar}>
          Otra prueba
        </Button>
      </div>
    </div>
  )
}

const ESTILO_PASO = {
  bien: { icono: Check, clase: 'bg-emerald-500/15 text-emerald-700 dark:text-emerald-300' },
  aviso: { icono: CircleAlert, clase: 'bg-amber-500/15 text-amber-700 dark:text-amber-300' },
  mal: { icono: X, clase: 'bg-red-600 text-white' },
}

function Paso({ paso }: { paso: PasoPing }) {
  const { icono: Icono, clase } = ESTILO_PASO[paso.estado]
  return (
    <li className="flex gap-2">
      <span className={cn('mt-0.5 flex size-5 shrink-0 items-center justify-center rounded-full', clase)}>
        <Icono className="size-3.5" aria-hidden />
      </span>
      <span className={cn('min-w-0 break-words', paso.estado === 'mal' && 'font-medium')}>
        {paso.texto}
        {paso.detalle && <span className="block text-xs text-muted-foreground">{paso.detalle}</span>}
      </span>
    </li>
  )
}
