import { useState, type ReactNode } from 'react'
import { ArrowRight, MapPin } from 'lucide-react'
import { Paginacion } from '@/componentes/comunes/Paginacion'
import { Pildora, type TonoPildora } from '@/componentes/comunes/Pildora'
import { Button } from '@/componentes/ui/button'
import { iconoDeTipo, tonoDeTipo } from '@/funcionalidades/catalogo/iconos'
import { EnlaceFicha } from '@/funcionalidades/dispositivos/componentes/EnlaceFicha'
import type { Decision, EstadoFila, FilaEquipo, FilaLugar } from '../tipos'

const POR_PAGINA = 50

const ESTADOS: Record<EstadoFila, { texto: string; tono: TonoPildora }> = {
  nuevo: { texto: 'Nuevo', tono: 'verde' },
  existente: { texto: 'Ya existe', tono: 'gris' },
  conflicto: { texto: 'Ya existe', tono: 'ambar' },
  error: { texto: 'Por corregir', tono: 'rojo' },
}

const enPalabras = (valor: string | null) => valor?.replace(/^(\d{4})-(\d\d)-(\d\d)$/, '$3/$2/$1') ?? 'vacío'

interface Props {
  filas: (FilaEquipo | FilaLugar)[]
  decisiones?: Record<number, Decision>
  /** Sin él, la importación ya terminó. */
  alDecidir?: (fila: number, decision: Decision) => void
}

/** Las filas del archivo, cada una con lo que pasará con ella o lo que hay que corregir. */
export function FilasRevisadas({ filas, decisiones = {}, alDecidir }: Props) {
  const [pagina, setPagina] = useState(1)
  const visibles = filas.slice((pagina - 1) * POR_PAGINA, pagina * POR_PAGINA)

  return (
    <>
      <ul className="divide-y overflow-hidden rounded-xl border bg-card shadow-xs">
        {visibles.map((f) =>
          'equipo' in f ? (
            <Equipo key={`e${f.fila}`} fila={f} decision={decisiones[f.fila] ?? 'omitir'} alDecidir={alDecidir} />
          ) : (
            <Lugar key={`l${f.fila}`} fila={f} />
          ),
        )}
      </ul>
      {filas.length > POR_PAGINA && (
        <Paginacion pagina={pagina} ultima={Math.ceil(filas.length / POR_PAGINA)} total={filas.length} alCambiar={setPagina} />
      )}
    </>
  )
}

