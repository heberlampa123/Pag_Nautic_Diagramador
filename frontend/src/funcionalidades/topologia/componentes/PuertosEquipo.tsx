import { useState } from 'react'
import { Tag } from 'lucide-react'
import { Button } from '@/componentes/ui/button'
import { useConexiones, usePuertosDisponibles } from '@/funcionalidades/conexiones/hooks'
import { AYUDA_FUNCION, ESTILO_FUNCION, rotulosFuncion } from '@/funcionalidades/conexiones/funcionPuerto'
import { textoPuerto, type Conexion, type PuertoDisponible } from '@/funcionalidades/conexiones/tipos'
import { DialogoVlanPuerto, type PuertoConVlan } from '@/funcionalidades/vlans/componentes/DialogoVlanPuerto'
import { EtiquetaVlan } from '@/funcionalidades/vlans/componentes/EtiquetaVlan'

type Estado = 'ocupado' | 'libre' | 'inhabilitado'

const RELLENO: Record<Estado, string> = {
  ocupado: 'fill-green-500',
  libre: 'fill-slate-800 dark:fill-slate-950',
  inhabilitado: 'fill-red-500',
}
const PUNTO: Record<Estado, string> = { ocupado: 'bg-green-600', libre: 'bg-slate-400', inhabilitado: 'bg-red-500' }

/** Equipos cuyo frente lleva los puertos en dos filas, en bloques de 12 (como un switch real). */
const DOS_FILAS = new Set(['switch', 'patch_panel', 'odf'])

const P = { ancho: 16, alto: 13, hueco: 3, fila: 7, bloque: 12, margen: 10, rotulo: 30, sfp: { ancho: 18, alto: 9 } }

interface Ubicado {
  puerto: PuertoDisponible
  x: number
  y: number
  arriba: boolean
  sfp: boolean
}

/**
 * Coloca los puertos como están en el frente del equipo: en switches y paneles, impares arriba y
 * pares abajo, en bloques de 12, y los de fibra (SFP) aparte a la derecha; en los demás, en una fila.
 * Más de 24 puertos de cobre pasan a otra hilera, para que entren en el panel.
 */
function ubicar(puertos: PuertoDisponible[], icono: string) {
  // En un router el WAN va primero y separado de los LAN, como en su frente.
  const cobre = puertos.filter((p) => p.medio !== 'fibra').sort((a, b) => Number(b.funcion === 'wan') - Number(a.funcion === 'wan'))
  const separado = cobre[0]?.funcion === 'wan' ? 10 : 0
  const fibra = puertos.filter((p) => p.medio === 'fibra')
  const dosFilas = DOS_FILAS.has(icono) && puertos.length > 2
  const ubicados: Ubicado[] = []
  const altoHilera = dosFilas ? 2 * P.alto + P.fila + 14 : P.alto + 14
  const paso = P.ancho + P.hueco
  let anchoCobre = 0

  cobre.forEach((puerto, i) => {
    const porHilera = dosFilas ? 24 : 16
    const hilera = Math.floor(i / porHilera)
    const j = i % porHilera
    const columna = dosFilas ? j >> 1 : j
    const bloque = Math.floor(columna / (dosFilas ? P.bloque / 2 : 8))
    const x = P.rotulo + columna * paso + bloque * 8 + (i > 0 ? separado : 0)
    const arriba = !dosFilas || j % 2 === 0
    ubicados.push({ puerto, x, y: 12 + hilera * altoHilera + (arriba ? 0 : P.alto + P.fila), arriba, sfp: false })
    anchoCobre = Math.max(anchoCobre, x + P.ancho)
  })
  const inicioFibra = (cobre.length ? anchoCobre + 14 : P.rotulo) as number
  fibra.forEach((puerto, i) => {
    const columna = dosFilas ? i >> 1 : i
    const arriba = !dosFilas || i % 2 === 0
    ubicados.push({ puerto, x: inicioFibra + columna * (P.sfp.ancho + P.hueco), y: 14 + (arriba ? 0 : P.alto + P.fila), arriba, sfp: true })
  })
  const ancho = Math.max(...ubicados.map((u) => u.x + (u.sfp ? P.sfp.ancho : P.ancho)), 120) + P.margen
  const alto = Math.max(...ubicados.map((u) => u.y + P.alto), 30) + 12
  return { ubicados, ancho, alto }
}

