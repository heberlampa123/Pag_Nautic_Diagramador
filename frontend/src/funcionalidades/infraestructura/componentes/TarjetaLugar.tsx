import type { ReactNode } from 'react'
import { ArrowRight, Building2, MapPin } from 'lucide-react'
import { Link } from 'react-router-dom'
import { Badge } from '@/componentes/ui/badge'
import { Button } from '@/componentes/ui/button'
import { usePaleta, type Paleta } from '@/funcionalidades/mapa/vista'
import { useLugares } from '../hooks'
import type { Lugar } from '../tipos'

const SUELO = 104
const ALTO_PISO = 13

/** Edificio de frente, con tantas filas de ventanas como pisos (hasta seis). */
function Fachada({ x, ancho, pisos, p }: { x: number; ancho: number; pisos: number; p: Paleta }) {
  const filas = Math.min(Math.max(pisos, 1), 6)
  const alto = filas * ALTO_PISO + 8
  const y = SUELO - alto
  const columnas = Math.floor((ancho - 8) / 14)
  const margen = (ancho - columnas * 14 + 5) / 2
  return (
    <g>
      <rect x={x - 3} y={y - 5} width={ancho + 6} height={5} fill={p.techo} stroke={p.borde} strokeWidth={0.8} />
      <rect x={x} y={y} width={ancho} height={alto} fill={p.frente} stroke={p.borde} strokeWidth={0.8} />
      {Array.from({ length: filas }, (_, f) =>
        Array.from({ length: columnas }, (_, c) => {
          const puerta = f === filas - 1 && c === Math.floor(columnas / 2)
          return (
            <rect
              key={`${f}-${c}`}
              x={x + margen + c * 14}
              y={y + 5 + f * ALTO_PISO}
              width={9}
              height={puerta ? SUELO - (y + 5 + f * ALTO_PISO) : 7}
              fill={puerta ? p.puerta : p.vidrio}
              stroke={p.marco}
              strokeWidth={0.5}
            />
          )
        }),
      )}
    </g>
  )
}

/** Dibujo de la tarjeta: los edificios de la sede (hasta cuatro) o el edificio con sus pisos; sin ellos, el terreno vacío. */
function Dibujo({ lugar }: { lugar: Lugar }) {
  const p = usePaleta()
  const cantidad = lugar.hijos_count ?? 0
  const alturas = [3, 5, 2, 4].slice(0, cantidad)
  const inicio = 160 - (alturas.length * 66 - 12) / 2
  return (
    <svg viewBox="0 0 320 116" className="block w-full" aria-hidden style={{ background: p.fondo }}>
      <rect x={0} y={SUELO} width={320} height={12} fill={p.losa} />
      {cantidad === 0 ? (
        <rect x={115} y={52} width={90} height={52} fill="none" stroke={p.borde} strokeDasharray="4 4" />
      ) : lugar.nivel === 'sede' ? (
        alturas.map((pisos, i) => <Fachada key={i} x={inicio + i * 66} ancho={54} pisos={pisos} p={p} />)
      ) : (
        <Fachada x={95} ancho={130} pisos={cantidad} p={p} />
      )}
    </svg>
  )
}

/** Accesos directos a los edificios de una sede, para entrar en un solo paso. */
function EdificiosDeSede({ sedeId }: { sedeId: number }) {
  const { data } = useLugares({ nivel: 'sede', id: sedeId }, false)
  if (!data?.length) return null
  return (
    <div className="grid gap-1.5">
      <p className="text-xs text-muted-foreground">Ir directo a un edificio</p>
      <div className="flex flex-wrap gap-1.5">
        {data.map((e) => (
          <Button
            key={e.id}
            variant="secondary"
            size="sm"
            className="relative z-10 max-w-full"
            nativeButton={false}
            render={<Link to={`/infraestructura/edificio/${e.id}`} />}
          >
            <Building2 /> <span className="truncate">{e.nombre}</span>
          </Button>
        ))}
      </div>
    </div>
  )
}

/** Sede o edificio en una tarjeta: se entra presionando cualquier parte de ella. */
export function TarjetaLugar({ lugar: l, acciones }: { lugar: Lugar; acciones: ReactNode }) {
  const cantidad = l.hijos_count ?? 0
  const esSede = l.nivel === 'sede'
  const ruta = `/infraestructura/${l.nivel}/${l.id}`
  const contenido = esSede ? `${cantidad} ${cantidad === 1 ? 'edificio' : 'edificios'}` : `${cantidad} ${cantidad === 1 ? 'piso' : 'pisos'}`
  return (
    <article
      className={`group relative flex flex-col overflow-hidden rounded-xl border bg-card shadow-xs transition-all focus-within:border-primary/60 hover:border-primary/60 hover:shadow-md ${
        l.dado_de_baja ? 'opacity-70' : ''
      }`}
    >
      {/* Toda la tarjeta entra al lugar; los botones quedan por encima de este enlace. */}
      <Link
        to={ruta}
        className="absolute inset-0 rounded-xl outline-none focus-visible:ring-3 focus-visible:ring-ring/50 focus-visible:ring-inset"
        aria-label={`${esSede ? 'Entrar a la sede' : 'Abrir el edificio'} ${l.nombre}`}
      />
      <Dibujo lugar={l} />
      <div className="flex flex-1 flex-col gap-3 p-4">
        <div>
          <div className="flex items-start justify-between gap-2">
            <h3 className="text-base leading-snug font-semibold break-words transition-colors group-hover:text-primary">
              {l.nombre}
              <ArrowRight className="ml-1.5 inline size-4 text-primary transition-transform group-hover:translate-x-1" aria-hidden />
            </h3>
            {l.dado_de_baja ? <Badge variant="outline">Dado de baja</Badge> : <Badge variant="secondary">{contenido}</Badge>}
          </div>
          <p className="mt-0.5 flex items-start gap-1 text-xs text-muted-foreground">
            {l.direccion && <MapPin className="mt-px size-3.5 shrink-0" aria-hidden />}
            {[l.direccion, l.codigo && `Código ${l.codigo}`].filter(Boolean).join(' · ')}
          </p>
        </div>
        {esSede && !l.dado_de_baja && cantidad > 0 && <EdificiosDeSede sedeId={l.id} />}
        <div className="pointer-events-none relative z-10 -mx-2 mt-auto flex justify-between empty:hidden *:pointer-events-auto">{acciones}</div>
      </div>
    </article>
  )
}