function Equipo({ fila: f, decision, alDecidir }: { fila: FilaEquipo; decision: Decision; alDecidir?: Props['alDecidir'] }) {
  const { equipo, dispositivo, cambios = [] } = f
  const Icono = iconoDeTipo(equipo.icono ?? '')
  const tono = tonoDeTipo(equipo.icono ?? '')
  // «Cisco Cisco ISR 4331»: algunos modelos ya llevan su marca en el nombre.
  const modelo = equipo.modelo?.replace(/^(\S+) (?=\1 )/i, '') ?? null
  const nombre = dispositivo?.nombre ?? equipo.nombre ?? modelo ?? equipo.tipo ?? 'Equipo sin datos'
  const detalle = [nombre === modelo ? equipo.tipo : modelo, dispositivo?.codigo_interno !== nombre && dispositivo?.codigo_interno, equipo.codigo_patrimonial]
  const terminado = !alDecidir

  return (
    <li className="flex gap-3 p-3">
      <span className={`flex size-9 shrink-0 items-center justify-center rounded-lg border ${tono.fondo}`}>
        <Icono className={`size-5 ${tono.icono}`} aria-hidden />
      </span>
      <div className="min-w-0 flex-1">
        <Encabezado fila={f} hoja="Dispositivos" estado={terminado && f.decision === 'actualizar' ? { texto: 'Actualizado', tono: 'azul' } : undefined}>
          {dispositivo ? (
            <EnlaceFicha id={dispositivo.id} className="rounded-sm font-medium outline-none hover:text-primary hover:underline focus-visible:ring-3 focus-visible:ring-ring/50">
              {nombre}
            </EnlaceFicha>
          ) : (
            <span className="font-medium">{nombre}</span>
          )}
        </Encabezado>
        <p className="text-xs break-words text-muted-foreground">
          {[...detalle, f.estado === 'conflicto' ? (dispositivo?.ubicacion ?? 'Por ubicar') : (equipo.ubicacion ?? 'Por ubicar, en almacén')].filter(Boolean).join(' · ')}
        </p>
        <Correcciones fila={f} />
        {f.estado === 'conflicto' && !terminado && cambios.length === 0 && (
          <p className="mt-1.5 text-sm text-muted-foreground">{f.mensajes[0].includes('dado de baja') ? 'Está dado de baja: no se modifica.' : 'El archivo no trae datos distintos: no cambia nada.'}</p>
        )}
        {cambios.length > 0 && (!terminado || f.decision === 'actualizar') && (
          <div className="mt-2 flex flex-wrap items-center justify-between gap-3">
            <dl className="grid gap-1 text-sm">
              {cambios.map((c) => (
                <div key={c.columna} className="flex flex-wrap items-center gap-x-2">
                  <dt className="text-muted-foreground">{c.columna}:</dt>
                  <dd className="flex min-w-0 flex-wrap items-center gap-x-2">
                    <span className={decision === 'actualizar' || terminado ? 'text-muted-foreground line-through' : 'font-medium'}>{enPalabras(c.antes)}</span>
                    <ArrowRight className="size-3.5 text-muted-foreground" aria-label="pasa a" />
                    <span className={decision === 'actualizar' || terminado ? 'font-medium' : 'text-muted-foreground'}>{enPalabras(c.despues)}</span>
                  </dd>
                </div>
              ))}
            </dl>
            {alDecidir && (
              <div role="group" aria-label={`Qué hacer con ${nombre}`} className="flex rounded-lg border p-0.5">
                {(['omitir', 'actualizar'] as const).map((d) => (
                  <Button key={d} size="sm" variant={decision === d ? 'default' : 'ghost'} aria-pressed={decision === d} onClick={() => alDecidir(f.fila, d)}>
                    {d === 'omitir' ? 'Mantener' : 'Actualizar'}
                  </Button>
                ))}
              </div>
            )}
          </div>
        )}
      </div>
    </li>
  )
}

function Lugar({ fila: f }: { fila: FilaLugar }) {
  return (
    <li className="flex gap-3 p-3">
      <span className="flex size-9 shrink-0 items-center justify-center rounded-lg border bg-muted/50">
        <MapPin className="size-5 text-muted-foreground" aria-hidden />
      </span>
      <div className="min-w-0 flex-1">
        <Encabezado fila={f} hoja="Estructura">
          <span className="font-medium">{f.lugar.nombre ?? 'Ambiente sin nombre'}</span>
        </Encabezado>
        <p className="text-xs break-words text-muted-foreground">
          {[f.lugar.dentro_de, f.estado === 'nuevo' && f.mensajes[0]].filter(Boolean).join(' · ')}
        </p>
        <Correcciones fila={f} />
      </div>
    </li>
  )
}

function Encabezado({ fila, hoja, estado = ESTADOS[fila.estado], children }: { fila: FilaEquipo | FilaLugar; hoja: string; estado?: { texto: string; tono: TonoPildora }; children: ReactNode }) {
  return (
    <div className="flex flex-wrap items-center gap-x-2.5 gap-y-1 text-sm">
      {children}
      <Pildora tono={estado.tono}>{estado.texto}</Pildora>
      <span className="ml-auto text-xs text-muted-foreground">
        {hoja}, fila {fila.fila}
      </span>
    </div>
  )
}

function Correcciones({ fila }: { fila: FilaEquipo | FilaLugar }) {
  if (!fila.correcciones) return null
  return (
    <ul className="mt-2 grid gap-1 text-sm">
      {fila.correcciones.map((c) => (
        <li key={c.texto} className="flex flex-wrap items-baseline gap-x-2 gap-y-1">
          <span className="rounded bg-red-500/10 px-1.5 py-0.5 text-xs font-medium text-red-700 dark:text-red-300">{c.columna}</span>
          <span className="min-w-0 break-words">{c.texto}</span>
        </li>
      ))}
    </ul>
  )
}