/** Frente del equipo con cada puerto en su posición y, debajo, a qué está conectado el puerto elegido. */
export function PuertosEquipo({ dispositivoId, nombre, icono }: { dispositivoId: number; nombre: string; icono: string }) {
  const puertos = usePuertosDisponibles(dispositivoId, null, null)
  const conexiones = useConexiones(dispositivoId, false)
  const [elegido, setElegido] = useState<number | null>(null)
  const [puertoVlan, setPuertoVlan] = useState<PuertoConVlan | null>(null)

  if (puertos.isPending) return <p className="mt-3 text-xs text-muted-foreground">Cargando puertos…</p>
  const lista = puertos.data?.puertos ?? []
  if (!lista.length) return <p className="mt-3 text-xs text-muted-foreground">Sin puertos físicos.</p>

  const porPuerto = new Map<number, Conexion[]>()
  for (const c of conexiones.data ?? []) porPuerto.set(c.propio.interfaz_id, [...(porPuerto.get(c.propio.interfaz_id) ?? []), c])
  const estado = (p: PuertoDisponible): Estado => (porPuerto.has(p.id) ? 'ocupado' : p.motivo === 'Inhabilitado' ? 'inhabilitado' : 'libre')
  const { ubicados, ancho, alto } = ubicar(lista, icono)
  const puerto = lista.find((p) => p.id === elegido)
  const rotulos = rotulosFuncion(lista)
  const esRouter = rotulos.size > 0

  return (
    <div className="mt-3">
      <p className="mb-1 text-xs font-medium">
        Puertos · {lista.filter((p) => porPuerto.has(p.id)).length} de {lista.length} ocupados
      </p>
      <svg viewBox={`0 0 ${ancho} ${alto}`} className="w-full" role="img" aria-label="Frente del equipo con sus puertos">
        <rect x={0.5} y={0.5} width={ancho - 1} height={alto - 1} rx={4} className="fill-slate-300 stroke-slate-500 dark:fill-slate-700 dark:stroke-slate-500" />
        <circle cx={10} cy={alto / 2 - 5} r={2.5} className="fill-green-500" />
        <circle cx={10} cy={alto / 2 + 5} r={2.5} className="fill-amber-400" />
        {ubicados.map(({ puerto: p, x, y, arriba, sfp }) => {
          const e = estado(p)
          const marcado = p.id === elegido
          const w = sfp ? P.sfp.ancho : P.ancho
          const h = sfp ? P.sfp.alto : P.alto
          const funcion = p.funcion ? ESTILO_FUNCION[p.funcion] : null
          const rotulo = p.funcion === 'wan' ? 'WAN' : p.funcion === 'lan' ? rotulos.get(p.id)!.replace('LAN', '') : (p.nombre.match(/(\d+)$/)?.[1] ?? '')
          return (
            <g key={p.id} className="cursor-pointer" onClick={() => setElegido(marcado ? null : p.id)}>
              <title>{`${rotulos.get(p.id) ? `${rotulos.get(p.id)} (${p.nombre})` : p.nombre} · ${p.medio} · ${e}`}</title>
              <rect
                x={x}
                y={y}
                width={w}
                height={h}
                rx={1.5}
                className={`${RELLENO[e]} ${marcado ? 'stroke-primary' : (funcion?.borde ?? 'stroke-slate-600 dark:stroke-slate-400')}`}
                strokeWidth={marcado ? 2 : funcion ? 1.6 : 0.8}
              />
              {/* Muesca del conector RJ45: arriba en la fila superior, abajo en la inferior. */}
              {!sfp && <rect x={x + 5} y={arriba ? y : y + h - 3} width={6} height={3} className="fill-slate-400 dark:fill-slate-500" />}
              <text
                x={x + w / 2}
                y={arriba ? y - 2 : y + h + 7}
                textAnchor="middle"
                fontSize={6}
                fontWeight={funcion ? 700 : 400}
                className={funcion?.texto ?? 'fill-slate-600 dark:fill-slate-300'}
              >
                {rotulo}
              </text>
            </g>
          )
        })}
      </svg>
      <div className="mt-1 flex flex-wrap gap-x-3 gap-y-0.5 text-[11px] text-muted-foreground">
        {(['ocupado', 'libre', 'inhabilitado'] as const).map((e) => (
          <span key={e} className="flex items-center gap-1">
            <span className={`size-2 rounded-sm ${PUNTO[e]}`} /> {e}
          </span>
        ))}
        {esRouter &&
          (['wan', 'lan'] as const).map((f) => (
            <span key={f} className="flex items-center gap-1" title={AYUDA_FUNCION[f]}>
              <span className={`size-2 rounded-sm border-2 ${ESTILO_FUNCION[f].bordeCss}`} /> {f.toUpperCase()}
            </span>
          ))}
      </div>
      {puerto ? (
        <div className="mt-2 rounded-md border p-2 text-xs">
          <p className="flex items-center gap-1.5 font-medium">
            {puerto.funcion && <span className={`rounded px-1 text-[10px] ${ESTILO_FUNCION[puerto.funcion].insignia}`}>{rotulos.get(puerto.id)}</span>}
            {puerto.nombre} <span className="font-normal text-muted-foreground">· {puerto.medio}</span>
          </p>
          {puerto.funcion && <p className="text-muted-foreground">{AYUDA_FUNCION[puerto.funcion]}</p>}
          {porPuerto.get(puerto.id)?.map((c) => (
            <p key={c.id}>
              {c.propio.cara !== 'unica' && `${c.propio.cara}: `}
              {c.otro.dispositivo.nombre} · {textoPuerto(c.otro)}
              <span className="text-muted-foreground">
                {' '}
                ({c.cable.tipo}
                {c.etiqueta && `, ${c.etiqueta}`})
              </span>
            </p>
          )) ?? <p className="text-muted-foreground">{estado(puerto) === 'inhabilitado' ? 'Inhabilitado' : 'Libre'}</p>}
          {(puerto.vlan || puerto.admite_vlan) && (
            <div className="mt-1.5 flex items-center justify-between gap-2 border-t pt-1.5">
              <EtiquetaVlan vlan={puerto.vlan} />
              {puertos.data?.puede_vlan && puerto.admite_vlan && (
                <Button
                  size="xs"
                  variant="outline"
                  onClick={() => setPuertoVlan({ dispositivo: { id: dispositivoId, nombre }, id: puerto.id, nombre: puerto.nombre, vlan: puerto.vlan })}
                >
                  <Tag /> {puerto.vlan ? 'Cambiar VLAN' : 'Asignar VLAN'}
                </Button>
              )}
            </div>
          )}
        </div>
      ) : (
        <p className="mt-2 text-xs text-muted-foreground">Clic en un puerto para ver a qué está conectado.</p>
      )}
      <DialogoVlanPuerto puerto={puertoVlan} alCerrar={() => setPuertoVlan(null)} />
    </div>
  )
}
