import { useMemo, useState, type ReactNode } from 'react'
import { Tags } from 'lucide-react'
import { Button } from '@/componentes/ui/button'
import { useTienePermiso } from '@/funcionalidades/seguridad/hooks/usePermisos'
import { COLOR_MEDIO } from '@/funcionalidades/topologia/componentes/ElementosDiagrama'
import { BotonLista } from '@/funcionalidades/topologia/componentes/BotonesDiagrama'
import type { Enlace } from '@/funcionalidades/topologia/disposicion'
import { COLOR_CONFLICTO, COLOR_TRONCAL, type ColorPor } from '../colores'
import type { Vlan } from '../tipos'
import { DialogoVlans } from './DialogoVlans'
import { EquiposVlan } from './EquiposVlan'

/** Las VLAN de los cables del diagrama y cuántos hay de cada una. */
function resumir(enlaces: Enlace[]) {
  const porId = new Map<number, { vlan: Vlan; cables: number }>()
  const cuenta = { troncales: 0, conflictos: 0, sinVlan: 0 }
  for (const e of enlaces) {
    const v = e.cables[0].vlan
    if (!v) cuenta.sinVlan++
    else if (v.conflicto) cuenta.conflictos++
    else if (v.modo === 'troncal') cuenta.troncales++
    for (const x of v?.vlans ?? []) porId.set(x.id, { vlan: x, cables: (porId.get(x.id)?.cables ?? 0) + 1 })
  }
  return { vlans: [...porId.values()].sort((a, b) => a.vlan.numero - b.vlan.numero), ...cuenta }
}

interface PropsLeyenda {
  por: ColorPor
  resumen: ReturnType<typeof resumir>
  /** VLAN resaltada. */
  vlan: number | null
  alElegirVlan: (id: number | null) => void
  /** Equipos del diagrama: los de la VLAN resaltada se pueden elegir desde la leyenda. */
  equipos: { id: number }[]
  alElegirEquipo: (id: number) => void
}

/**
 * El botón es la leyenda resumida: los colores en uso y qué significan ahora (por cable, por VLAN o la VLAN resaltada).
 * Al abrirlo se cambia qué colorea los cables, se ve cada color y se administran las VLAN.
 */
export function ColorCables({
  enlaces,
  alCambiar,
  children,
  ...leyenda
}: Omit<PropsLeyenda, 'resumen'> & { enlaces: Enlace[]; alCambiar: (v: ColorPor) => void; children?: ReactNode }) {
  const { por, vlan, alElegirVlan, alElegirEquipo } = leyenda
  const resumen = useMemo(() => resumir(enlaces), [enlaces])
  const resaltada = resumen.vlans.find((v) => v.vlan.id === vlan)?.vlan
  const colores = resaltada
    ? [resaltada.color]
    : por === 'vlan'
      ? resumen.vlans.slice(0, 3).map((v) => v.vlan.color)
      : [COLOR_MEDIO.cobre, COLOR_MEDIO.fibra, COLOR_MEDIO.inalambrico]
  const [abierto, setAbierto] = useState(false)
  const [administrar, setAdministrar] = useState(false)
  const veVlans = useTienePermiso()(['direccionamiento.gestionar', 'catalogo.gestionar', 'consultas.ver', 'consultas.institucion'])
  return (
    <>
      <BotonLista
        nombre="Colores de los cables y VLAN"
        abierto={abierto}
        alCambiar={setAbierto}
        texto={
          <>
            {colores.length > 0 && (
              <span className="grid w-4 gap-[3px]" aria-hidden>
                {colores.map((c, i) => (
                  <span key={i} className="h-[3px] rounded-full" style={{ background: c }} />
                ))}
              </span>
            )}
            <span className="max-w-48 truncate">
              {resaltada ? `VLAN ${resaltada.numero} ${resaltada.nombre}` : por === 'vlan' ? 'Colores: por VLAN' : 'Colores: por cable'}
            </span>
          </>
        }
      >
        <div className="flex items-center gap-1.5">
          <div className="grid flex-1 grid-cols-2 gap-0.5 rounded-md bg-muted p-0.5 text-xs" role="group" aria-label="Color de los cables">
            {(['tipo', 'vlan'] as const).map((v) => (
              <button
                key={v}
                type="button"
                aria-pressed={v === por}
                title={v === 'tipo' ? 'Color según el tipo de cable' : 'Color según la VLAN que lleva'}
                onClick={() => {
                  alCambiar(v)
                  if (v === 'tipo') alElegirVlan(null)
                }}
                className={`h-6 cursor-pointer rounded outline-none focus-visible:ring-3 focus-visible:ring-ring/50 ${v === por ? 'bg-background font-medium shadow-sm' : 'text-muted-foreground hover:text-foreground'}`}
              >
                {v === 'tipo' ? 'Por cable' : 'Por VLAN'}
              </button>
            ))}
          </div>
          {veVlans && (
            <Button
              size="xs"
              variant="outline"
              title="Crear y editar las VLAN y sus colores"
              onClick={() => {
                setAbierto(false)
                setAdministrar(true)
              }}
            >
              <Tags /> VLAN
            </Button>
          )}
        </div>
        <LeyendaCables
          {...leyenda}
          resumen={resumen}
          alElegirEquipo={(id) => {
            setAbierto(false)
            alElegirEquipo(id)
          }}
        />
        {children}
      </BotonLista>
      {/* Fuera de la lista, que se cierra al abrirla. */}
      <DialogoVlans abierto={administrar} alCerrar={() => setAdministrar(false)} />
    </>
  )
}

