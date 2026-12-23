import type { MouseEvent as EventoRaton } from 'react'
import { toast } from 'sonner'
import type { TipoCable } from '@/funcionalidades/catalogo/tipos'
import { ESTILO_FUNCION, rotulosFuncion } from '@/funcionalidades/conexiones/funcionPuerto'
import { usePuertosDisponibles } from '@/funcionalidades/conexiones/hooks'
import { CARAS, type Cara, type PuertoDisponible } from '@/funcionalidades/conexiones/tipos'
import type { EquipoMontado } from '@/funcionalidades/dispositivos/tipos'
import { aspectoCable, textoSobre, type ColorPor } from '@/funcionalidades/vlans/colores'
import type { PuertoVisto } from './CablesRack'

/** Para conectar desde la vista: el cable en mano del panel izquierdo y qué hacer al hacer clic en un puerto. */
export interface CableadoRack {
  cable: TipoCable | null
  primero: { dispositivoId: number; interfaz: number } | null
  clicEnPuerto: (dispositivo: { id: number; nombre: string }, interfaz: number, cara: Cara | null, texto: string, e: EventoRaton) => void
  /** Pasivo con dos caras libres: se elige la cara en la lista de puertos. */
  clicEnEquipo: (dispositivo: { id: number; nombre: string }, e: EventoRaton) => boolean
  /** Con el puerto de origen elegido: terminar el cable en otro piso. */
  alOtroPiso?: () => void
}

type Familia = 'red' | 'pasivo' | 'otro'
const DE_RED = new Set(['switch', 'router', 'firewall', 'access_point'])
const PASIVOS = new Set(['patch_panel', 'odf', 'punto_red'])
export const familiaDe = (icono: string): Familia => (DE_RED.has(icono) ? 'red' : PASIVOS.has(icono) ? 'pasivo' : 'otro')

/** Carcasa del equipo, oscura en los dos temas: metálica con luces, o negra y lisa si no lleva corriente. */
export const FRENTE: Record<Familia, string> = {
  red: 'border-slate-950 bg-gradient-to-b from-slate-700 to-slate-900 text-white',
  pasivo: 'border-black bg-zinc-900 text-white',
  otro: 'border-slate-950 bg-gradient-to-b from-zinc-700 to-zinc-900 text-white',
}

/** Uno en cada extremo, donde el equipo se sujeta al rack. */
export function Tornillos() {
  return ['left-1', 'right-1'].map((lado) => (
    <span key={lado} className={`absolute top-1/2 size-2.5 -translate-y-1/2 rounded-full bg-slate-400/70 ring-1 ring-black/40 ${lado}`} aria-hidden />
  ))
}

/** Ventilación del frente de servidores y otros equipos. */
export function Rejilla() {
  return <span className="mb-0.5 h-6 min-w-10 flex-1 rounded-[2px] bg-[radial-gradient(circle,rgb(0_0_0/0.7)_1.5px,transparent_1.6px)] bg-[length:6px_6px]" aria-hidden />
}

/** Número del puerto para rotularlo (Gi0/12 → 12). */
const numero = (p: PuertoDisponible, i: number) => p.nombre.match(/(\d+)$/)?.[1] ?? String(i + 1)

/** Switches y paneles: impares arriba y pares abajo, en bloques de 12, como el frente real. */
const DOS_FILAS = new Set(['switch', 'patch_panel', 'odf', 'router'])

/**
 * Puertos numerados del frente. Con cable: luz verde o, en un pasivo, que no tiene luces, el conector puesto con el
 * color del cable. La fibra va aparte, con borde naranja. Con un cable en la mano, los que lo aceptan se ven celestes.
 */
export function Puertos({
  equipo,
  cableado,
  colorPor,
  visto,
  alVer,
  alApuntar,
}: {
  equipo: Pick<EquipoMontado, 'id' | 'nombre' | 'icono'>
  cableado: CableadoRack
  colorPor: ColorPor
  visto: PuertoVisto | null
  alVer: (v: PuertoVisto) => void
  alApuntar: (v: PuertoVisto | null) => void
}) {
  const { cable, primero } = cableado
  const { data, isPending } = usePuertosDisponibles(equipo.id, cable?.id ?? null, null)
  const puertos = data?.puertos ?? []
  if (isPending) return <p className="mt-1 text-[10px] text-slate-400">Cargando puertos…</p>
  if (!puertos.length) return <p className="mt-1 text-[10px] text-slate-400">Sin puertos.</p>
  const dispositivo = { id: equipo.id, nombre: equipo.nombre }
  const ver = (p: PuertoDisponible): PuertoVisto => ({ equipo: equipo.nombre, equipoId: equipo.id, puerto: p, puedeVlan: !!data?.puede_vlan })
  const clic = (p: PuertoDisponible, e: EventoRaton) => {
    e.stopPropagation()
    if (!cable) {
      if (p.conexiones.length) alVer(ver(p))
      else toast.info('Puerto libre. Para conectarlo, tome un cable en la pestaña Cables del panel izquierdo.')
      return
    }
    if (!p.disponible) {
      toast.error(`${p.nombre}: ${p.motivo ?? 'no disponible'}.`)
      return
    }
    // Pasivo con dos caras libres y sin propuesta: se elige la cara en la lista de puertos.
    if (p.tiene_caras && p.caras_libres.length > 1 && !p.cara_propuesta) {
      cableado.clicEnEquipo(dispositivo, e)
      return
    }
    const cara = p.cara_propuesta
    cableado.clicEnPuerto(dispositivo, p.id, cara, cara && cara !== 'unica' ? `${p.nombre} (${CARAS[cara]})` : p.nombre, e)
  }
  const rotulos = rotulosFuncion(puertos)
  // Los dos extremos del cable dibujado resaltan y los demás puertos se atenúan.
  const cables = new Set(visto?.puerto.conexiones.map((c) => c.id))
  const pasivo = familiaDe(equipo.icono) === 'pasivo'
  const boton = (p: PuertoDisponible, i: number, abajo = false) => {
    const rotulo = rotulos.get(p.id)
    const inhabilitado = p.motivo === 'Inhabilitado'
    const ocupado = !cable && !p.disponible && !inhabilitado
    const sirve = !!cable && p.disponible
    const elegido = primero?.interfaz === p.id || (!cable && p.conexiones.some((c) => cables.has(c.id)))
    const conVlan = colorPor === 'vlan' && ocupado && !elegido ? p.conexiones.find((c) => c.vlan) : undefined
    const pintura = conVlan && aspectoCable({ medio: p.medio, vlan: conVlan.vlan }, 'vlan').color
    const pleno = !!pintura || elegido || sirve
    const conector = pasivo && ocupado && p.conexiones[0] ? aspectoCable({ medio: p.medio, color: p.conexiones[0].color }, 'tipo').color : null
    return (
      <button
        key={p.id}
        style={pintura ? { background: pintura, color: textoSobre(pintura) } : undefined}
        type="button"
        draggable={false}
        onClick={(e) => clic(p, e)}
        onMouseEnter={() => p.conexiones.length && alApuntar(ver(p))}
        onMouseLeave={() => alApuntar(null)}
        data-puerto={p.id}
        data-conexiones={p.conexiones.map((c) => c.id).join(' ')}
        title={`${rotulo ? `${rotulo} (${p.nombre})` : p.nombre} · ${p.medio}${p.conexiones.length ? '' : p.motivo ? ` · ${p.motivo}` : ' · libre'}`}
        aria-label={`Puerto ${p.nombre} de ${equipo.nombre}${p.conexiones.map((c) => `, conectado a ${c.hacia ?? 'otro equipo'}`).join('')}`}
        className={`flex h-6 shrink-0 items-center justify-center gap-[2px] rounded-[3px] font-mono text-[10px] leading-none transition ${
          abajo ? 'flex-col-reverse' : 'flex-col'
        } ${p.funcion === 'wan' ? 'mr-1.5 w-[30px]' : 'w-[22px]'} ${
          inhabilitado ? 'border border-red-500' : p.medio === 'fibra' ? 'border-2 border-orange-500' : p.funcion ? `border-2 ${ESTILO_FUNCION[p.funcion].bordeCss}` : 'border border-black'
        } ${visto && !elegido ? 'opacity-40' : ''} ${
          elegido
            ? 'bg-primary text-primary-foreground ring-2 ring-white'
            : sirve
              ? 'cursor-pointer bg-sky-500 text-white hover:scale-110 hover:bg-sky-400'
              : cable
                ? 'bg-slate-950 text-slate-300 opacity-35'
                : inhabilitado
                  ? 'bg-red-950 text-red-200'
                  : ocupado
                    ? 'bg-slate-950 text-white'
                    : 'bg-slate-950 text-slate-400'
        }`}
      >
        {!pleno &&
          (pasivo ? (
            <span className={`h-[5px] w-2.5 rounded-[1px] ${conector ? '' : 'bg-slate-700'}`} style={conector ? { background: conector } : undefined} aria-hidden />
          ) : (
            <span
              className={`size-[5px] rounded-full ${inhabilitado ? 'bg-red-500' : ocupado ? 'bg-emerald-400 shadow-[0_0_5px_rgb(52_211_153)]' : 'bg-slate-600'}`}
              aria-hidden
            />
          ))}
        {p.funcion === 'wan' ? 'WAN' : rotulo ? rotulo.replace('LAN', '') : numero(p, i)}
      </button>
    )
  }
  // En un router el WAN va primero y separado de los LAN.
  const cobre = puertos.filter((p) => p.medio !== 'fibra').sort((a, b) => Number(b.funcion === 'wan') - Number(a.funcion === 'wan'))
  const fibra = puertos.filter((p) => p.medio === 'fibra')
  const dosFilas = DOS_FILAS.has(equipo.icono) && cobre.length > 8
  const bloques: PuertoDisponible[][] = []
  for (let i = 0; i < cobre.length; i += 12) bloques.push(cobre.slice(i, i + 12))
  return (
    <div className="mt-1.5 flex min-w-0 flex-wrap items-end gap-x-1.5 gap-y-1.5 overflow-x-auto p-0.5" onMouseDown={(e) => cable && e.stopPropagation()}>
      {bloques.map((bloque, b) =>
        dosFilas ? (
          <div key={b} className="grid grid-flow-col grid-rows-2 gap-[2px]">
            {bloque.map((p, i) => boton(p, b * 12 + i, i % 2 === 1))}
          </div>
        ) : (
          <div key={b} className="flex gap-[2px]">
            {bloque.map((p, i) => boton(p, b * 12 + i))}
          </div>
        ),
      )}
      {fibra.length > 0 && (
        <div className="flex items-end gap-1">
          {!pasivo && <span className="font-mono text-[9px] text-slate-400">SFP</span>}
          <div className="flex gap-[2px]">{fibra.map((p, i) => boton(p, i))}</div>
        </div>
      )}
    </div>
  )
}