/** Qué significa cada color; al presionar una VLAN se resaltan solo sus cables. */
function LeyendaCables({ por, resumen, vlan, alElegirVlan, equipos, alElegirEquipo }: PropsLeyenda) {
  const { vlans, troncales, conflictos, sinVlan } = resumen
  const linea = (color: string, alto = 2, punteada = false) => (
    <span className="inline-block w-4 shrink-0" style={{ borderTop: `${alto}px ${punteada ? 'dashed' : 'solid'} ${color}` }} />
  )

  return (
    <div className="grid gap-2">
      {por === 'tipo' ? (
        <div className="flex flex-wrap gap-x-3 text-xs text-muted-foreground">
          {(['cobre', 'fibra', 'inalambrico'] as const).map((m) => (
            <span key={m} className="flex items-center gap-1">
              {linea(COLOR_MEDIO[m])} {m === 'inalambrico' ? 'Wi-Fi' : m}
            </span>
          ))}
        </div>
      ) : (
        <div className="grid max-h-48 grid-cols-[minmax(0,1fr)] gap-px overflow-auto text-xs">
          {vlans.map(({ vlan: v, cables }) => (
            <button
              key={v.id}
              type="button"
              aria-pressed={v.id === vlan}
              title="Ver sus equipos y resaltar sus cables"
              onClick={() => alElegirVlan(v.id === vlan ? null : v.id)}
              className={`flex h-6 cursor-pointer items-center gap-1.5 rounded px-1 text-left outline-none hover:bg-accent focus-visible:ring-3 focus-visible:ring-ring/50 focus-visible:ring-inset ${v.id === vlan ? 'bg-primary/10 font-medium text-primary' : ''}`}
            >
              {linea(v.color, 3)}
              <span className="min-w-0 flex-1 truncate">
                {v.numero} {v.nombre}
              </span>
              <span className="text-muted-foreground tabular-nums">{cables}</span>
            </button>
          ))}
          <div className="grid gap-0.5 px-1 text-muted-foreground">
            {troncales > 0 && <span className="flex items-center gap-1.5">{linea(COLOR_TRONCAL, 4)} Troncal (varias VLAN)</span>}
            {conflictos > 0 && <span className="flex items-center gap-1.5 text-destructive">{linea(COLOR_CONFLICTO, 3, true)} No coinciden los extremos</span>}
            {sinVlan > 0 && <span className="flex items-center gap-1.5">{linea(COLOR_MEDIO.cobre)} Sin VLAN · {sinVlan}</span>}
            {vlans.length === 0 && <span>Presione un equipo y elija su VLAN en la pestaña «Red».</span>}
          </div>
        </div>
      )}
      {por === 'vlan' && vlan !== null && <EquiposVlan vlanId={vlan} presentes={new Set(equipos.map((e) => e.id))} alElegir={alElegirEquipo} />}
    </div>
  )
}
